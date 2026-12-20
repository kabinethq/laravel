<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Kabinet\Action;
use Kabinet\Block;
use Kabinet\Form\Form;
use Kabinet\Form\NumberInput;
use Kabinet\Form\Select;
use Kabinet\Form\TextInput;
use Kabinet\Form\Toggle;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

/** Posts whose edit page lists their related posts, each link with values of its own (`pivot`). */
final class LinkedPostResource extends Resource
{
    public const MODEL = Post::class;

    public const NAME = 'linked_posts';

    public const LABEL = 'Linked posts';

    public function form(): Form
    {
        return Form::make([TextInput::make('title')]);
    }

    public function table(): Table
    {
        return Table::make()->columns([TextColumn::make('title')]);
    }

    /** `retitle` offers titles of the post's own status only (`forRecord`). */
    public function actions(): array
    {
        return [Action::record('retitle', fn (User $user, Post $post, array $values) => $post->update(['title' => $values['title']]))
            ->label(fn (Post $post) => "Retitle {$post->status}")
            ->forRecord(fn (Post $post) => [Select::make('title')->options(fn () => ["{$post->status} one" => 'One', "{$post->status} two" => 'Two'])->required()])];
    }

    public function pages(): array
    {
        return [...parent::pages(), 'edit' => [Block::form(self::NAME), Block::relation('related', PostResource::NAME, pivot: [
            Toggle::make('pinned'),
            NumberInput::make('quantity')->min(1)->max(255)->required(),
        ])]];
    }
}
