<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Http;
use Kabinet\Kabinet;
use Kabinet\Laravel\Frontend;
use Kabinet\Laravel\Plugin;
use PharData;

/** `kabinet:install`, `kabinet:resource` and `kabinet:page`, run in Testbench's app skeleton, put back after. */
final class CommandsTest extends TestCase
{
    /** @var array<string, string|null> what each touched file held before the test; null: it wasn't there */
    private array $before = [];

    private function keep(string ...$paths): void
    {
        foreach ($paths as $path) {
            $this->before[$path] ??= file_exists($path) ? file_get_contents($path) : null;
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->before as $path => $contents) {
            $contents === null ? @unlink($path) : file_put_contents($path, $contents);
        }
        (new Filesystem)->deleteDirectory(app_path('Kabinet'));
        (new Filesystem)->deleteDirectory(public_path(Frontend::DIRECTORY));
        (new Filesystem)->deleteDirectory(public_path(Plugin::DIRECTORY));
        parent::tearDown();
    }

    protected function setUp(): void
    {
        parent::setUp();
        // The registry is never asked for real: unfaked, a download fails.
        Http::preventStrayRequests();
    }

    public function test_install_writes_the_config_and_a_provider_and_registers_it(): void
    {
        $providers = base_path('bootstrap/providers.php');
        $this->keep(config_path('kabinet.php'), app_path('Providers/KabinetServiceProvider.php'), $providers, config_path('app.php'));
        // A fresh app: nothing defines the panel yet.
        unset($this->app[Kabinet::class]);

        $this->artisan('kabinet:install')->assertSuccessful();

        $this->assertSame(['prefix' => '/kabinet', 'domain' => null, 'path' => null, 'frontend' => 'local', 'version' => null, 'plugins' => [], 'plugin_options' => [], 'registry' => ['url' => null, 'token' => null], 'theme' => ['default' => 'system', 'switcher' => false, 'name' => null, 'picker' => false], 'brand' => ['name' => null, 'logo' => null], 'buttons' => null, 'headings' => null, 'tables' => ['per_page' => 10, 'per_page_options' => [10, 25, 50, 100], 'density' => null, 'sticky' => ['header' => null, 'column' => null], 'filters' => ['menu' => null, 'label' => null, 'count' => null, 'chips' => null], 'actions' => ['column' => true, 'menu' => false]]], require config_path('kabinet.php'));
        $provider = file_get_contents(app_path('Providers/KabinetServiceProvider.php'));
        $this->assertStringContainsString("->discover(app_path('Kabinet'), 'App\\Kabinet')", $provider);
        $this->assertStringContainsString('->allow(fn (User $user) => in_array($user->email, [', $provider);
        // The `kabinet` guard's users, not a hard-coded `App\Models\User`.
        $this->assertStringContainsString('use Kabinet\\Laravel\\Tests\\Fixtures\\User;', $provider);
        $registry = file_exists($providers) ? file_get_contents($providers) : file_get_contents(config_path('app.php'));
        $this->assertStringContainsString('App\\Providers\\KabinetServiceProvider::class', $registry);
        $this->assertDirectoryExists(app_path('Kabinet'));
    }

    public function test_install_leaves_a_panel_the_app_defines_already_alone(): void
    {
        $providers = base_path('bootstrap/providers.php');
        $this->keep(config_path('kabinet.php'), app_path('Providers/KabinetServiceProvider.php'), $providers, config_path('app.php'));
        $registry = file_exists($providers) ? file_get_contents($providers) : null;

        $this->artisan('kabinet:install')->assertSuccessful();

        $this->assertFileDoesNotExist(app_path('Providers/KabinetServiceProvider.php'));
        $this->assertSame($registry, file_exists($providers) ? file_get_contents($providers) : null);
    }

