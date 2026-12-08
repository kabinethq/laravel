<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Kabinet;
use Kabinet\Laravel\Tests\Fixtures\Post;
use Kabinet\Laravel\Tests\Fixtures\PostJsonResource;
use Kabinet\Laravel\Tests\Fixtures\PostOptionsResource;

/** A field or column over a key inside a JSON column, `options->sip`, as Eloquent writes it. */
final class JsonAttributeTest extends TestCase
{
    private const RECORDS = '/kabinet/resources/post_options/records';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet->resource(PostOptionsResource::class)->resource(PostJsonResource::class));
    }

    public function test_a_json_key_is_read_written_checked_sorted_and_searched(): void
    {
        $ann = $this->signIn();
        $post = Post::create(['title' => 'First', 'status' => 'draft', 'user_id' => $ann->id, 'options' => ['sip' => '101', 'color' => 'red']]);
        Post::create(['title' => 'Second', 'status' => 'draft', 'user_id' => $ann->id, 'options' => ['sip' => '042']]);

        $this->assertSame('101', $this->getJson(self::RECORDS."/{$post->id}")->assertOk()->json('values')['options->sip']);

        $this->patchJson(self::RECORDS."/{$post->id}", ['values' => ['options->sip' => '7']])
            ->assertUnprocessable()->assertJsonValidationErrors(['options->sip']);
        $this->patchJson(self::RECORDS."/{$post->id}", ['values' => ['options->sip' => '205']])->assertOk();
        // The rest of the JSON column stays.
        $this->assertSame(['sip' => '205', 'color' => 'red'], $post->fresh()->options);

        $titles = fn (string $query) => array_column($this->getJson(self::RECORDS.'?'.$query)->assertOk()->json('data.*.values'), 'title');
        $this->assertSame(['Second', 'First'], $titles('sort=options->sip'));
        $this->assertSame(['First'], $titles('search=205'));
    }

    public function test_a_number_stored_as_text_is_edited_as_a_number(): void
    {
        $ann = $this->signIn();
        $post = Post::create(['title' => 'First', 'status' => 'draft', 'user_id' => $ann->id, 'options' => ['sip' => '101', 'priority' => '1']]);
        $url = self::RECORDS."/{$post->id}";

        $this->assertSame(1, $this->getJson($url)->assertOk()->json('values')['options->priority']);
        $this->patchJson($url, ['values' => ['options->priority' => 2]])->assertOk();
        $this->assertSame(['sip' => '101', 'priority' => 2], $post->fresh()->options);
        $this->patchJson($url, ['values' => ['options->priority' => null]])->assertOk();
        $this->assertSame(['sip' => '101', 'priority' => null], $post->fresh()->options);
    }

    public function test_a_json_column_is_edited_as_formatted_json_text(): void
    {
        $ann = $this->signIn();
        $post = Post::create(['title' => 'First', 'status' => 'draft', 'user_id' => $ann->id, 'options' => ['sip' => '101', 'path' => 'a/b', 'name' => 'Ярослав']]);
        $url = "/kabinet/resources/post_json/records/{$post->id}";

        $text = $this->getJson($url)->assertOk()->json('values.options');
        $this->assertSame("{\n    \"sip\": \"101\",\n    \"path\": \"a/b\",\n    \"name\": \"Ярослав\"\n}", $text);

        $this->patchJson($url, ['values' => ['options' => '{"sip": ']])->assertUnprocessable()->assertJsonValidationErrors(['options']);
        $this->patchJson($url, ['values' => ['options' => '{"sip": "205", "list": [1, 2]}']])->assertOk();
        $this->assertSame(['sip' => '205', 'list' => [1, 2]], $post->fresh()->options);
        $this->patchJson($url, ['values' => ['options' => '']])->assertOk();
        $this->assertNull($post->fresh()->options);
    }
}
