<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Log;
use Kabinet\Laravel\Frontend;
use Kabinet\Laravel\Routes;

/** The prebuilt panel's pages: on `kabinet.domain`, under `kabinet.path`, or nowhere. */
final class FrontendTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('kabinet.domain', 'admin.example.test');
        parent::defineEnvironment($app);
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory(public_path(Frontend::DIRECTORY));
        parent::tearDown();
    }

    public function test_every_page_on_the_panels_host_is_the_shell(): void
    {
        foreach (['/', '/resources/posts/7/edit'] as $page) {
            $this->get("http://admin.example.test{$page}")->assertOk()
                ->assertSee('https://cdn.jsdelivr.net/npm/@kabinet/vue@^'.Frontend::VERSION.'/dist/kabinet.js', false)
                ->assertSee('{"base":"/kabinet","path":"/","locale":"en","plugins":[]}', false);
        }
        // The API stays the API, and another host is the app's.
        $this->getJson('http://admin.example.test/kabinet/me')->assertUnauthorized();
        $this->get('http://shop.example.test/resources/posts')->assertNotFound();
    }

    public function test_a_local_plugin_folder_carries_its_manifests_hash(): void
    {
        (new Filesystem)->ensureDirectoryExists(public_path('kabinet-test-theme'));
        file_put_contents(public_path('kabinet-test-theme/plugin.json'), '{}');
        config(['kabinet.plugins' => ['/kabinet-test-theme/', 'https://cdn.example.test/x/']]);

        $hash = substr(md5('{}'), 0, 12);
        $this->get('http://admin.example.test/')
            ->assertSee('"plugins":["/kabinet-test-theme/?v='.$hash.'","https://cdn.example.test/x/"]', false);
        (new Filesystem)->deleteDirectory(public_path('kabinet-test-theme'));
    }

    public function test_the_apps_own_copy_wins_over_the_cdn(): void
    {
        (new Filesystem)->ensureDirectoryExists(public_path(Frontend::DIRECTORY));
        file_put_contents(public_path(Frontend::DIRECTORY.'/kabinet.js'), '');
        file_put_contents(public_path(Frontend::DIRECTORY.'/.version'), '0.2.7');

        $this->get('http://admin.example.test/')->assertSee('/vendor/kabinet/kabinet.js?v=0.2.7', false)
            ->assertDontSee('cdn.jsdelivr.net', false);
    }

    public function test_the_cdn_serves_the_release_or_range_the_config_names(): void
    {
        config(['kabinet.version' => '~0.3.0']);

        $this->get('http://admin.example.test/')->assertSee('https://cdn.jsdelivr.net/npm/@kabinet/vue@~0.3.0/dist/kabinet.js', false);
    }

    public function test_under_a_path_on_any_host(): void
    {
        config(['kabinet.domain' => null, 'kabinet.path' => '/admin']);
        Routes::frontend();
        app('router')->getRoutes()->refreshNameLookups();

        $this->get('http://shop.example.test/admin/resources/posts')->assertOk()->assertSee('"path":"/admin"', false);
        $this->get('http://shop.example.test/admin')->assertOk();
    }

    public function test_with_neither_a_host_nor_a_path_it_is_not_served_and_the_log_says_so(): void
    {
        config(['kabinet.domain' => null]);
        Log::spy();
        $routes = count(app('router')->getRoutes());

        Routes::frontend();

        $this->assertCount($routes, app('router')->getRoutes());
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'kabinet.domain'));
    }

    public function test_a_range_picks_its_newest_release(): void
    {
        $versions = ['0.0.3', '0.0.4', '0.2.0', '0.2.1', '0.2.9', '0.3.0', '1.0.0-rc.1', '1.0.0', '1.4.2', '2.0.0'];

        $this->assertSame('0.2.9', Frontend::newest($versions, '^0.2.1'));
        $this->assertSame('0.0.3', Frontend::newest($versions, '^0.0.3'));
        $this->assertSame('1.4.2', Frontend::newest($versions, '^1.0.0'));
        $this->assertSame('0.2.9', Frontend::newest($versions, '~0.2.0'));
        $this->assertSame('1.4.2', Frontend::newest($versions, '1'));
        $this->assertSame('0.2.1', Frontend::newest($versions, '0.2.1'));
        $this->assertSame('1.0.0-rc.1', Frontend::newest($versions, '1.0.0-rc.1'));
        $this->assertNull(Frontend::newest($versions, '^0.4.0'));
        $this->assertNull(Frontend::newest($versions, '^0.2.10'));
    }
}
