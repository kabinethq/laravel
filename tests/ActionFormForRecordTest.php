<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Kabinet;
use Kabinet\Laravel\Tests\Fixtures\LinkedPostResource;
use Kabinet\Laravel\Tests\Fixtures\Post;

/** A record action whose fields depend on the record (`Action::forRecord`): the client reads them per record. */
final class ActionFormForRecordTest extends TestCase
{
    private const RECORDS = '/kabinet/resources/linked_posts/records';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet->resource(LinkedPostResource::class)->validate());
    }

    public function test_the_form_is_the_records_own_and_a_run_checks_against_it(): void
    {
        $ann = $this->signIn();
        $post = Post::create(['title' => 'Plan', 'status' => 'draft', 'user_id' => $ann->id]);

        $action = collect($this->getJson('/kabinet/resources/linked_posts/schema')->assertOk()->json('actions'))->firstWhere('name', 'retitle');
        $this->assertTrue($action['for_record']);
        $this->assertArrayNotHasKey('form', $action);

        $form = $this->getJson(self::RECORDS."/{$post->id}/actions/retitle")->assertOk()->json('form');
        $this->assertSame(['draft one', 'draft two'], array_column($form[0]['props']['options'], 'value'));

        $this->postJson(self::RECORDS."/{$post->id}/actions/retitle", ['values' => ['title' => 'published one']])->assertUnprocessable();
        $this->postJson(self::RECORDS."/{$post->id}/actions/retitle", ['values' => ['title' => 'draft two']])->assertOk();
        $this->assertSame('draft two', $post->fresh()->title);
    }

    public function test_a_record_words_the_action_by_itself(): void
    {
        $ann = $this->signIn();
        $post = Post::create(['title' => 'Plan', 'status' => 'draft', 'user_id' => $ann->id]);

        $this->getJson(self::RECORDS."/{$post->id}")->assertOk()->assertJsonPath('can.labels', ['retitle' => 'Retitle draft']);
        $action = collect($this->getJson('/kabinet/resources/linked_posts/schema')->json('actions'))->firstWhere('name', 'retitle');
        $this->assertSame('Retitle', $action['label']);
    }

    public function test_a_missing_record_or_action_is_not_found(): void
    {
        $this->signIn();

        $this->getJson(self::RECORDS.'/999/actions/retitle')->assertNotFound();
        $this->getJson(self::RECORDS.'/999/actions/nope')->assertNotFound();
    }
}