    public function test_install_downloads_the_prebuilt_panel_checked_against_the_registry(): void
    {
        $this->keep(config_path('kabinet.php'), app_path('Providers/KabinetServiceProvider.php'), base_path('bootstrap/providers.php'), config_path('app.php'));
        $tarball = $this->tarball(['package/dist/kabinet.js' => 'panel', 'package/src/index.ts' => '']);
        $integrity = 'sha512-'.base64_encode(hash('sha512', $tarball, true));
        Http::fake([
            'registry.npmjs.org/@kabinet/vue' => ['versions' => [
                '0.2.7' => ['dist' => ['tarball' => 'https://registry.npmjs.org/vue.tgz', 'integrity' => $integrity]],
                '0.3.0' => ['dist' => ['tarball' => 'https://registry.npmjs.org/other.tgz', 'integrity' => 'sha512-AAAA']],
            ]],
            'registry.npmjs.org/vue.tgz' => Http::response($tarball),
        ]);

        $this->artisan('kabinet:install')->expectsOutputToContain('Downloaded the panel 0.2.7')->assertSuccessful();

        $this->assertSame('panel', file_get_contents(public_path(Frontend::DIRECTORY.'/kabinet.js')));
        $this->assertSame('0.2.7', Frontend::downloaded());
        // Run again: that release is there already.
        $this->artisan('kabinet:install')->doesntExpectOutputToContain('Downloaded')->assertSuccessful();
    }

    public function test_install_frontend_only_downloads_the_panel(): void
    {
        $providers = base_path('bootstrap/providers.php');
        $this->keep(config_path('kabinet.php'), app_path('Providers/KabinetServiceProvider.php'), $providers, config_path('app.php'));
        @unlink(config_path('kabinet.php'));
        unset($this->app[Kabinet::class]);
        $registry = file_exists($providers) ? file_get_contents($providers) : null;
        $tarball = $this->tarball(['package/dist/kabinet.js' => 'panel']);
        Http::fake([
            'registry.npmjs.org/@kabinet/vue' => ['versions' => ['0.2.7' => ['dist' => [
                'tarball' => 'https://registry.npmjs.org/vue.tgz', 'integrity' => 'sha512-'.base64_encode(hash('sha512', $tarball, true)),
            ]]]],
            'registry.npmjs.org/vue.tgz' => Http::response($tarball),
        ]);

        $this->artisan('kabinet:install --frontend')->expectsOutputToContain('Downloaded the panel 0.2.7')->assertSuccessful();

        $this->assertSame('panel', file_get_contents(public_path(Frontend::DIRECTORY.'/kabinet.js')));
        $this->assertFileDoesNotExist(config_path('kabinet.php'));
        $this->assertFileDoesNotExist(app_path('Providers/KabinetServiceProvider.php'));
        $this->assertSame($registry, file_exists($providers) ? file_get_contents($providers) : null);
    }

    public function test_a_download_that_does_not_match_its_hash_is_left_out(): void
    {
        $this->keep(config_path('kabinet.php'), app_path('Providers/KabinetServiceProvider.php'), base_path('bootstrap/providers.php'), config_path('app.php'));
        Http::fake([
            'registry.npmjs.org/@kabinet/vue' => ['versions' => ['0.2.7' => ['dist' => ['tarball' => 'https://registry.npmjs.org/vue.tgz', 'integrity' => 'sha512-AAAA']]]],
            'registry.npmjs.org/vue.tgz' => Http::response($this->tarball(['package/dist/kabinet.js' => 'evil'])),
        ]);

        $this->artisan('kabinet:install')->expectsOutputToContain('loads from a CDN')->assertSuccessful();

        $this->assertNull(Frontend::downloaded());
    }

