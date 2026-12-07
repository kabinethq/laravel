<?php

namespace Kabinet\Laravel;

use Closure;
use Illuminate\Http\Request;
use Kabinet\Protocol;

/** First of every panel route: a client we can't serve learns it before anything else is checked or written. */
final class CheckProtocol
{
    public function handle(Request $request, Closure $next): mixed
    {
        if (! Protocol::serve((string) $request->header(Protocol::HEADER))) {
            return response()->json(['message' => Protocol::UNSUPPORTED, 'protocol' => Protocol::VERSION], 426);
        }

        return $next($request);
    }
}
