<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;
use Kabinet\Laravel\Tests\Fixtures\User;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/** The panel's notification channel: a user joins only their own, and only while the panel allows them. */
final class UserChannelTest extends TestCase
{
    public function test_a_user_joins_only_their_own_channel(): void
    {
        $ann = $this->user();

        $this->assertTrue(self::joins($ann, "kabinet.users.{$ann->id}"));
        $this->assertFalse(self::joins($ann, 'kabinet.users.999'));
    }

    public function test_a_user_the_panel_no_longer_allows_joins_none(): void
    {
        $shut = $this->user('shut@example.test', allowed: false);

        $this->assertFalse(self::joins($shut, "kabinet.users.{$shut->id}"));
    }

    /** Laravel's own check of the registered rules, as its broadcasting auth route runs it. */
    private static function joins(User $user, string $channel): bool
    {
        $request = Request::create('/broadcasting/auth', 'POST');
        $request->setUserResolver(fn () => $user);
        try {
            (fn () => $this->verifyUserCanAccessChannel($request, $channel))->call(Broadcast::driver());

            return true;
        } catch (AccessDeniedHttpException) {
            return false;
        }
    }
}
