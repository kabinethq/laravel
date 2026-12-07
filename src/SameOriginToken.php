<?php

namespace Kabinet\Laravel;

use Closure;
use Illuminate\Http\Request;

/**
 * Before Laravel 13 the CSRF check knows only the token: a panel request the browser marks `Sec-Fetch-Site:
 * same-origin` (a page can't forge it) gets the `XSRF-TOKEN` cookie as its `X-XSRF-TOKEN`, as Laravel 13 trusts
 * it alone. Global, so it runs before the cookie is decrypted: the header takes the cookie as sent.
 */
final class SameOriginToken
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (ExpectsJson::isPanel($request) && $request->headers->get('Sec-Fetch-Site') === 'same-origin'
            && ! $request->headers->has('X-XSRF-TOKEN') && ! $request->headers->has('X-CSRF-TOKEN')
            && $request->cookies->has('XSRF-TOKEN')) {
            $request->headers->set('X-XSRF-TOKEN', $request->cookies->get('XSRF-TOKEN'));
        }

        return $next($request);
    }
}
