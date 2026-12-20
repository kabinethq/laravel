<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Support\Facades\Gate;
use Kabinet\Form\FileUpload;
use Kabinet\Form\Form;
use Kabinet\Form\TextInput;
use Kabinet\Kabinet;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Laravel\Ports\EloquentRelations;
use Kabinet\Laravel\Tests\Fixtures\DefaultedPost;
use Kabinet\Laravel\Tests\Fixtures\DefaultedPostResource;
use Kabinet\Laravel\Tests\Fixtures\Note;
use Kabinet\Laravel\Tests\Fixtures\Post;
use Kabinet\Laravel\Tests\Fixtures\PostPolicy;

/** A morph-many relation in a relation manager: no other backend has one, so the shared suite can't cover it. */
final class RelationsTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet->resource(DefaultedPostResource::class));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Gate::policy(DefaultedPost::class, PostPolicy::class);
    }

    public function test_a_morph_many_relation_is_has_many_without_a_foreign_key(): void
    {
        $this->assertSame(['model' => Note::class, 'links' => false, 'foreign_key' => null, 'keys' => ['noteable_type', 'noteable_id']], (new EloquentRelations)->many(Post::class, 'notes'));
    }

    public function test_detach_unlinks_by_the_relations_related_key(): void
    {
        $parent = new class extends \Illuminate\Database\Eloquent\Model
        {
            protected $table = 'posts';

            protected $guarded = [];

            public $timestamps = false;

            /** Linked by the related post's author, not its id. */
            public function byAuthor(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
            {
                return $this->belongsToMany(Post::class, 'post_links', 'post_id', 'related_id', 'id', 'user_id');
            }
        };
        $parent = $parent->newQuery()->create(['title' => 'Alpha', 'status' => 'draft', 'user_id' => 1]);
        $linked = Post::create(['title' => 'Beta', 'status' => 'draft', 'user_id' => 7]);
        $relations = new EloquentRelations;
        $relations->attach($parent, 'byAuthor', [$linked]);

        $relations->detach($parent, 'byAuthor', [$linked]);

        $this->assertSame(0, $parent->byAuthor()->count());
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

    public function test_a_create_through_a_parent_keeps_its_values_over_the_models_defaults(): void
    {
        $ann = $this->signIn();
        $parent = Post::create(['title' => 'Parent', 'status' => 'draft', 'user_id' => $ann->id]);

        $this->assertSame(['parent_id' => $parent->id], (new EloquentRelations)->joining($parent, 'followUps'));

        $resource = $this->app->make(Kabinet::class)->get('defaulted_posts', $ann);
        $record = $resource->create($ann, ['title' => 'Child', 'status' => 'published', 'options->a' => '1'], $parent, 'followUps')->fresh();

        $this->assertSame([$parent->id, 'published', ['a' => '1']], [$record->parent_id, $record->status, $record->options]);
    }

    public function test_a_form_rule_sees_whose_new_record_it_is(): void
    {
        $ann = $this->signIn();
        $post = Post::create(['title' => 'Alpha', 'status' => 'draft', 'user_id' => $ann->id]);
        $resource = new class extends Resource
        {
            public const MODEL = Note::class;

            public const NAME = 'notes';

            public function form(): Form
            {
                return Form::make([TextInput::make('body')])->rule(
                    static fn (array $values) => ($values['noteable_type'] ?? null) === null ? ['body' => 'A note of its own.'] : []);
            }

            public function table(): Table
            {
                return Table::make();
            }
        };

        $note = $resource->create($ann, ['body' => 'Hi'], $post, 'notes');

        $this->assertEquals([Post::class, $post->id], [$note->noteable_type, $note->noteable_id]);
    }

    public function test_a_file_in_a_to_one_related_record_is_read_from_it(): void
    {
        $post = Post::create(['title' => 'Alpha', 'status' => 'draft', 'user_id' => 1]);
        $post->summary()->create(['body' => 'covers/a.txt']);
        $field = FileUpload::make('summary.body')->accept(['.txt']);

        $this->assertSame('covers/a.txt', $field->pathOf($post->fresh()));
        $this->assertNull($field->pathOf(Post::create(['title' => 'Beta', 'status' => 'draft', 'user_id' => 1])), 'no related record yet');
        // The related record may outlive the post: its file stays with it.
        $this->assertSame([], Form::make([$field])->files($post->fresh()));
    }
}
