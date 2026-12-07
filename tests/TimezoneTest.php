<?php

namespace Kabinet\Laravel\Tests;

/** `kabinet.timezone` reaches the bootstrap; without it the key is absent and each user sees their own zone. */
final class TimezoneTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('kabinet.timezone', 'Europe/Kyiv');
        parent::defineEnvironment($app);
    }

    public function test_the_bootstrap_carries_the_configured_time_zone(): void
    {
        $this->signIn();

        $this->getJson('/kabinet/bootstrap')->assertOk()->assertJsonPath('timezone', 'Europe/Kyiv');
    }
}
