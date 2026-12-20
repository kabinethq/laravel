<?php

namespace Kabinet\Laravel\Tests;

use InvalidArgumentException;
use Kabinet\Effect;
use Kabinet\Kabinet;
use Kabinet\Laravel\Tests\Fixtures\PagedPostResource;
use Kabinet\Laravel\Tests\Fixtures\Post;
use Kabinet\RecordPage;
use LogicException;

/** A record's own pages (`RecordPage`), opened by an action, and values shown as links (`url`). */
final class RecordPagesTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet->resource(PagedPostResource::class)->validate());
    }

    public function test_a_record_page_is_in_the_schema_and_read_by_its_name(): void
    {
        $user = $this->signIn();
        $post = Post::create(['title' => 'Alpha', 'status' => 'draft', 'user_id' => $user->id]);
        $secret = Post::create(['title' => 'Beta', 'status' => 'secret', 'user_id' => $user->id]);

        $schema = $this->getJson('/kabinet/resources/paged_posts/schema')->assertOk();
        $this->assertSame(['name' => 'stats', 'label' => 'Stats'], array_diff_key($schema->json('pages.record.0'), ['layout' => 1]));
        $this->assertSame('infolist', $schema->json('pages.record.0.layout.0.type'));

        $this->getJson("/kabinet/resources/paged_posts/records/{$post->id}/view?page=stats")->assertOk()->assertJsonPath('values.title', 'Alpha');
        $this->getJson("/kabinet/resources/paged_posts/records/{$secret->id}/view?page=stats")->assertForbidden();
        $this->getJson("/kabinet/resources/paged_posts/records/{$secret->id}/view")->assertOk();
        $this->getJson("/kabinet/resources/paged_posts/records/{$post->id}/view?page=nope")->assertNotFound();
    }

    public function test_a_relation_only_a_record_page_lists_is_read_only_where_that_page_lets_the_user_in(): void
    {
        $user = $this->signIn();
        $post = Post::create(['title' => 'Alpha', 'status' => 'draft', 'user_id' => $user->id]);
        $secret = Post::create(['title' => 'Beta', 'status' => 'secret', 'user_id' => $user->id]);
        $via = fn (Post $post) => http_build_query(['via' => ['resource' => 'paged_posts', 'record' => (string) $post->id, 'relation' => 'related']]);

        $this->getJson('/kabinet/resources/posts/records?'.$via($post))->assertOk();
        $this->getJson('/kabinet/resources/posts/records?'.$via($secret))->assertForbidden();
        $this->postJson("/kabinet/resources/paged_posts/records/{$secret->id}/relations/related/attach", ['ids' => [(string) $post->id]])->assertForbidden();
    }

    public function test_an_open_effect_names_the_page(): void
    {
        $this->assertSame('stats', Effect::open('paged_posts', new Post(['id' => 1]), page: 'stats')->jsonSerialize()['page'] ?? null);
    }

    public function test_a_record_page_name_is_not_a_screen(): void
    {
        $this->expectException(InvalidArgumentException::class);
        RecordPage::make('edit', 'Edit', []);
    }

    public function test_a_value_is_a_link_in_a_new_tab_unless_told(): void
    {
        $user = $this->signIn();
        $draft = Post::create(['title' => 'Alpha', 'status' => 'draft', 'user_id' => $user->id]);
        $live = Post::create(['title' => 'Beta', 'status' => 'live', 'user_id' => $user->id]);

        $rows = collect($this->getJson('/kabinet/resources/paged_posts/records')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame(['title' => ['url' => "https://example.test/{$draft->id}", 'new_tab' => true]], $rows[(string) $draft->id]['urls']);
        $this->assertSame(['url' => "/posts/{$live->id}", 'new_tab' => false], $rows[(string) $live->id]['urls']['status']);

        $this->getJson("/kabinet/resources/paged_posts/records/{$draft->id}/view")
            ->assertJsonPath('urls.title', ['url' => 'mailto:Alpha@example.test', 'new_tab' => true]);
    }

    public function test_a_link_to_another_scheme_is_refused(): void
    {
        $user = $this->signIn();
        Post::create(['title' => 'javascript:alert(1)//', 'status' => 'draft', 'user_id' => $user->id]);
        $column = \Kabinet\Table\TextColumn::make('title')->url(fn (Post $post) => $post->title);

        $this->expectException(LogicException::class);
        $column->urlOf(Post::sole());
    }
}
