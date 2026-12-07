<?php

namespace Kabinet\Laravel;

use Illuminate\Console\Command;
use Illuminate\Support\ServiceProvider;

/** `php artisan kabinet:install`: the app's config and panel provider, registered; then `migrate`. */
final class Install extends Command
{
    protected $signature = 'kabinet:install';

    protected $description = 'Set up kabinet: config/kabinet.php and the panel\'s service provider';

    public function handle(): int
    {
        $this->write(config_path('kabinet.php'), $this->stub('config'));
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

        $this->newLine();
        $this->line('  Next:');
        $this->line('  1. Add your email to <comment>allow()</comment> in app/Providers/KabinetServiceProvider.php.');
        $this->line('  2. <comment>php artisan migrate</comment>');
        $this->line('  3. <comment>php artisan kabinet:resource Post</comment>');
        $this->line('  4. Mount the frontend: https://kabinethq.com/guide/frontend');

        return self::SUCCESS;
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
