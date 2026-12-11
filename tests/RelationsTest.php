<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Laravel\Ports\EloquentRelations;
use Kabinet\Laravel\Tests\Fixtures\Note;
use Kabinet\Laravel\Tests\Fixtures\Post;

/** A morph-many relation in a relation manager: no other backend has one, so the shared suite can't cover it. */
final class RelationsTest extends TestCase
{
    public function test_a_morph_many_relation_is_has_many_without_a_foreign_key(): void
    {
        $this->assertSame(['model' => Note::class, 'links' => false, 'foreign_key' => null, 'keys' => ['noteable_type', 'noteable_id']], (new EloquentRelations)->many(Post::class, 'notes'));
    }

    public function test_only_relations_the_model_declares_count(): void
    {
        $relations = new EloquentRelations;

        $this->assertNull($relations->many(Post::class, 'save'), "Eloquent's own method");
        $this->assertNull($relations->many(Post::class, 'nope'));
    }

    public function test_a_morph_many_list_and_create_keep_to_the_parent(): void
    {
        $relations = new EloquentRelations;
        $post = Post::create(['title' => 'Alpha', 'status' => 'draft', 'user_id' => 1]);
        $other = Post::create(['title' => 'Beta', 'status' => 'draft', 'user_id' => 1]);
        $post->notes()->create(['body' => 'mine']);
        $other->notes()->create(['body' => 'theirs']);

        $this->assertSame(['mine'], $relations->within(Note::query(), $post, 'notes')->pluck('body')->all());
        // The type and the key: a note with only the key could be another model's.
        $this->assertEquals(['noteable_type' => Post::class, 'noteable_id' => $post->id], $relations->joining($post, 'notes'));
    }
}
