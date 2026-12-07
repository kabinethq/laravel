<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Filesystem\Filesystem;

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
        parent::tearDown();
    }

    public function test_install_writes_the_config_and_a_provider_and_registers_it(): void
    {
        $providers = base_path('bootstrap/providers.php');
        $this->keep(config_path('kabinet.php'), app_path('Providers/KabinetServiceProvider.php'), $providers, config_path('app.php'));

        $this->artisan('kabinet:install')->assertSuccessful();

        $this->assertSame(['prefix' => '/kabinet', 'domain' => null, 'theme' => ['default' => 'system', 'switcher' => false, 'name' => null, 'picker' => false]], require config_path('kabinet.php'));
        $provider = file_get_contents(app_path('Providers/KabinetServiceProvider.php'));
        $this->assertStringContainsString("->discover(app_path('Kabinet'), 'App\\Kabinet')", $provider);
        $this->assertStringContainsString('->allow(fn (User $user) => in_array($user->email, [', $provider);
        // The `kabinet` guard's users, not a hard-coded `App\Models\User`.
        $this->assertStringContainsString('use Kabinet\\Laravel\\Tests\\Fixtures\\User;', $provider);
        $registry = file_exists($providers) ? file_get_contents($providers) : file_get_contents(config_path('app.php'));
        $this->assertStringContainsString('App\\Providers\\KabinetServiceProvider::class', $registry);
        $this->assertDirectoryExists(app_path('Kabinet'));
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
