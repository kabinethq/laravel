<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Broadcasting\BroadcastManager;
use Illuminate\Broadcasting\Broadcasters\NullBroadcaster;
use Illuminate\Support\Facades\Broadcast;
use Kabinet\Laravel\Tests\Fixtures\User;

/** Centrifugo's tokens: the connection's, and a channel's when the app's `Broadcast::channel` allows it. */
final class CentrifugoChannelsTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('broadcasting.connections.centrifugo', ['driver' => 'centrifugo', 'secret' => 'secret']);
        // The broadcaster package is the app's; its checks are Laravel's own, which the null one shares.
        $app->make(BroadcastManager::class)->extend('centrifugo', fn () => new NullBroadcaster);
        parent::defineEnvironment($app);
        $app['config']->set('broadcasting.default', 'centrifugo');
    }

    public function test_the_connection_token_needs_no_channel(): void
    {
        $user = $this->signIn();

        $token = $this->postJson('/kabinet/broadcasting/auth')->assertOk()->json('token');

        $this->assertSame((string) $user->id, self::claims($token)['sub']);
        $this->assertArrayNotHasKey('channel', self::claims($token));
    }

    public function test_a_channel_the_app_allows_gets_a_subscription_token(): void
    {
        $user = $this->signIn();
        Broadcast::channel('orders.{id}', fn (User $who, string $id) => $id === '42', ['guards' => ['kabinet']]);

        $token = $this->postJson('/kabinet/broadcasting/auth', ['channel' => 'orders.42'])->assertOk()->json('token');

        $this->assertSame(['sub' => (string) $user->id, 'channel' => 'orders.42'], array_diff_key(self::claims($token), ['exp' => 0]));
        $this->postJson('/kabinet/broadcasting/auth', ['channel' => 'orders.7'])->assertForbidden();
        $this->postJson('/kabinet/broadcasting/auth', ['channel' => 'invoices'])->assertForbidden();
    }

    public function test_a_guest_gets_no_token(): void
    {
        $this->postJson('/kabinet/broadcasting/auth')->assertForbidden();
    }

    public function test_a_user_the_panel_no_longer_allows_gets_no_token(): void
    {
        $this->signIn($this->user(allowed: false));

        $this->postJson('/kabinet/broadcasting/auth')->assertForbidden();
    }

    private static function claims(string $token): array
    {
        return json_decode(base64_decode(strtr(explode('.', $token)[1], '-_', '+/')), true);
    }
}
