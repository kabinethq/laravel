<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Kabinet\Form\Form;
use Kabinet\Form\NumberInput;
use Kabinet\Form\TextInput;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

/** Posts with a value inside their JSON column `options`: `options->sip`. */
final class PostOptionsResource extends Resource
{
    public const MODEL = Post::class;

    public const NAME = 'post_options';

    public const LABEL = 'Post options';

    public function form(): Form
    {
        return Form::make([
            TextInput::make('title')->required(),
            TextInput::make('options->sip')->required()->minLength(3),
            NumberInput::make('options->priority'),
        ]);
    }

    public function table(): Table
    {
        return Table::make()->columns([TextColumn::make('title'), TextColumn::make('options->sip')->sortable()->searchable()]);
    }
}