    public function test_a_plugin_is_installed_from_its_registry_listed_and_removed(): void
    {
        $tarball = $this->tarball(['package/dist/plugin/plugin.json' => '{"name":"tabs"}', 'package/dist/plugin/index.js' => 'tabs']);
        config(['kabinet.registry' => ['url' => 'https://npm.example.test', 'token' => 'secret']]);
        Http::fake([
            // Not in the app's registry: npmjs.org has it.
            'npm.example.test/@kabinet/tinymce' => Http::response(null, 404),
            'npm.example.test/@kabinet/tabs' => ['dist-tags' => ['latest' => '0.1.1'], 'versions' => [
                '0.1.1' => ['dist' => ['tarball' => 'https://npm.example.test/tabs.tgz', 'integrity' => 'sha512-'.base64_encode(hash('sha512', $tarball, true))],
                    // Laravel is there already: nothing to require.
                    'kabinet' => ['composer' => 'laravel/framework']],
            ]],
            'npm.example.test/tabs.tgz' => Http::response($tarball),
            'registry.npmjs.org/@kabinet/tinymce' => ['versions' => ['0.1.0' => ['dist' => [
                'tarball' => 'https://registry.npmjs.org/tinymce.tgz', 'integrity' => 'sha512-'.base64_encode(hash('sha512', $tarball, true)),
            ]]]],
            'registry.npmjs.org/tinymce.tgz' => Http::response($tarball),
        ]);

        $this->artisan('kabinet:plugin install @kabinet/tabs')
            ->expectsOutputToContain('Installed @kabinet/tabs 0.1.1')
            ->expectsOutputToContain('laravel/framework is installed already')
            ->assertSuccessful();
        $this->artisan('kabinet:plugin install @kabinet/tinymce@^0.1')->expectsOutputToContain('Installed @kabinet/tinymce 0.1.0')->assertSuccessful();

        $this->assertSame('tabs', file_get_contents(public_path(Plugin::DIRECTORY.'/kabinet-tabs/index.js')));
        Http::assertSent(fn ($request) => $request->url() === 'https://npm.example.test/tabs.tgz' && $request->hasHeader('Authorization', 'Bearer secret'));
        Http::assertNotSent(fn ($request) => str_starts_with($request->url(), 'https://registry.npmjs.org') && $request->hasHeader('Authorization'));
        $this->assertSame([asset(Plugin::DIRECTORY.'/kabinet-tabs').'/?v=0.1.1', asset(Plugin::DIRECTORY.'/kabinet-tinymce').'/?v=0.1.0'], Plugin::urls());
        $this->artisan('kabinet:plugin list')->expectsOutputToContain('@kabinet/tabs')->assertSuccessful();

        $this->artisan('kabinet:plugin remove @kabinet/tabs')->expectsOutputToContain('composer remove laravel/framework')->assertSuccessful();
        $this->assertSame([asset(Plugin::DIRECTORY.'/kabinet-tinymce').'/?v=0.1.0'], Plugin::urls());
    }

    public function test_install_updates_the_plugins_within_their_ranges(): void
    {
        $old = $this->tarball(['package/dist/plugin/plugin.json' => '{}', 'package/dist/plugin/index.js' => 'old']);
        $new = $this->tarball(['package/dist/plugin/plugin.json' => '{}', 'package/dist/plugin/index.js' => 'new']);
        $release = fn (string $tarball, string $url) => ['dist' => ['tarball' => $url, 'integrity' => 'sha512-'.base64_encode(hash('sha512', $tarball, true))]];
        $versions = ['0.1.0' => $release($old, 'https://registry.npmjs.org/old.tgz')];
        Http::fake(function ($request) use (&$versions, $old, $new) {
            return match ($request->url()) {
                'https://registry.npmjs.org/@kabinet/tabs' => Http::response(['dist-tags' => ['latest' => array_key_last($versions)], 'versions' => $versions]),
                'https://registry.npmjs.org/old.tgz' => Http::response($old),
                'https://registry.npmjs.org/new.tgz' => Http::response($new),
                default => Http::response(null, 404),
            };
        });
        $this->artisan('kabinet:plugin install @kabinet/tabs')->assertSuccessful();

        // 0.1.1 is in `^0.1.0`, 0.2.0 isn't.
        $versions += ['0.1.1' => $release($new, 'https://registry.npmjs.org/new.tgz'), '0.2.0' => $release($old, 'https://registry.npmjs.org/old.tgz')];
        $this->artisan('kabinet:install --plugins')->expectsOutputToContain('Updated @kabinet/tabs 0.1.0 to 0.1.1')->assertSuccessful();

        $this->assertSame('new', file_get_contents(public_path(Plugin::DIRECTORY.'/kabinet-tabs/index.js')));
        $this->artisan('kabinet:install --plugins')->doesntExpectOutputToContain('Updated')->assertSuccessful();
    }

