<?php

namespace Kabinet\Laravel\Tests;

use Kabinet\Block;
use Kabinet\Kabinet;
use Kabinet\Laravel\Tests\Fixtures\KeyedNoteResource;
use Kabinet\Laravel\Tests\Fixtures\NotedPostResource;
use LogicException;

/** A relation manager leaves out the columns that only name its owner, or shows the columns it names; a repeater on one line. */
final class RelationColumnsTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet->resource(KeyedNoteResource::class)->resource(NotedPostResource::class)->validate());
    }

    public function test_a_relation_leaves_out_its_keys_unless_it_names_its_columns(): void
    {
        $this->signIn();
        $schema = $this->getJson('/kabinet/resources/noted_posts/schema')->assertOk();

        $this->assertSame(['body'], $schema->json('pages.view.0.columns'));
        $this->assertSame(['noteable_id', 'body'], $schema->json('pages.edit.1.columns'));
        $this->assertTrue($schema->json('form.1.props.inline'));
    }

    public function test_a_column_the_table_lacks_is_refused(): void
    {
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('no column `nope`');

        $kabinet = app(Kabinet::class);
        (fn () => $this->validateLeaf(Block::table(KeyedNoteResource::NAME, columns: ['nope']), 'test', [], []))->call($kabinet);
    }
}
