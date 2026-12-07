<?php

namespace Kabinet\Laravel;

use Closure;
use Illuminate\Http\Request;
use Kabinet\Backend;

/** The panel is an API: a request under its prefix gets JSON back, errors included, whatever it accepts. */
final class ExpectsJson
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (self::isPanel($request)) {
            $request->headers->set('Accept', 'application/json');
        }

        return $next($request);
    }

    public static function isPanel(Request $request): bool
    {
        $prefix = ltrim(Backend::prefix(), '/');

        return $request->is($prefix, "{$prefix}/*");
    }
}
