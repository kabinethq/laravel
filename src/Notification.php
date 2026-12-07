<?php

namespace Kabinet\Laravel;

use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Notifications\Notification as LaravelNotification;
use Illuminate\Support\Facades\Broadcast;
use Kabinet\Laravel\Ports\BroadcastNotifications;
use Kabinet\Realtime;

/**
 * A message to one user of the panel: stored in `kabinet_notifications` (`NotificationChannel`), read by polling
 * `…/notifications`, and pushed on the user's own channel (`channel`) as it is stored.
 *
 * The notifiable needs Laravel's `Notifiable` trait.
 */
final class Notification extends LaravelNotification
{
    public const SUCCESS = 'success';

    public const WARNING = 'warning';

    public const DANGER = 'danger';

    public function __construct(public readonly string $title, public readonly string $body, public readonly string $status) {}

    /** The channel only `user` may join, as the app's transport names it (`Realtime`). */
    public static function channel(Authenticatable $user): Channel
    {
        $id = (string) $user->getAuthIdentifier();

        return new Channel(BroadcastNotifications::transport() === 'centrifugo' ? Realtime::centrifugoChannel($id) : Realtime::pusherChannel($id));
    }

    /** The protocol's notification: a list item and, the same JSON, the push. */
    public static function item(DatabaseNotification $stored): array
    {
        return [
            'id' => $stored->id,
            'title' => $stored->data['title'],
            'body' => $stored->data['body'],
            'status' => $stored->data['status'],
            'read_at' => $stored->read_at?->toIso8601ZuluString(),
            'created_at' => $stored->created_at->toIso8601ZuluString(),
        ];
    }

    /** Stored only: the push (`push`) carries the stored row, sent once the store is committed. */
    public function via(object $notifiable): array
    {
        return [NotificationChannel::class];
    }

    public function toDatabase(object $notifiable): array
    {
        return ['title' => $this->title, 'body' => $this->body, 'status' => $this->status];
    }

    /**
     * Pushes the stored notification to its user now, through the app's broadcasting connection, as the
     * protocol's event with the list item as its payload. Straight to the broadcaster: Laravel's `broadcast`
     * channel names the event by its class before 11 and adds `socket` to the payload.
     */
    public function push(object $notifiable): void
    {
        Broadcast::connection()->broadcast([self::channel($notifiable)], Realtime::EVENT, self::item(StoredNotification::findOrFail($this->id)));
    }
}
