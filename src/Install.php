<?php

namespace Kabinet\Laravel;

use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Kabinet\Kabinet;
use PharData;
use Throwable;

/**
 * `php artisan kabinet:install`: the app's config and panel provider, registered, and the prebuilt panel in
 * `public/vendor/kabinet`; then `migrate`. Run again after an update: it fetches that release's panel.
 * `--frontend` only fetches the panel, for an app that builds its panel and config its own way.
 */
final class Install extends Command
{
    protected $signature = 'kabinet:install {--frontend : Only download the prebuilt panel; write no config or provider}';

    protected $description = 'Set up kabinet: config/kabinet.php, the panel\'s service provider and the prebuilt panel';

    public function handle(): int
    {
        if ($this->option('frontend')) {
            $this->frontend();

            return self::SUCCESS;
        }
        $this->write(config_path('kabinet.php'), $this->stub('config'));
        // An app that defines its panel already (a provider of its own, any name): only the rest is missing.
        if (! $this->laravel->bound(Kabinet::class)) {
            $this->panel();
        }
        $this->frontend();

        $this->newLine();
        $this->line('  Next:');
        $this->line('  1. Add your email to <comment>allow()</comment> in app/Providers/KabinetServiceProvider.php.');
        $this->line('  2. <comment>php artisan migrate</comment>');
        $this->line('  3. <comment>php artisan kabinet:resource Post</comment>');
        $this->line('  4. Set <comment>domain</comment> or <comment>path</comment> in config/kabinet.php: the panel opens there.');

        return self::SUCCESS;
    }

    /** The provider that defines the panel, registered, and `app/Kabinet` for its resources and pages. */
    private function panel(): void
    {
        $namespace = $this->laravel->getNamespace();
        $user = self::userModel($namespace);
        $provider = $this->write(app_path('Providers/KabinetServiceProvider.php'), str_replace(
            ['{{ namespace }}', '{{ rootNamespace }}', '{{ user }}', '{{ userClass }}'],
            [$namespace.'Providers', $namespace, $user, class_basename($user)],
            $this->stub('provider'),
        ));
        if (! is_dir(app_path('Kabinet'))) {
            mkdir(app_path('Kabinet'), 0755, true);
        }
        if ($provider) {
            $this->register($namespace.'Providers\\KabinetServiceProvider');
        }
    }

    /**
     * The prebuilt panel into `public/vendor/kabinet`: the release `kabinet.version` names (a range resolves to its
     * newest), `@kabinet/vue`'s npm tarball checked against the registry's hash. Without it the panel still loads,
     * from a CDN.
     */
    private function frontend(): void
    {
        if (config('kabinet.frontend', 'local') !== 'local') {
            return;
        }
        $temporary = sys_get_temp_dir().'/kabinet-'.Str::random(8);
        $files = new Filesystem;
        try {
            // npm's own list: a CDN's may not know a release published minutes ago.
            $versions = Http::accept('application/vnd.npm.install-v1+json')->get('https://registry.npmjs.org/@kabinet/vue')->throw()->json('versions');
            $version = Frontend::newest(array_keys($versions), Frontend::version())
                ?? throw new \RuntimeException('no release matches '.Frontend::version());
            if (Frontend::downloaded() === $version) {
                return;
            }
            $dist = $versions[$version]['dist'];
            $tarball = Http::get($dist['tarball'])->throw()->body();
            [$algorithm, $hash] = explode('-', $dist['integrity'], 2);
            if (! hash_equals($hash, base64_encode(hash($algorithm, $tarball, true)))) {
                throw new \RuntimeException('the download does not match the registry\'s hash');
            }
            $files->ensureDirectoryExists($temporary);
            file_put_contents("{$temporary}/vue.tgz", $tarball);
            (new PharData("{$temporary}/vue.tgz"))->extractTo($temporary);
            file_put_contents("{$temporary}/package/dist/.version", $version);
            $target = public_path(Frontend::DIRECTORY);
            $files->deleteDirectory($target);
            $files->ensureDirectoryExists(dirname($target));
            $files->moveDirectory("{$temporary}/package/dist", $target);
            $this->components->info("Downloaded the panel {$version} to public/".Frontend::DIRECTORY.'.');
        } catch (Throwable $e) {
            $this->components->warn("The panel was not downloaded ({$e->getMessage()}): it loads from a CDN until you run kabinet:install again.");
        } finally {
            $files->deleteDirectory($temporary);
        }
    }

    /** The model of the `kabinet` guard's users: the app's own (`App\Models\User` by default), or the panel's. */
    public static function userModel(string $rootNamespace): string
    {
        return config('auth.providers.'.config('auth.guards.kabinet.provider').'.model') ?? $rootNamespace.'Models\\User';
    }

    /** Writes a file that isn't there yet; an existing one is the app's and stays. */
    private function write(string $path, string $contents): bool
    {
        $relative = str_replace(base_path().'/', '', $path);
        if (file_exists($path)) {
            $this->components->warn("{$relative} exists, left as is.");

            return false;
        }
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        file_put_contents($path, $contents);
        $this->components->info("Created {$relative}.");

        return true;
    }

    /** Laravel 11+ lists providers in bootstrap/providers.php; before it, config/app.php does. */
    private function register(string $provider): void
    {
        if (method_exists(ServiceProvider::class, 'addProviderToBootstrapFile') && ServiceProvider::addProviderToBootstrapFile($provider)) {
            return;
        }
        $config = config_path('app.php');
        $contents = file_exists($config) ? file_get_contents($config) : '';
        $anchor = $this->laravel->getNamespace().'Providers\\RouteServiceProvider::class,';
        if (str_contains($contents, $provider.'::class')) {
            return;
        }
        if (str_contains($contents, $anchor)) {
            file_put_contents($config, str_replace($anchor, $anchor.PHP_EOL.'        '.$provider.'::class,', $contents));

            return;
        }
        $this->components->warn("Register {$provider} in your providers yourself.");
    }

    private function stub(string $name): string
    {
        return file_get_contents(__DIR__."/../stubs/{$name}.stub");
    }
}
