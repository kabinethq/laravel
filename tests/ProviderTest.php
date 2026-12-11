<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schema;
use Kabinet\Laravel\KabinetServiceProvider;

/** What the provider wires into a bare app: its guard, routes, tables and the prune command. */
final class ProviderTest extends TestCase
{
    public function test_it_defines_the_kabinet_guard_when_the_app_has_none(): void
    {
        $this->assertSame(['driver' => 'session', 'provider' => 'users'], config('auth.guards.kabinet'));
    }

    public function test_its_guard_signs_in_the_users_of_the_app_s_default_guard(): void
    {
        $this->app['config']->set('auth.guards', ['web' => ['driver' => 'session', 'provider' => 'members']]);

        $this->app->register(KabinetServiceProvider::class, force: true);

        $this->assertSame('members', config('auth.guards.kabinet.provider'));
    }

    public function test_its_guard_signs_in_a_kabinet_user_provider_when_there_is_one(): void
    {
        $this->app['config']->set('auth.guards', ['web' => ['driver' => 'session', 'provider' => 'users']]);
        $this->app['config']->set('auth.providers.kabinet', ['driver' => 'eloquent', 'model' => Fixtures\User::class]);

        $this->app->register(KabinetServiceProvider::class, force: true);

        $this->assertSame('kabinet', config('auth.guards.kabinet.provider'));
    }

    public function test_a_config_published_by_an_older_release_gets_the_newer_keys(): void
    {
        $this->app['config']->set('kabinet', ['prefix' => '/admin-api']);

        $this->app->register(KabinetServiceProvider::class, force: true);

        $this->assertSame('/admin-api', config('kabinet.prefix'));
        $this->assertSame('normal', config('kabinet.tables.density'));
        $this->assertArrayHasKey('url', config('kabinet.registry'));
    }

    public function test_its_routes_are_under_the_default_prefix(): void
    {
        $this->getJson('/kabinet/me')->assertUnauthorized();
        $this->get('/kabinet/csrf-cookie')->assertNoContent()->assertCookie('XSRF-TOKEN');
    }

    public function test_its_migrations_create_the_panel_tables(): void
    {
        foreach (['kabinet_runs', 'kabinet_run_outcomes', 'kabinet_notifications', 'kabinet_uploads'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "{$table} is missing");
        }
    }

    public function test_a_rollback_drops_the_panel_tables(): void
    {
        Artisan::call('migrate:rollback');

        foreach (['kabinet_runs', 'kabinet_run_outcomes', 'kabinet_notifications', 'kabinet_uploads'] as $table) {
            $this->assertFalse(Schema::hasTable($table), "{$table} is left");
        }
    }

    public function test_prune_uploads_is_a_command_scheduled_daily(): void
    {
        $this->assertArrayHasKey('kabinet:prune-uploads', Artisan::all());

        $prune = array_values(array_filter(
            $this->app->make(Schedule::class)->events(),
            fn (Event $event) => str_contains($event->command, 'kabinet:prune-uploads'),
        ));
        $this->assertCount(1, $prune);
        $this->assertSame('0 0 * * *', $prune[0]->expression);
    }
}
