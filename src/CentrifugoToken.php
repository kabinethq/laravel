<?php

namespace Kabinet\Laravel;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Auth;
use Kabinet\Laravel\Ports\BroadcastNotifications;
use Kabinet\Kabinet;
use Kabinet\Realtime;

/**
 * Centrifugo's tokens for the signed-in user, signed with the connection's `secret`: the connection
 * token, or with `channel` in the body the token to join it, when the app's `Broadcast::channel` allows
 * it (as Pusher's auth checks the same rules). A guest, or a channel no rule allows, gets a 403.
 */
final class CentrifugoToken
{
    public function __invoke(Request $request): JsonResponse
    {
        $user = Auth::guard('kabinet')->user() ?? abort(403);
        // Signed in, but no longer let into the panel (`Kabinet::allow`): no token, as no API request.
        app(Kabinet::class)->allows($user) || abort(403);
        $id = (string) $user->getAuthIdentifier();
        $secret = BroadcastNotifications::connection()['secret'];
        $channel = $request->input('channel');
        if (! is_string($channel) || $channel === '') {
            return response()->json(['token' => Realtime::centrifugoToken($id, $secret)]);
        }

        // Laravel's own check: the first matching rule decides, none matching is a 403. Its answer is the
        // driver's, which we don't need; Centrifugo's is our token.
        $broadcaster = Broadcast::driver();
        (fn () => $this->verifyUserCanAccessChannel($request, $channel))->call($broadcaster);

        return response()->json(['token' => Realtime::centrifugoSubscriptionToken($id, $channel, $secret)]);
    }
}