    public function test_a_plugin_whose_download_does_not_match_its_hash_is_not_installed(): void
    {
        Http::fake([
            'registry.npmjs.org/@kabinet/tabs' => ['dist-tags' => ['latest' => '0.1.1'], 'versions' => ['0.1.1' => ['dist' => [
                'tarball' => 'https://registry.npmjs.org/tabs.tgz', 'integrity' => 'sha512-AAAA',
            ]]]],
            'registry.npmjs.org/tabs.tgz' => Http::response($this->tarball(['package/dist/plugin/plugin.json' => '{}'])),
        ]);

        $this->artisan('kabinet:plugin install @kabinet/tabs')->expectsOutputToContain('does not match')->assertFailed();
        $this->assertSame([], Plugin::urls());
    }

    /** @param array<string, string> $files */
    private function tarball(array $files): string
    {
        $tar = sys_get_temp_dir().'/kabinet-test-'.uniqid().'.tar';
        $archive = new PharData($tar);
        foreach ($files as $name => $contents) {
            $archive->addFromString($name, $contents);
        }
        $archive->compress(\Phar::GZ);
        $gz = file_get_contents("{$tar}.gz");
        @unlink($tar);
        @unlink("{$tar}.gz");

        return $gz;
    }

    public function test_install_leaves_the_apps_own_files_alone(): void
    {
        $this->keep(config_path('kabinet.php'), app_path('Providers/KabinetServiceProvider.php'), base_path('bootstrap/providers.php'), config_path('app.php'));
        file_put_contents(config_path('kabinet.php'), "<?php return ['prefix' => '/admin'];");

        $this->artisan('kabinet:install')->expectsOutputToContain('exists, left as is')->assertSuccessful();

        $this->assertSame(['prefix' => '/admin'], require config_path('kabinet.php'));
    }

    public function test_resource_writes_the_resource_and_the_models_policy_with_a_scope(): void
    {
        $this->keep(app_path('Policies/InvoicePolicy.php'));

        $this->artisan('kabinet:resource', ['name' => 'Invoice'])->assertSuccessful();

        $resource = file_get_contents(app_path('Kabinet/InvoiceResource.php'));
        $this->assertStringContainsString('class InvoiceResource extends Resource', $resource);
        $this->assertStringContainsString('public const MODEL = Invoice::class;', $resource);
        $this->assertStringContainsString("public const NAME = 'invoices';", $resource);
        $this->assertStringContainsString("public const LABEL = 'Invoices';", $resource);
        $this->assertStringContainsString('use App\\Models\\Invoice;', $resource);
        $policy = file_get_contents(app_path('Policies/InvoicePolicy.php'));
        $this->assertStringContainsString('public function scope(User $user, Builder $query): Builder', $policy);
        $this->assertStringContainsString('public function view(User $user, Invoice $invoice): bool', $policy);
        $this->assertStringContainsString('use Kabinet\\Laravel\\Tests\\Fixtures\\User;', $policy);
    }

    public function test_resource_takes_a_model_and_keeps_an_existing_policy(): void
    {
        $this->keep(app_path('Policies/LineItemPolicy.php'));
        file_put_contents(app_path('Policies/LineItemPolicy.php'), '<?php // the app\'s');

        $this->artisan('kabinet:resource', ['name' => 'OrderLineResource', '--model' => 'Shop\\LineItem'])
            ->expectsOutputToContain('give it a scope() method')
            ->assertSuccessful();

        $resource = file_get_contents(app_path('Kabinet/OrderLineResource.php'));
        $this->assertStringContainsString('use Shop\\LineItem;', $resource);
        $this->assertStringContainsString("public const NAME = 'line-items';", $resource);
        $this->assertSame('<?php // the app\'s', file_get_contents(app_path('Policies/LineItemPolicy.php')));
    }

    public function test_page_writes_a_page(): void
    {
        $this->artisan('kabinet:page', ['name' => 'SalesReport'])->assertSuccessful();

        $page = file_get_contents(app_path('Kabinet/SalesReportPage.php'));
        $this->assertStringContainsString("public const NAME = 'sales-report';", $page);
        $this->assertStringContainsString("public const LABEL = 'Sales Report';", $page);
    }
}
