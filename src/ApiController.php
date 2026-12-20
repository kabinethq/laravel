<?php

namespace Kabinet\Laravel;

use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Storage;
use Kabinet\Http\Api;
use Kabinet\Http\Request as PanelRequest;
use Kabinet\Http\Response as PanelResponse;
use Kabinet\Http\UploadedFile as PanelFile;
use Kabinet\Kabinet;
use Symfony\Component\HttpFoundation\Response;

/**
 * The core's `Api` behind Laravel: each route names an `Api` handler as its action, which takes the route's
 * parameters in their order. One `callAction` for all of them.
 */
final class ApiController
{
    public function callAction(string $handler, array $parameters): Response
    {
        $request = request();

        return self::response((new Api(app(Kabinet::class)))->{$handler}(self::request($request), ...self::pathParameters($request->route())));
    }

    /** The path's parameters in order: a `kabinet.domain` such as `{tenant}.example.com` puts its own first. */
    private static function pathParameters(Route $route): array
    {
        return array_values(array_diff_key($route->parameters(), array_flip($route->getCompiled()->getHostVariables())));
    }

    /** The body as the middleware left it: TrimStrings and ConvertEmptyStringsToNull have cleaned it, passwords aside. */
    private static function request(Request $request): PanelRequest
    {
        // A request with files is multipart even without the header saying so (Laravel's test client sends none).
        $multipart = $request->allFiles() !== [] || str_starts_with((string) $request->header('content-type'), 'multipart/form-data');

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
            $response->download => Routes::download($response->file),
            $response->file !== null => Storage::disk($response->disk ?? Run::DISK)->response($response->file, basename($response->file), $response->headers),
            $response->status === 204 => response()->noContent(),
            default => response()->json($response->data, $response->status, $response->headers),
        };
    }
}
