<?php

namespace Kabinet\Laravel;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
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
        $domain = config('kabinet.domain');
        // A route domain's `{parameter}` stands for any one label.
        $host = $domain === null || Str::is(preg_replace('/\{[^}]+\}/', '*', $domain), $request->getHost());

        return $host && $request->is($prefix, "{$prefix}/*");
    }
}
