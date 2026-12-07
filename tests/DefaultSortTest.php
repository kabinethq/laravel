<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Kabinet;
use Kabinet\Laravel\Tests\Fixtures\LatestPostResource;
use Kabinet\Laravel\Tests\Fixtures\Post;

final class DefaultSortTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet->resource(LatestPostResource::class));
    }

    public function test_a_list_without_a_sort_takes_the_table_s_and_the_key_column_replaces_the_client_s(): void
    {
        $ann = $this->signIn();
        foreach (['Alpha', 'Beta', 'Gamma'] as $title) {
            Post::create(['title' => $title, 'status' => 'draft', 'user_id' => $ann->id]);
        }

        $table = $this->getJson('/kabinet/resources/latest_posts/schema')->assertOk()->json('table');
        $this->assertSame(['-id', 'id'], [$table['default_sort'], $table['key_column']]);
        $this->assertSame(['Gamma', 'Beta', 'Alpha'], $this->getJson('/kabinet/resources/latest_posts/records')->json('data.*.values.title'));
        // The client's own sort wins.
        $this->assertSame(['Alpha', 'Beta', 'Gamma'], $this->getJson('/kabinet/resources/latest_posts/records?sort=title')->json('data.*.values.title'));
        // A table without a key column gets neither.
        $this->assertArrayNotHasKey('key_column', $this->getJson('/kabinet/resources/posts/schema')->json('table'));
    }
}
