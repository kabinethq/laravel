<?php

namespace Kabinet\Laravel;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Notifications\DatabaseNotification;

/** A panel notification as stored: Laravel's database notification in the panel's own table, apart from the app's. */
final class StoredNotification extends DatabaseNotification
{
    protected $table = 'kabinet_notifications';

    /** `user`'s panel notifications, newest first. */
    public static function of(Model $user): MorphMany
    {
        return $user->morphMany(self::class, 'notifiable')->latest();
    }
}
