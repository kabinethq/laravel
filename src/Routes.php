<?php

namespace Kabinet\Laravel;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Kabinet\Backend;
use Kabinet\Http\Api;
use Kabinet\Http\Request as PanelRequest;
use Kabinet\Http\Response as PanelResponse;
use Kabinet\Http\UploadedFile as PanelFile;
use Kabinet\Laravel\Ports\BroadcastNotifications;
use Kabinet\Panel;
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
            });
            self::handler('get', '/resources/{resource}/records/{id}/files/{field}', 'recordFile');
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
        // Laravel's channel auth (`socket_id` + `channel_name`): a user joins only their own channel.
        // No CSRF check: Laravel 11+ leaves it out itself, before 11 the app's `$except` had to.
        Broadcast::routes(['prefix' => Backend::prefix(), 'middleware' => ['web'], 'excluded_middleware' => [Csrf::middleware()]]);
        // The panel's guard, whatever the app's default one is.
        Broadcast::channel('kabinet.users.{id}', fn (Authenticatable $user, string $id) => (string) $user->getAuthIdentifier() === $id, ['guards' => ['kabinet']]);
    }

    /** A file of `Run::DISK` as an attachment named as the file. */
    public static function download(string $path): Response
    {
        // By the extension: guessing from the content takes an XLSX file for a zip.
        $type = MimeTypes::getDefault()->getMimeTypes(pathinfo($path, PATHINFO_EXTENSION))[0] ?? 'application/octet-stream';
        $name = basename($path);

        return Storage::disk(Run::DISK)->download($path, $name, ['Content-Type' => $type, 'Content-Disposition' => PanelResponse::disposition('attachment', $name)]);
    }

    /** A route to the `Api` handler `handler`, which takes the route's parameters in their order. */
    private static function handler(string $method, string $uri, string $handler): void
    {
        Route::{$method}($uri, fn (Request $request) => self::response(
            (new Api(app(Panel::class)))->{$handler}(self::request($request), ...array_values($request->route()->parameters())),
        ));
    }

    /** The body as the middleware left it: TrimStrings and ConvertEmptyStringsToNull have cleaned it, passwords aside. */
    private static function request(Request $request): PanelRequest
    {
        $multipart = str_starts_with((string) $request->header('content-type'), 'multipart/form-data');

        return new PanelRequest(
            user: $request->user(),
            query: $request->query(),
            input: $multipart ? self::files($request->all()) : self::untrimmedPasswords($request->json()->all(), $request->getContent()),
            content: $multipart ? '' : $request->getContent(),
            multipart: $multipart,
            files: self::files($request->allFiles()),
        );
    }

    /**
     * `values`' passwords as sent: TrimStrings spares a top-level `password` (sign-in's), not a nested one, so a
     * password set with spaces around it would never sign in. Laravel 9 has no `TrimStrings::except()` to spare them.
     */
    private static function untrimmedPasswords(array $input, string $body): array
    {
        $sent = json_decode($body, true)['values'] ?? null;
        foreach (['password', 'password_confirmation', 'current_password'] as $key) {
            if (is_string($sent[$key] ?? null) && is_array($input['values'] ?? null)) {
                $input['values'][$key] = $sent[$key];
            }
        }

        return $input;
    }

    /** `input` with Laravel's uploads as the core's, at any depth. */
    private static function files(array $input): array
    {
        return array_map(fn (mixed $value) => match (true) {
            $value instanceof UploadedFile => new PanelFile($value->getClientOriginalName(), (string) $value->getRealPath(), (int) $value->getSize(), $value->isValid()),
            is_array($value) => self::files($value),
            default => $value,
        }, $input);
    }

    private static function response(PanelResponse $response): Response
    {
        return match (true) {
            $response->download => self::download($response->file),
            $response->file !== null => Storage::disk(Run::DISK)->response($response->file, basename($response->file), $response->headers),
            $response->status === 204 => response()->noContent(),
            default => response()->json($response->data, $response->status, $response->headers),
        };
    }
}
