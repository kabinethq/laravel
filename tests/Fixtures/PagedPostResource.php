<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Kabinet\Block;
use Kabinet\Infolist\Infolist;
use Kabinet\Infolist\TextEntry;
use Kabinet\RecordPage;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

/** A post with a record page of its own (that alone lists its related posts), and its title as a link in the table and on the view page. */
final class PagedPostResource extends Resource
{
    public const MODEL = Post::class;

    public const NAME = 'paged_posts';

    public function table(): Table
    {
        return Table::make()->columns([
            TextColumn::make('title')->url(fn (Post $post) => "https://example.test/{$post->id}"),
            TextColumn::make('status')->url(fn (Post $post) => $post->status === 'draft' ? null : "/posts/{$post->id}", newTab: false),
        ]);
    }

    public function infolist(): Infolist
    {
        return Infolist::make([TextEntry::make('title')->url(fn (Post $post) => "mailto:{$post->title}@example.test")]);
    }

    public function recordPages(): array
    {
        return [RecordPage::make('stats', 'Stats', [Block::infolist(self::NAME), Block::relation('related', PostResource::NAME)])
            ->authorize(fn (User $user, Post $post) => $post->status !== 'secret')];
    }
}
