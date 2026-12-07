<?php

namespace Kabinet\Laravel;

use Illuminate\Foundation\Http\Kernel;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;

/** Laravel's CSRF middleware: `PreventRequestForgery` since 13, `VerifyCsrfToken` before (an app's own extends it). */
final class Csrf
{
    public static function middleware(): string
    {
        return class_exists(PreventRequestForgery::class) ? PreventRequestForgery::class : VerifyCsrfToken::class;
    }

    /** The one the app's `web` group runs, for the priority list: it matches a class and its interfaces, not its
     * parents, and an app before Laravel 11 runs its own subclass. */
    public static function inWeb(Kernel $kernel): string
    {
        foreach ($kernel->getMiddlewareGroups()['web'] ?? [] as $middleware) {
            if (is_string($middleware) && is_a($middleware, self::middleware(), true)) {
                return $middleware;
            }
        }

        return self::middleware();
    }
}
