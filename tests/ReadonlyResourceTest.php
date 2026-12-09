<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Kabinet;
use Kabinet\Laravel\Tests\Fixtures\Post;
use Kabinet\Laravel\Tests\Fixtures\ReadonlyPostResource;

/** `READONLY`: no create or update, whatever the policy says; `MENU = false`: no menu entry. The rest stays. */
final class ReadonlyResourceTest extends TestCase
{
    private const RECORDS = '/kabinet/resources/readonly_posts/records';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet->resource(ReadonlyPostResource::class));
    }

    public function test_nobody_creates_or_updates_but_views_actions_and_deletes_go_by_the_policy(): void
    {
        $ann = $this->signIn();
        $post = Post::create(['title' => 'Mine', 'status' => 'draft', 'user_id' => $ann->id]);

        $this->assertFalse($this->getJson('/kabinet/resources/readonly_posts/schema')->assertOk()->json('can.create'));
        $this->postJson(self::RECORDS, ['values' => ['title' => 'New']])->assertForbidden();
        $this->assertSame(['update' => false, 'delete' => true, 'actions' => ['publish']], $this->getJson(self::RECORDS."/{$post->id}")->assertOk()->json('can'));
        $this->patchJson(self::RECORDS."/{$post->id}", ['values' => ['title' => 'Changed']])->assertForbidden();

        $this->postJson(self::RECORDS."/{$post->id}/actions/publish", ['values' => new \stdClass])->assertOk();
        $this->assertSame('published', $post->fresh()->status);
        $this->deleteJson(self::RECORDS."/{$post->id}")->assertSuccessful();
        $this->assertNull($post->fresh());
    }

    public function test_it_is_out_of_the_menu_but_still_listed_for_the_client(): void
    {
        $this->signIn();
        $bootstrap = $this->getJson('/kabinet/bootstrap')->assertOk();

        $this->assertNotContains('readonly_posts', array_column($bootstrap->json('menu'), 'resource'));
        $this->assertContains('readonly_posts', array_column($bootstrap->json('resources'), 'name'));
    }
}
