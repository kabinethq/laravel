<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Kabinet\Laravel\Tests\Fixtures\Meeting;
use Kabinet\Laravel\Tests\Fixtures\MeetingPolicy;
use Kabinet\Laravel\Tests\Fixtures\MeetingResource;
use Kabinet\Kabinet;

/** Eloquent's `date` and `datetime` casts through the API, in an app east of UTC: no day slips, no hour shifts. */
final class DatesTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet->resource(MeetingResource::class));
        $app['config']->set('app.timezone', 'Europe/Kyiv');
        date_default_timezone_set('Europe/Kyiv');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Gate::policy(Meeting::class, MeetingPolicy::class);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        date_default_timezone_set('UTC');
    }

    public function test_a_day_and_a_moment_round_trip(): void
    {
        $this->signIn();

        $created = $this->postJson('/kabinet/resources/meetings/records', ['values' => ['title' => 'Kickoff', 'day' => '2026-12-07', 'starts_at' => '2026-12-07T08:15:00Z']])
            ->assertCreated()
            ->assertJsonPath('values.day', '2026-12-07')
            ->assertJsonPath('values.starts_at', '2026-12-07T08:15:00Z');

        // The database holds the app's wall time, as Eloquent writes any Carbon.
        $this->assertSame('2026-12-07 10:15:00', DB::table('meetings')->value('starts_at'));

        $row = $this->getJson('/kabinet/resources/meetings/records')->assertOk()->json('data.0.values');
        $this->assertSame('2026-12-07', $row['day']);
        $this->assertSame('2026-12-07T08:15:00Z', $row['starts_at']);
        $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', $row['created_at']);

        $this->getJson('/kabinet/resources/meetings/records/'.$created->json('id').'/view')->assertOk()
            ->assertJsonPath('values.day', '2026-12-07')->assertJsonPath('values.starts_at', '2026-12-07T08:15:00Z');
    }

    public function test_ranges_of_days_and_of_moments(): void
    {
        $this->signIn();
        // Kyiv wall times: 23:30 on the 6th is 21:30Z, 00:30 on the 7th is 22:30Z on the 6th.
        Meeting::create(['title' => 'Late', 'day' => '2026-12-06', 'starts_at' => '2026-12-06 23:30:00']);
        Meeting::create(['title' => 'Early', 'day' => '2026-12-07', 'starts_at' => '2026-12-07 00:30:00']);

        $this->assertSame(['Early'], $this->titles('?filter[day][from]=2026-12-07'));
        $this->assertSame(['Late'], $this->titles('?filter[day][before]=2026-12-07'));
        // The 7th in Kyiv, as the client sends it.
        $this->assertSame(['Early'], $this->titles('?filter[starts_at][from]=2026-12-06T22:00:00Z&filter[starts_at][before]=2026-12-07T22:00:00Z'));
        $this->getJson('/kabinet/resources/meetings/records?filter[day][from]=07.12.2026')->assertUnprocessable();
    }

    public function test_a_wrong_format_is_a_field_error(): void
    {
        $this->signIn();

        $this->postJson('/kabinet/resources/meetings/records', ['values' => ['title' => 'X', 'day' => '07.12.2026', 'starts_at' => '2026-12-07 10:00']])
            ->assertUnprocessable()
            ->assertJsonPath('errors.day', ['The Day field must be a date (YYYY-MM-DD).'])
            ->assertJsonPath('errors.starts_at', ['The Starts at field must be a date and time (ISO 8601 in UTC).']);
    }

    /** @return list<string> */
    private function titles(string $query): array
    {
        return $this->getJson('/kabinet/resources/meetings/records'.$query.'&sort=title')->assertOk()->json('data.*.values.title');
    }
}
