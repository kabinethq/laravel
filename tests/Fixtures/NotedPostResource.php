<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Kabinet\Block;
use Kabinet\Form\Form;
use Kabinet\Form\Repeater;
use Kabinet\Form\TextInput;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

/** Posts whose view page lists their notes, whose edit page picks the notes' columns, and whose form has an inline repeater. */
final class NotedPostResource extends Resource
{
    public const MODEL = Post::class;

    public const NAME = 'noted_posts';

    public function form(): Form
    {
        return Form::make([
            TextInput::make('title'),
            Repeater::make('meta')->inline()->fields([TextInput::make('key'), TextInput::make('value')]),
        ]);
    }

    public function table(): Table
    {
        return Table::make()->columns([TextColumn::make('title')]);
    }

    public function pages(): array
    {
        return [
            ...parent::pages(),
            'view' => [Block::relation('notes', KeyedNoteResource::NAME)],
            'edit' => [Block::form(self::NAME), Block::relation('notes', KeyedNoteResource::NAME, columns: ['noteable_id', 'body'])],
        ];
    }
}
