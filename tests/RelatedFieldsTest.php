<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Kabinet;
use Kabinet\Laravel\Tests\Fixtures\Note;
use Kabinet\Laravel\Tests\Fixtures\Post;
use Kabinet\Laravel\Tests\Fixtures\SummarizedPostResource;

/** A form's `relation.column` field: a column of the record's has-one or morph-one related record. */
final class RelatedFieldsTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet->resource(SummarizedPostResource::class));
    }

    public function test_a_form_reads_and_writes_a_field_of_the_record_s_one_related_record(): void
    {
        $this->signIn();

        $id = $this->postJson('/kabinet/resources/summarized_posts/records', ['values' => ['title' => 'Alpha', 'status' => 'draft', 'summary.body' => 'First']])
            ->assertCreated()->json('id');
        $note = Note::sole();
        $this->assertSame(['First', $id, (new Post)->getMorphClass()], [$note->body, (string) $note->noteable_id, $note->noteable_type]);
        $this->assertSame('First', $this->getJson("/kabinet/resources/summarized_posts/records/$id")->json('values')['summary.body']);

        $this->patchJson("/kabinet/resources/summarized_posts/records/$id", ['values' => ['summary.body' => 'Second']])->assertOk();
        $this->assertSame(['Second'], Note::pluck('body')->all(), 'the same note, changed');
        $this->assertSame('ALPHA', $this->getJson("/kabinet/resources/summarized_posts/records/$id")->json('values')['heading'], 'read by `Field::value`');

        // Its rules are the form's: required, though the column is the related model's.
        $this->patchJson("/kabinet/resources/summarized_posts/records/$id", ['values' => ['summary.body' => '']])->assertUnprocessable()->assertJsonValidationErrors('summary.body');
    }

    public function test_a_record_without_its_related_record_reads_empty_and_gets_one_on_save(): void
    {
        $post = Post::create(['title' => 'Beta', 'status' => 'draft', 'user_id' => $this->signIn()->id]);

        $this->assertNull($this->getJson("/kabinet/resources/summarized_posts/records/{$post->id}")->json('values')['summary.body']);
        $this->patchJson("/kabinet/resources/summarized_posts/records/{$post->id}", ['values' => ['summary.body' => 'Made']])->assertOk();
        $this->assertSame('Made', $post->fresh()->summary->body);
    }
}
