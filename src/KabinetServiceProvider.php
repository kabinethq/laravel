<?php

namespace Kabinet\Laravel;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\ValidationException;
use Kabinet\Backend;
use Kabinet\Menu;
use Kabinet\Kabinet;
use Kabinet\Http\HttpError;
use Kabinet\Laravel\Ports\BroadcastNotifications;
use Kabinet\Laravel\Ports\DiskFiles;
use Kabinet\Laravel\Ports\EloquentQueries;
use Kabinet\Laravel\Ports\EloquentRecords;
use Kabinet\Laravel\Ports\EloquentRelations;
use Kabinet\Laravel\Ports\GateAccess;
use Kabinet\Laravel\Ports\JobQueue;
use Kabinet\Laravel\Ports\LaravelEvents;
use Kabinet\Laravel\Ports\LaravelTranslator;
use Kabinet\English;
use Kabinet\Validation\ValidationError;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * The kabinet core on Laravel: Eloquent, policies, the local disk and the queue behind its ports;
 * the panel's tables, its `kabinet` guard and its JSON API under `config('kabinet.prefix')` (`/kabinet`
 * by default); notifications through the app's broadcasting driver. What the panel holds is the app's:
 * it binds `Kabinet` as a singleton with its resources and pages.
 */
final class KabinetServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // A config published by an older release lacks the newer keys; the stub fills them in.
        $this->mergeConfigFrom(__DIR__.'/../stubs/config.stub', 'kabinet');
        Backend::use(
            new EloquentRecords,
            new EloquentQueries,
            new EloquentRelations,
            new GateAccess,
            new DiskFiles,
            new JobQueue,
            new LaravelEvents,
            new BroadcastNotifications,
        );
        Backend::mount($this->app['config']->get('kabinet.prefix', '/kabinet'));
        Backend::sign((string) $this->app['config']->get('app.key'));
        $theme = $this->app['config']->get('kabinet.theme', []);
        Backend::theme($theme['default'] ?? 'system', $theme['switcher'] ?? false, $theme['name'] ?? null, $theme['picker'] ?? false);
        Backend::buttons($this->app['config']->get('kabinet.buttons'));
        Backend::headings($this->app['config']->get('kabinet.headings', 'plain'));
        Backend::filtersDropdown((bool) $this->app['config']->get('kabinet.filters_dropdown', false));
        Backend::actionsColumn($this->app['config']->get('kabinet.actions_column', false), (bool) $this->app['config']->get('kabinet.actions_menu', false));
        Backend::timezone($this->app['config']->get('kabinet.timezone'));
        $brand = $this->app['config']->get('kabinet.brand', []);
        Backend::brand($brand['name'] ?? null, $brand['logo'] ?? null);
        Backend::pluginOptions($this->app['config']->get('kabinet.plugin_options', []));
        Backend::translateWith(new LaravelTranslator);
    }

    public function boot(): void
    {
        $this->defineGuard();
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadJsonTranslationsFrom(English::TRANSLATIONS);

        $kernel = $this->app->make(Kernel::class);
        // Kabinet errors are JSON whatever the Accept header says, unknown routes under the prefix too:
        // global, so it runs before routing.
        $kernel->prependMiddleware(ExpectsJson::class);
        if (! class_exists(PreventRequestForgery::class)) {
            $kernel->prependMiddleware(SameOriginToken::class);
        }
        // A guest's write is a 401, not a 419: "sign in" is the answer, a fresh CSRF token wouldn't help.
        // Login has no `auth`, so it still needs the token.
        // Laravel 9 has no `addToMiddlewarePriorityAfter`: last in its list, which ends with `auth`'s.
        $csrf = Csrf::inWeb($kernel);
        method_exists($kernel, 'addToMiddlewarePriorityAfter')
            ? $kernel->addToMiddlewarePriorityAfter(AuthenticatesRequests::class, $csrf)
            : $kernel->appendToMiddlewarePriority($csrf);

        $this->callAfterResolving(ExceptionHandler::class, $this->renderErrors(...));
        $this->callAfterResolving(Kabinet::class, function (Kabinet $kabinet) {
            $kabinet->extendMenu(fn (Menu $menu, object $user) => event(new BuildingMenu($menu, $user)));
            $kabinet->richText($this->app['config']->get('kabinet.rich_text', []));
        });

        if ($this->app->runningInConsole()) {
            $this->commands([Install::class, Plugin::class, MakeResource::class, MakePage::class, PruneUploads::class]);
        }
        $this->callAfterResolving(Schedule::class, fn (Schedule $schedule) => $schedule->command(PruneUploads::class)->daily());

        if (! $this->app->routesAreCached()) {
            // `web`: cookies, the session and CSRF, as for any Laravel SPA on the same site. `CheckProtocol` before
            // it: a client of another protocol gets a 426 before a 401 or a 419 (not in the priority list, so it stays first).
            // `kabinet.domain`: the panel on a host of its own (`admin.example.com`); null serves it on any.
            Route::middleware([CheckProtocol::class, 'web'])->domain(config('kabinet.domain'))->group(Routes::register(...));
            Route::domain(config('kabinet.domain'))->group(Routes::frontend(...));
        }
    }

    /**
     * The guard every panel route signs in with, unless the app defines its own `kabinet` guard. Its users are a
     * `kabinet` user provider's when the app or a package defines one, else whom the app's default guard signs in.
     * At boot, not register: a package's provider may register after this one.
     */
    private function defineGuard(): void
    {
        $config = $this->app['config'];
        if ($config->has('auth.guards.kabinet')) {
            return;
        }
        $provider = $config->has('auth.providers.kabinet')
            ? 'kabinet'
            : $config->get('auth.guards.'.$config->get('auth.defaults.guard').'.provider', 'users');
        $config->set('auth.guards.kabinet', ['driver' => 'session', 'provider' => $provider]);
    }

    /**
     * The protocol's HTTP errors carry the status text only ("Not Found"), as the Rust backend's;
     * Laravel would name the route, the method or the model. A CSRF failure (419, no standard status
     * text) keeps Laravel's "CSRF token mismatch.", and a throttled login its "Too Many Attempts.":
     * the protocol adopted both. The core's errors are the app's answers, not failures to report.
     */
    private function renderErrors(ExceptionHandler $handler): void
    {
        // Before Laravel 11 a console run gets Collision's handler, which has neither: nothing to render there.
        if (! method_exists($handler, 'renderable')) {
            return;
        }
        $handler->reportable(fn (HttpError|ValidationError $answer) => false);
        // Laravel's own 422: `message` the first error, "(and N more errors)".
        $handler->renderable(fn (ValidationError $invalid, Request $request) => $handler->render($request, ValidationException::withMessages($invalid->errors())));
        $handler->renderable(fn (HttpError $error) => response()->json(
            ['message' => Backend::translator()->translate($error->getMessage() ?: Response::$statusTexts[$error->status])],
            $error->status,
        ));
        $handler->renderable(fn (HttpExceptionInterface $e, Request $request) => ExpectsJson::isPanel($request) ? response()->json(
            ['message' => $e->getPrevious() instanceof TokenMismatchException || $e instanceof ThrottleRequestsException
                ? __($e->getMessage())
                : Backend::translator()->translate(Response::$statusTexts[$e->getStatusCode()])],
            $e->getStatusCode(),
            $e->getHeaders(),
        ) : null);
    }
}
