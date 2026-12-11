<?php

namespace Kabinet\Laravel;

use Composer\InstalledVersions;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * `php artisan kabinet:plugin install @kabinet/tinymce`: a runtime plugin for the prebuilt panel, from npm (see Npm),
 * into `public/vendor/kabinet-plugins`, where the panel loads it from. The plugin's `package.json` may say more in
 * `kabinet`: `plugin`, the folder with its plugin.json (`dist/plugin` by default); `composer`, its backend part,
 * required unless the app has that package already, even as a dependency of another one. `update` takes each
 * installed plugin to the newest release in its range: the one it was installed with, else `^` its release.
 */
final class Plugin extends Command
{
    /** Under `public/`: a folder per installed plugin, its package and release in `.package`. */
    public const DIRECTORY = 'vendor/kabinet-plugins';

    protected $signature = 'kabinet:plugin {action : install, update, remove or list} {package? : such as @kabinet/tinymce or @kabinet/tinymce@^0.1}';

    protected $description = 'Install, remove or list the prebuilt panel\'s runtime plugins';

    public function handle(): int
    {
        $action = $this->argument('action');
        if ($action === 'list') {
            $this->table(['Package', 'Release'], array_map(fn (array $package) => [$package['name'], $package['version']], self::installed()));

            return self::SUCCESS;
        }
        if ($action === 'update') {
            return $this->update();
        }
        if (! in_array($action, ['install', 'remove'], true) || ! $this->argument('package')) {
            $this->components->error('Usage: kabinet:plugin install|remove <package>, or kabinet:plugin update|list.');

            return self::INVALID;
        }
        [$name, $range] = self::parse($this->argument('package'));

        return $action === 'install' ? $this->install($name, $range) : $this->remove($name);
    }

    /**
     * The installed plugins' folders, as the panel loads them. The version in the URL reaches plugin.json and its
     * files, so a browser or CDN fetches them anew after an update.
     *
     * @return list<string>
     */
    public static function urls(): array
    {
        return array_map(
            fn (array $package) => asset(self::DIRECTORY.'/'.self::folder($package['name'])).'/?v='.rawurlencode($package['version']),
            self::installed(),
        );
    }

    private function install(string $name, ?string $range): int
    {
        try {
            $release = self::fetch($name, $range);
        } catch (Throwable $e) {
            $this->components->error("{$name} was not installed: {$e->getMessage()}.");

            return self::FAILURE;
        }
        $this->components->info("Installed {$name} {$release['version']} to public/".self::DIRECTORY.'/'.self::folder($name).'.');

        return isset($release['kabinet']['composer']) ? $this->requireBackend($release['kabinet']['composer']) : self::SUCCESS;
    }

    /** Each installed plugin to its range's newest release; one that fails stays as it was. */
    private function update(): int
    {
        $failed = false;
        foreach (self::installed() as $package) {
            $range = $package['range'] ?? '^'.$package['version'];
            try {
                if (Npm::release($package['name'], $range)['version'] === $package['version']) {
                    continue;
                }
                $release = self::fetch($package['name'], $range);
                $this->components->info("Updated {$package['name']} {$package['version']} to {$release['version']}.");
            } catch (Throwable $e) {
                $this->components->warn("{$package['name']} was not updated: {$e->getMessage()}.");
                $failed = true;
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * The newest release of `$name` in `$range` into its folder, with the range it keeps to on `update`: the one asked
     * for, else `^` this release.
     *
     * @return array{version: string, dist: array<string, mixed>, kabinet: array<string, mixed>}
     */
    private static function fetch(string $name, ?string $range): array
    {
        $release = Npm::release($name, $range);
        $target = public_path(self::DIRECTORY.'/'.self::folder($name));
        Npm::unpack($release['dist'], $release['kabinet']['plugin'] ?? 'dist/plugin', $target);
        file_put_contents("{$target}/.package", json_encode(['name' => $name, 'version' => $release['version'], 'range' => $range ?? '^'.$release['version']] + array_filter([
            'composer' => $release['kabinet']['composer'] ?? null,
        ]), JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)."\n");

        return $release;
    }

    /** `$package`: a name, or a name and a constraint as `composer require` takes them (`vendor/name:^1.0`). */
    private function requireBackend(string $package): int
    {
        $name = explode(':', $package)[0];
        if (InstalledVersions::isInstalled($name)) {
            $this->components->info("{$name} is installed already.");

            return self::SUCCESS;
        }
        $this->components->info("Requiring {$package}.");
        $process = (new Process(['composer', 'require', $package], base_path()))->setTimeout(null);

        return $process->run(fn (string $type, string $output) => $this->output->write($output));
    }

    private function remove(string $name): int
    {
        $target = public_path(self::DIRECTORY.'/'.self::folder($name));
        $package = self::read($target);
        if ($package === null) {
            $this->components->warn("{$name} is not installed.");

            return self::SUCCESS;
        }
        (new Filesystem)->deleteDirectory($target);
        $this->components->info("Removed {$name}.");
        // Other code may use the backend part too: removing it is the app's call.
        if (isset($package['composer'])) {
            $this->line('  Its backend part stays: <comment>composer remove '.explode(':', $package['composer'])[0].'</comment> if nothing else needs it.');
        }

        return self::SUCCESS;
    }

    /** @return list<array{name: string, version: string, range?: string, composer?: string}> */
    private static function installed(): array
    {
        $folders = glob(public_path(self::DIRECTORY.'/*'), GLOB_ONLYDIR) ?: [];

        return array_values(array_filter(array_map(self::read(...), $folders)));
    }

    /** @return array{name: string, version: string, range?: string, composer?: string}|null */
    private static function read(string $folder): ?array
    {
        $package = is_file("{$folder}/.package") ? json_decode(file_get_contents("{$folder}/.package"), true) : null;

        return is_array($package) && is_file("{$folder}/plugin.json") ? $package : null;
    }

    /** `@kabinet/tinymce` → `kabinet-tinymce`. */
    private static function folder(string $name): string
    {
        return str_replace('/', '-', ltrim($name, '@'));
    }

    /**
     * `@kabinet/tinymce@^0.1` → the name and the range; no range: null.
     *
     * @return array{string, ?string}
     */
    private static function parse(string $package): array
    {
        $at = strrpos($package, '@');

        return $at > 0 ? [substr($package, 0, $at), substr($package, $at + 1)] : [$package, null];
    }
}
