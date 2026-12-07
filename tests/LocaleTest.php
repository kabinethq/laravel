<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Support\Facades\Gate;
use Kabinet\Laravel\Tests\Fixtures\Meeting;
use Kabinet\Laravel\Tests\Fixtures\MeetingPolicy;
use Kabinet\Laravel\Tests\Fixtures\MeetingResource;
use Kabinet\Kabinet;

/** `app.locale` is the bootstrap's `locale`, and the core's messages come in it, from the core's `lang/uk.json`. */
final class LocaleTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet->resource(MeetingResource::class));
        $app['config']->set('app.locale', 'uk');
    }

    protected function setUp(): void
    {
        parent::setUp();
        Gate::policy(Meeting::class, MeetingPolicy::class);
    }

    public function test_the_panel_speaks_the_app_s_language(): void
    {
        $this->signIn();

        $this->getJson('/kabinet/bootstrap')->assertJsonPath('locale', 'uk');
        $this->postJson('/kabinet/resources/meetings/records', ['values' => ['day' => '07.12.2026']])
            ->assertUnprocessable()
            ->assertJsonPath('errors.title', ["Поле Title обов'язкове."])
            ->assertJsonPath('errors.day', ['Поле Day має бути датою (РРРР-ММ-ДД).'])
            ->assertJsonPath('message', "Поле Title обов'язкове. (і ще 1 помилка)");
        $this->getJson('/kabinet/resources/meetings/records/404')->assertNotFound()->assertJsonPath('message', 'Не знайдено');
    }
}
