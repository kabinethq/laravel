<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Kabinet;
use Kabinet\Laravel\Tests\Fixtures\AuthoredPostResource;
use Kabinet\Laravel\Tests\Fixtures\Post;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;
use LogicException;

/** A post's author is a user, which no resource shows and no policy scopes: seen through the post. */
final class RelatedModelTest extends TestCase
{
    private const RECORDS = '/kabinet/resources/authored_posts/records';

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet->resource(AuthoredPostResource::class));
    }

    public function test_a_relationship_to_a_model_without_a_resource_lists_its_options_through_the_app_s_scope(): void
    {
        $ann = $this->signIn();
        $this->user('bob@example.test');
        $eve = $this->user('eve@example.test', allowed: false);

        $options = $this->getJson('/kabinet/resources/authored_posts/fields/user_id/options')->assertOk()->json('data.*.label');
        $this->assertSame(['ann', 'bob'], $options);
        $this->postJson(self::RECORDS, ['values' => ['title' => 'X', 'status' => 'draft', 'user_id' => (string) $eve->id]])
            ->assertUnprocessable()->assertJsonValidationErrors(['user_id']);
        $this->postJson(self::RECORDS, ['values' => ['title' => 'X', 'status' => 'draft', 'user_id' => (string) $ann->id]])->assertCreated();
    }

    public function test_a_list_sorts_and_searches_by_a_related_column(): void
    {
        $ann = $this->signIn();
        $bob = $this->user('bob@example.test');
        Post::create(['title' => 'By Bob', 'status' => 'published', 'user_id' => $bob->id]);
        Post::create(['title' => 'By Ann', 'status' => 'draft', 'user_id' => $ann->id]);

        $values = fn (string $query) => $this->getJson(self::RECORDS.$query)->assertOk()->json('data.*.values');
        $this->assertSame(['ann', 'bob'], array_column($values(''), 'user.name'), 'the default sort');
        $this->assertSame(['By Bob', 'By Ann'], array_column($values('?sort=-user.name'), 'title'));
        $this->assertSame(['By Bob'], array_column($values('?search=bo'), 'title'));
    }

    public function test_a_related_record_the_user_may_not_see_sorts_as_null_as_its_cell_shows(): void
    {
        $ann = $this->signIn();
        $bob = $this->user('bob@example.test');
        $public = Post::create(['title' => 'Public', 'status' => 'published', 'user_id' => $bob->id]);
        $hidden = Post::create(['title' => 'Zed', 'status' => 'draft', 'user_id' => $bob->id]);
        Post::create(['title' => 'After hidden', 'status' => 'draft', 'user_id' => $ann->id, 'parent_id' => $hidden->id]);
        Post::create(['title' => 'After public', 'status' => 'draft', 'user_id' => $ann->id, 'parent_id' => $public->id]);

        $rows = $this->getJson(self::RECORDS.'?sort=parent.title')->assertOk()->json('data.*.values');

        // Unscoped, `Zed` would sort after `Public`; scoped, it is null and sorts with the post that follows nothing.
        $this->assertSame(['Public', 'After hidden', 'After public'], array_column($rows, 'title'));
        $this->assertSame([null, null, 'Public'], array_column($rows, 'parent.title'));
    }

    public function test_sorting_by_a_to_many_relation_fails_the_boot(): void
    {
        $resource = new class extends Resource
        {
            public const MODEL = Post::class;

            public const NAME = 'noted_posts';

            public function table(): Table
            {
                return Table::make()->columns([TextColumn::make('notes.body')->sortable()]);
            }
        };

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Resource `noted_posts` column `notes.body`: `notes` is a to-many relation');
        (new Kabinet)->resource($resource::class)->validate();
    }

    public function test_unique_within_other_fields_and_a_form_rule_answer_422(): void
    {
        $ann = $this->signIn();
        $create = fn (array $values) => $this->postJson(self::RECORDS, ['values' => [...$values, 'user_id' => (string) $ann->id]]);

        $create(['title' => 'Same', 'status' => 'draft'])->assertCreated();
        $create(['title' => 'Same', 'status' => 'published'])->assertCreated();
        $create(['title' => 'Same', 'status' => 'draft'])->assertUnprocessable()->assertJsonPath('errors.title', ['The Title has already been taken.']);
        $create(['title' => 'Draft', 'status' => 'published'])->assertUnprocessable()->assertJsonPath('errors.title', ['A published post needs a real Title.']);
        // An update checks the record as it will be: its title among the posts of its new status.
        $id = Post::where('status', 'published')->value('id');
        $this->patchJson(self::RECORDS."/{$id}", ['values' => ['status' => 'draft']])->assertUnprocessable()->assertJsonValidationErrors(['title']);
    }
}
