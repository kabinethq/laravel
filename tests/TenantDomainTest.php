<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Laravel\Tests\Fixtures\Post;

/** A `{tenant}` in `kabinet.domain`: the handlers still get the path's parameters, not the host's. */
final class TenantDomainTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        $app['config']->set('kabinet.domain', '{tenant}.example.test');
        parent::defineEnvironment($app);
    }

    public function test_the_hosts_parameters_are_not_the_handlers(): void
    {
        $user = $this->signIn();
        $post = Post::create(['title' => 'Alpha', 'status' => 'draft', 'user_id' => $user->id]);

        $this->getJson("http://acme.example.test/kabinet/resources/posts/records/{$post->id}")
            ->assertOk()->assertJsonPath('values.title', 'Alpha');
    }
}
