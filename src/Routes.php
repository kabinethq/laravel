<?php

namespace Kabinet\Laravel;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Kabinet\Backend;
use Kabinet\Http\Response as PanelResponse;
use Kabinet\Kabinet;
use Kabinet\Laravel\Ports\BroadcastNotifications;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Mime\MimeTypes;

/** The panel's routes: the core's `Api` handlers behind Laravel's session, plus what only Laravel serves. */
final class Routes
{
    public static function register(): void
    {
        Route::prefix(Backend::prefix())->group(self::api(...));
        self::realtime();
    }

    /**
     * The prebuilt panel's pages (`Frontend`): every GET under `kabinet.path` on `kabinet.domain`, the API aside.
     * With neither, the panel would take the app's whole site: it isn't served, and the log says why. A page, not
     * the API: no protocol check, no session.
     */
    public static function frontend(): void
    {
        if (config('kabinet.frontend', 'local') === false) {
            return;
        }
        $path = trim((string) config('kabinet.path'), '/');
        if ($path === '' && config('kabinet.domain') === null) {
            Log::warning('kabinet: the prebuilt panel is not served. Give it a host (kabinet.domain) or a path (kabinet.path), or set kabinet.frontend to false.');

            return;
        }
        $api = preg_quote(trim(Backend::prefix(), '/'), '#');
        $route = Route::get($path === '' ? '/{page?}' : "/{$path}/{page?}", Frontend::class);
        $path === '' ? $route->where('page', "(?!{$api}(/|\$)).*") : $route->where('page', '.*');
    }

    private static function api(): void
    {
        Route::middleware(EncodeJson::class)->group(function () {
            Route::get('/csrf-cookie', [SessionController::class, 'csrfCookie']);
            Route::post('/login', [SessionController::class, 'login']);
        });

        Route::middleware(['auth:kabinet', AllowedUser::class, EncodeJson::class])->group(function () {
            Route::get('/me', [SessionController::class, 'me']);
            Route::post('/logout', [SessionController::class, 'logout']);
            self::handler('get', '/bootstrap', 'bootstrap');
            self::handler('get', '/search', 'search');
            self::handler('get', '/pages/{page}/schema', 'page');
            self::handler('post', '/pages/{page}/actions/{action}', 'pageAction');
            self::handler('get', '/pages/{page}/endpoints/{endpoint}', 'pageGet');
            self::handler('post', '/pages/{page}/endpoints/{endpoint}', 'pagePost');
            self::handler('get', '/metrics/{metric}', 'metric');
            self::handler('get', '/resources/{resource}/schema', 'schema');
            self::handler('get', '/resources/{resource}/records', 'index');
            self::handler('post', '/resources/{resource}/records', 'store');
            self::handler('get', '/resources/{resource}/records/{id}', 'show');
            self::handler('get', '/resources/{resource}/records/{id}/view', 'view');
            self::handler('patch', '/resources/{resource}/records/{id}', 'update');
            self::handler('delete', '/resources/{resource}/records/{id}', 'destroy');
            self::handler('post', '/resources/{resource}/records/{id}/restore', 'restore');
            self::handler('get', '/resources/{resource}/fields/{field}/options', 'options');
            self::handler('post', '/resources/{resource}/form/sync', 'syncNew');
            self::handler('post', '/resources/{resource}/records/{id}/form/sync', 'sync');
            // 30 uploads a minute per user: each is kept on disk until a save takes it or it is pruned.
            Route::middleware(ThrottleRequests::class.':30,1')->group(function () {
                self::handler('post', '/resources/{resource}/fields/{field}/uploads', 'uploadNew');
                self::handler('post', '/resources/{resource}/records/{id}/fields/{field}/uploads', 'upload');
                self::handler('post', '/resources/{resource}/fields/{field}/attachments', 'attachmentNew');
                self::handler('post', '/resources/{resource}/records/{id}/fields/{field}/attachments', 'attachment');
            });
            self::handler('get', '/resources/{resource}/records/{id}/files/{field}', 'recordFile');
            self::handler('get', '/resources/{resource}/records/{id}/relations/{relation}/options', 'relationOptions');
            self::handler('post', '/resources/{resource}/records/{id}/relations/{relation}/attach', 'attach');
            self::handler('post', '/resources/{resource}/records/{id}/relations/{relation}/detach', 'detach');
            self::handler('patch', '/resources/{resource}/records/{id}/relations/{relation}/links/{related}', 'updateLink');
            self::handler('get', '/resources/{resource}/records/{id}/actions/{action}', 'recordActionForm');
            self::handler('post', '/resources/{resource}/records/{id}/actions/{action}', 'recordAction');
            self::handler('post', '/resources/{resource}/actions/{action}', 'resourceAction');
            Route::get('/runs/{run}', [RunController::class, 'show']);
            Route::get('/runs/{run}/file', [RunController::class, 'file']);
            self::handler('get', '/downloads/{id}', 'download');
            Route::get('/notifications', [NotificationController::class, 'index']);
            Route::post('/notifications/read-all', [NotificationController::class, 'readAll']);
            Route::post('/notifications/{id}/read', [NotificationController::class, 'read']);
            // Last: the records' own routes above win over a plugin's name.
            self::handler('get', '/resources/{resource}/records/{id}/{route}', 'recordRoute');
            self::handler('get', '/resources/{resource}/{route}', 'resourceRoute');
            self::handler('post', '/resources/{resource}/{route}', 'postResourceRoute');
        });
    }

