<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Kabinet;
use Kabinet\Laravel\Tests\Fixtures\Post;
use Kabinet\Laravel\Tests\Fixtures\SearchedPostResource;

/** A table's own search, text filters and query hook over Eloquent. */
final class TableQueriesTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet->resource(SearchedPostResource::class));
    }

    public function test_the_table_searches_and_filters_by_the_app_s_queries(): void
    {
        $ann = $this->signIn();
        Post::create(['title' => 'Alpha', 'status' => 'draft', 'user_id' => $ann->id]);
        Post::create(['title' => 'Beta', 'status' => 'published', 'user_id' => $ann->id]);
        Post::create(['title' => 'Draft notes', 'status' => 'published', 'user_id' => $ann->id]);
        $titles = fn (string $query) => $this->getJson("/kabinet/resources/searched_posts/records?$query")->assertOk()->json('data.*.values.title');

        $table = $this->getJson('/kabinet/resources/searched_posts/schema')->json('table');
        $this->assertTrue($table['ui']['search'], 'searchable without searchable columns');
        $this->assertSame('TextFilter', $table['filters'][0]['component']);

        // Its own search: an exact title or status, not `LIKE` ("Draft notes" doesn't match "draft").
        $this->assertSame(['Alpha'], $titles('search=draft'));
        // In its own group: the filter still narrows the search's `or`.
        $this->assertSame([], $titles('search=Alpha&filter[status]=published'));
        $this->assertSame(['Beta', 'Draft notes'], $titles('filter[status]=published'));
        $this->assertSame(['Alpha', 'Beta', 'Draft notes'], $titles('filter[author]='.urlencode($ann->name)));
        $this->assertSame([], $titles('filter[author]=Nobody'));

        // A filter with `display` words its chip; others and blank values are the client's.
        $this->assertSame(['author' => 'by Nobody'], $this->getJson('/kabinet/resources/searched_posts/records?filter[author]=Nobody&filter[status]=published')->json('chips'));
        $this->assertArrayNotHasKey('chips', $this->getJson('/kabinet/resources/searched_posts/records?filter[author]=')->json());

        // The query hook saw the filters and eager loaded what the computed column reads.
        $authors = $this->getJson('/kabinet/resources/searched_posts/records?filter[status]=published')->json('data.*.values.author');
        $this->assertSame([$ann->name, $ann->name], $authors);
        $this->assertSame(['status' => 'published'], SearchedPostResource::$filters);
    }
}
