<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Kabinet;
use Kabinet\Laravel\Tests\Fixtures\LinkedPostResource;
use Kabinet\Laravel\Tests\Fixtures\Post;

/** A many-to-many relation manager whose links hold values of their own (`Block::relation(pivot: …)`). */
final class LinkValuesTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet->resource(LinkedPostResource::class)->validate());
    }

    private function url(Post $post, string $path = ''): string
    {
        return "/kabinet/resources/linked_posts/records/{$post->id}/relations/related{$path}";
    }

    private function rows(Post $post): array
    {
        $query = http_build_query(['via' => ['resource' => 'linked_posts', 'record' => (string) $post->id, 'relation' => 'related']]);

        return collect($this->getJson("/kabinet/resources/posts/records?{$query}")->assertOk()->json('data'))->keyBy('id')->all();
    }

    public function test_the_relation_block_carries_the_pivot_fields(): void
    {
        $this->signIn();
        $relation = $this->getJson('/kabinet/resources/linked_posts/schema')->assertOk()->json('pages.edit.1.relation');

        $this->assertSame(['related', 'many_to_many'], [$relation['name'], $relation['kind']]);
        $this->assertSame(['pinned', 'quantity'], array_column($relation['pivot'], 'key'));
        $this->assertSame(['Toggle', 'NumberInput'], array_column($relation['pivot'], 'component'));
    }

    public function test_attach_stores_checked_link_values_and_rows_show_them(): void
    {
        $ann = $this->signIn();
        $post = Post::create(['title' => 'Plan', 'status' => 'draft', 'user_id' => $ann->id]);
        $a = Post::create(['title' => 'A', 'status' => 'draft', 'user_id' => $ann->id]);
        $b = Post::create(['title' => 'B', 'status' => 'draft', 'user_id' => $ann->id]);

        $this->postJson($this->url($post, '/attach'), ['ids' => [(string) $a->id], 'values' => ['quantity' => 0]])
            ->assertUnprocessable()->assertJsonValidationErrors(['quantity']);
        $this->postJson($this->url($post, '/attach'), ['ids' => [(string) $a->id], 'values' => ['pinned' => 1, 'quantity' => 2]])
            ->assertUnprocessable()->assertJsonValidationErrors(['pinned']);
        $this->assertSame(0, $post->related()->count());

        $this->postJson($this->url($post, '/attach'), ['ids' => [(string) $a->id], 'values' => ['pinned' => true, 'quantity' => 3, 'post_id' => 99]])->assertNoContent();
        $this->postJson($this->url($post, '/attach'), ['ids' => [(string) $b->id], 'values' => ['quantity' => 1]])->assertNoContent();
        // Attaching one already linked keeps its link as it is.
        $this->postJson($this->url($post, '/attach'), ['ids' => [(string) $a->id], 'values' => ['quantity' => 9]])->assertNoContent();

        $rows = $this->rows($post);
        $this->assertSame(['pinned' => true, 'quantity' => 3], $rows[(string) $a->id]['pivot']);
        $this->assertSame(['pinned' => false, 'quantity' => 1], $rows[(string) $b->id]['pivot']);
        // Any other list has no link values.
        $this->assertArrayNotHasKey('pivot', $this->getJson('/kabinet/resources/posts/records')->json('data.0'));
    }

    public function test_a_links_values_are_edited_as_the_fields_check_them(): void
    {
        $ann = $this->signIn();
        $post = Post::create(['title' => 'Plan', 'status' => 'draft', 'user_id' => $ann->id]);
        $a = Post::create(['title' => 'A', 'status' => 'draft', 'user_id' => $ann->id]);
        $unlinked = Post::create(['title' => 'C', 'status' => 'draft', 'user_id' => $ann->id]);
        $post->related()->attach($a->id, ['quantity' => 2]);

        $this->patchJson($this->url($post, "/links/{$a->id}"), ['values' => ['pinned' => true, 'quantity' => 256]])
            ->assertUnprocessable()->assertJsonValidationErrors(['quantity']);
        $this->patchJson($this->url($post, "/links/{$a->id}"), ['values' => ['pinned' => true, 'quantity' => 5]])->assertNoContent();
        $this->patchJson($this->url($post, "/links/{$unlinked->id}"), ['values' => ['quantity' => 5]])->assertNotFound();

        $this->assertSame(['pinned' => true, 'quantity' => 5], $this->rows($post)[(string) $a->id]['pivot']);
    }

    public function test_only_who_may_update_the_record_links_and_edits(): void
    {
        $ann = $this->user();
        $post = Post::create(['title' => 'Plan', 'status' => 'published', 'user_id' => $ann->id]);
        $a = Post::create(['title' => 'A', 'status' => 'published', 'user_id' => $ann->id]);
        $post->related()->attach($a->id, ['quantity' => 2]);
        $this->signIn($this->user('bob@example.test'));

        $this->postJson($this->url($post, '/attach'), ['ids' => [(string) $a->id], 'values' => ['quantity' => 1]])->assertForbidden();
        $this->patchJson($this->url($post, "/links/{$a->id}"), ['values' => ['quantity' => 1]])->assertForbidden();
        $this->assertSame(2, $post->related()->withPivot('quantity')->first()->pivot->quantity);
    }
}
