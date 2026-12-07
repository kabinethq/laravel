<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Hash;
use Kabinet\Laravel\KabinetServiceProvider;
use Kabinet\Laravel\Tests\Fixtures\Note;
use Kabinet\Laravel\Tests\Fixtures\NotePolicy;
use Kabinet\Laravel\Tests\Fixtures\NoteResource;
use Kabinet\Laravel\Tests\Fixtures\Post;
use Kabinet\Laravel\Tests\Fixtures\PostPolicy;
use Kabinet\Laravel\Tests\Fixtures\PostResource;
use Kabinet\Laravel\Tests\Fixtures\User;
use Kabinet\Kabinet;
use Orchestra\Testbench\TestCase as Testbench;

/**
 * A bare Testbench app with only this package and the fixtures: no demo, no app config. SQLite in
 * memory is this suite's choice, so each test starts on an empty database without cleanup.
 */
abstract class TestCase extends Testbench
{
    public const PASSWORD = 'secret';

    protected function defineEnvironment($app): void
    {
        $app['config']->set([
            'database.default' => 'kabinet',
            'database.connections.kabinet' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true],
            'auth.providers.users.model' => User::class,
            'hashing.bcrypt.rounds' => 4,
            // Every failed sign-in waits 200 ms against timing attacks; the throttle tests fail 35 times.
            'auth.timebox_duration' => 0,
            'cache.default' => 'array',
            'session.driver' => 'array',
            'broadcasting.default' => 'null',
            'app.key' => 'base64:'.base64_encode(str_repeat('k', 32)),
        ]);
        $app->singleton(Kabinet::class, fn () => (new Kabinet)
            ->allow(fn (User $user) => $user->allowed)
            ->resource(PostResource::class)
            ->resource(NoteResource::class));

        // Registered here rather than in `getPackageProviders`: Testbench registers those before this
        // config is set, while an app's provider reads its config (prefix, guard, key) when it registers.
        $app->register(KabinetServiceProvider::class);
    }

    /** The package's migrations as the provider registered them, plus the fixtures' tables. */
    protected function defineDatabaseMigrations(): void
    {
        $this->app['migrator']->path(__DIR__.'/Fixtures/database');
        Artisan::call('migrate');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Gate::policy(Post::class, PostPolicy::class);
        Gate::policy(Note::class, NotePolicy::class);
    }

    protected function user(string $email = 'ann@example.test', bool $allowed = true): User
    {
        return User::create(['name' => strstr($email, '@', true), 'email' => $email, 'password' => Hash::make(self::PASSWORD), 'allowed' => $allowed]);
    }

    /** Signed in through the panel's guard, as the panel's routes check. */
    protected function signIn(?User $user = null): User
    {
        $user ??= $this->user();
        $this->actingAs($user, 'kabinet');

        return $user;
    }

    /** CSRF checks are skipped in the `testing` environment; a test of them runs as an app would. */
    protected function checkCsrf(): void
    {
        $this->app['env'] = 'local';
    }
}
