<?php

namespace Kabinet\Laravel;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Kabinet\Laravel\Ports\BroadcastNotifications;
use Kabinet\Realtime;

/**
 * Centrifugo's connection token for the signed-in user, signed with the connection's `secret`. A guest
 * gets a 403. Signed here, not by the broadcaster package: its auth endpoint answers per channel, and
 * the protocol needs only the connection token.
 */
final class CentrifugoToken
{
    public function __invoke(): JsonResponse
    {
        $user = Auth::guard('kabinet')->user() ?? abort(403);
        $token = Realtime::centrifugoToken((string) $user->getAuthIdentifier(), BroadcastNotifications::connection()['secret']);

        return response()->json(['token' => $token]);
    }
}