    /**
     * The realtime auth endpoint, `{prefix}/broadcasting/auth`, as Laravel registers its own: no `auth`
     * (a guest is refused, 403) and no CSRF check, since authorizing changes nothing.
     */
    private static function realtime(): void
    {
        if (BroadcastNotifications::transport() === 'centrifugo') {
            Route::post(Backend::url('/broadcasting/auth'), CentrifugoToken::class)->withoutMiddleware(Csrf::middleware());

            return;
        }
        // Laravel's channel auth (`socket_id` + `channel_name`), checked against `channels()`.
        // No CSRF check: Laravel 11+ leaves it out itself, before 11 the app's `$except` had to.
        Broadcast::routes(['prefix' => Backend::prefix(), 'middleware' => ['web'], 'excluded_middleware' => [Csrf::middleware()]]);
    }

    /**
     * The panel's channel rule: a user the panel allows joins only their own channel. Apart from `register`, which
     * a route cache skips: the rule is a closure, kept only in memory, so it is registered on every boot.
     */
    public static function channels(): void
    {
        if (BroadcastNotifications::transport() === 'centrifugo') {
            return;
        }
        // The panel's guard, whatever the app's default one is.
        Broadcast::channel('kabinet.users.{id}', fn (Authenticatable $user, string $id) => (string) $user->getAuthIdentifier() === $id
            && app(Kabinet::class)->allows($user), ['guards' => ['kabinet']]);
    }

    /** A file of `Run::DISK` as an attachment named as the file. */
    public static function download(string $path): Response
    {
        // By the extension: guessing from the content takes an XLSX file for a zip.
        $type = MimeTypes::getDefault()->getMimeTypes(pathinfo($path, PATHINFO_EXTENSION))[0] ?? 'application/octet-stream';
        $name = basename($path);

        return Storage::disk(Run::DISK)->download($path, $name, ['Content-Type' => $type, 'Content-Disposition' => PanelResponse::disposition('attachment', $name)]);
    }

    /** A route to the `Api` handler `handler`: a controller action, not a closure, so `route:list` names it. */
    private static function handler(string $method, string $uri, string $handler): void
    {
        // A field's key may hold a `/`: one inside a JSON column, such as `images->image/jpeg`.
        Route::{$method}($uri, [ApiController::class, $handler])->where('field', '.+');
    }
}
