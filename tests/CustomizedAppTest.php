<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Laravel\Tests\Fixtures\User;

/** An app that moves the panel (`kabinet.prefix`) and brings its own `kabinet` guard. */
final class CustomizedAppTest extends TestCase
{
    private const GUARD = ['driver' => 'session', 'provider' => 'staff'];

    protected function defineEnvironment($app): void
    {
        $app['config']->set([
            'kabinet.prefix' => '/admin',
            'auth.guards.kabinet' => self::GUARD,
            'auth.providers.staff' => ['driver' => 'eloquent', 'model' => User::class],
        ]);
        parent::defineEnvironment($app);
    }

    public function test_the_apps_own_guard_is_kept(): void
    {
        $this->assertSame(self::GUARD, config('auth.guards.kabinet'));
    }

    public function test_the_routes_follow_the_custom_prefix(): void
    {
        $this->getJson('/admin/me')->assertUnauthorized();
        // Under the new prefix, an unknown route is the panel's JSON too.
        $this->get('/admin/nowhere')->assertNotFound()->assertExactJson(['message' => 'Not Found']);
        $this->getJson('/kabinet/me')->assertNotFound();
    }

    public function test_signing_in_uses_the_apps_guard(): void
    {
        $user = $this->user();

        $this->postJson('/admin/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertOk();
        $this->assertTrue(auth('kabinet')->check());
    }
}
