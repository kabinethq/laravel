<?php

namespace Kabinet\Laravel;

use Closure;
use Illuminate\Http\Request;
use Kabinet\Http\HttpError;
use Kabinet\Panel;
use Symfony\Component\HttpFoundation\Response;

/** After `auth:kabinet`: a signed-in user the panel no longer allows (`Panel::allow`) gets a 403. */
final class AllowedUser
{
    public function handle(Request $request, Closure $next): Response
    {
        app(Panel::class)->allows($request->user()) || throw new HttpError(403);

        return $next($request);
    }
}
