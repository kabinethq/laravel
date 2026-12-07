<?php

namespace Kabinet\Laravel;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Writes JSON as the Rust backend (serde) does: `/` and non-ASCII text as they are, not `\/` and
 * `\u....`, and a float as a float (`298.0`, not `298`).
 */
final class EncodeJson
{
    public function handle(Request $request, Closure $next): mixed
    {
        $response = $next($request);
        if ($response instanceof JsonResponse) {
            // From the original data: `setEncodingOptions` alone re-encodes the decoded JSON, where 298.0 is already 298.
            $data = $response->getOriginalContent();
            $response->setEncodingOptions(JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION)->setData($data);
        }

        return $response;
    }
}
