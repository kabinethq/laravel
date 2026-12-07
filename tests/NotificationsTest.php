<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Kabinet\Laravel\Notification;
use Kabinet\Laravel\NotificationChannel;
use Kabinet\Laravel\StoredNotification;
use Kabinet\Laravel\Tests\Fixtures\User;

/** Each user's panel notifications, kept in `kabinet_notifications` apart from the app's own. */
final class NotificationsTest extends TestCase
{
    public function test_a_user_lists_and_reads_only_their_own_notifications(): void
    {
        $ann = $this->user('ann@example.test');
        $bob = $this->user('bob@example.test');
        Carbon::setTestNow('2026-12-03 10:15:30');
        $this->notify($ann, 'First');
        $this->notify($bob, 'Bob’s');
        Carbon::setTestNow('2026-12-03 10:16:00');
        $this->notify($ann, 'Second');
        $this->signIn($ann);

        $list = $this->getJson('/kabinet/notifications')->assertOk()->assertJsonPath('meta.unread', 2);
        $this->assertSame(['Second', 'First'], $list->json('data.*.title'));
        $second = $list->json('data.0');
        $this->assertTrue(Str::isUuid($second['id']));
        $this->assertSame(['title' => 'Second', 'body' => 'Done.', 'status' => 'success', 'read_at' => null, 'created_at' => '2026-12-03T10:16:00Z'],
            array_diff_key($second, ['id' => null]));

        $bobs = StoredNotification::of($bob)->value('id');
        $this->postJson("/kabinet/notifications/{$bobs}/read")->assertNotFound();
        $this->postJson('/kabinet/notifications/not-a-uuid/read')->assertNotFound();
        $this->postJson("/kabinet/notifications/{$second['id']}/read")->assertNoContent();
        $this->getJson('/kabinet/notifications')->assertJsonPath('meta.unread', 1)->assertJsonPath('data.0.read_at', '2026-12-03T10:16:00Z');

        $this->postJson('/kabinet/notifications/read-all')->assertNoContent();
        $this->getJson('/kabinet/notifications')->assertJsonPath('meta.unread', 0);
        $this->assertNull(StoredNotification::of($bob)->value('read_at'));
    }

    public function test_they_are_stored_in_the_panels_table_not_the_apps(): void
    {
        $ann = $this->user();
        $this->notify($ann, 'Kept apart');

        $this->assertDatabaseHas('kabinet_notifications', ['notifiable_id' => $ann->id, 'notifiable_type' => User::class, 'type' => Notification::class]);
    }

    public function test_any_users_key_fits_as_kabinet_runs_user_id_does(): void
    {
        // A bigint `notifiable_id` would refuse a UUID key on Postgres.
        $this->assertSame(Schema::getColumnType('kabinet_runs', 'user_id'), Schema::getColumnType('kabinet_notifications', 'notifiable_id'));
    }

    private function notify(User $user, string $title): void
    {
        $user->notifyNow(new Notification($title, 'Done.', Notification::SUCCESS), [NotificationChannel::class]);
    }
}
