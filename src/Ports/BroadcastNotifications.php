<?php

namespace Kabinet\Laravel\Ports;

use Kabinet\Backend;
use Kabinet\Laravel\Notification;
use Kabinet\Ports\Notifications;
use Kabinet\Realtime;

/**
 * The push goes through Laravel's broadcasting with the app's driver; kabinet only tells the browser
 * what that driver speaks and where to connect.
 */
final class BroadcastNotifications implements Notifications
{
    /**
     * The transport of the app's default broadcasting connection: `pusher` for Reverb and Pusher,
     * `centrifugo` for a Centrifugo broadcaster, null for a driver kabinet doesn't know (`log`, `null`,
     * Ably, …), and the browser only polls.
     */
    public static function transport(): ?string
    {
        return match (self::connection()['driver'] ?? null) {
            'reverb', 'pusher' => 'pusher',
            'centrifugo' => 'centrifugo',
            default => null,
        };
    }

    /** The default broadcasting connection's config. */
    public static function connection(): array
    {
        return config('broadcasting.connections.'.config('broadcasting.default')) ?? [];
    }

    /** Only public settings: the secrets sign tokens here and never leave the server. */
    public function realtime(object $user): ?array
    {
        $transport = self::transport();
        $where = match ($transport) {
            'pusher' => self::pusher(self::connection()),
            'centrifugo' => self::centrifugo(self::connection()),
            default => null,
        };

        return $where === null ? null : [
            'transport' => $transport,
            ...$where,
            'auth_endpoint' => Backend::url('/broadcasting/auth'),
            'channel' => Notification::channel($user)->name,
            'event' => Realtime::EVENT,
        ];
    }

    /**
     * ponytail: the browser connects where the backend does (`host`); give it its own host when the
     * server sits behind a proxy.
     */
    private static function pusher(array $connection): array
    {
        $options = $connection['options'] ?? [];

        return [
            'key' => $connection['key'],
            'host' => $options['host'] ?? 'ws-'.($options['cluster'] ?? 'mt1').'.pusher.com',
            'port' => (int) ($options['port'] ?? 443),
            'scheme' => $options['scheme'] ?? 'https',
        ];
    }

    /** The WebSocket endpoint of the server the backend publishes to (`url`, its HTTP API). */
    private static function centrifugo(array $connection): array
    {
        return ['url' => Realtime::centrifugoUrl($connection['url'])];
    }
}
