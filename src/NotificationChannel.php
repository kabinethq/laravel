<?php

namespace Kabinet\Laravel;

use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification as LaravelNotification;

/** Laravel's `database` channel into the panel's own table (`StoredNotification`), so the app's `notifications` stay its own. */
final class NotificationChannel extends DatabaseChannel
{
    public function send($notifiable, LaravelNotification $notification)
    {
        return StoredNotification::of($notifiable)->create($this->buildPayload($notifiable, $notification));
    }
}
