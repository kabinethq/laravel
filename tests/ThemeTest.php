<?php

namespace Kabinet\Laravel\Tests;

/** `kabinet.theme` reaches the bootstrap: the look, and the visual theme with its picker. */
final class ThemeTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('kabinet.theme', ['default' => 'dark', 'name' => 'slate', 'picker' => true]);
        parent::defineEnvironment($app);
    }

    public function test_the_bootstrap_carries_the_configured_theme(): void
    {
        $this->signIn();

        // The switcher the app left out stays absent.
        $this->getJson('/kabinet/bootstrap')->assertOk()->assertJsonPath('theme', ['default' => 'dark', 'name' => 'slate', 'picker' => true])
            ->assertJsonMissingPath('timezone');
    }
}
