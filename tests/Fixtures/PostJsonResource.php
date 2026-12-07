<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Kabinet\Form\CodeEditor;
use Kabinet\Form\Form;
use Kabinet\Form\TextInput;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

/** Posts whose JSON column `options` is edited as JSON text. */
final class PostJsonResource extends Resource
{
    public const MODEL = Post::class;

    public const NAME = 'post_json';

    public function form(): Form
    {
        return Form::make([TextInput::make('title'), CodeEditor::make('options')->json()]);
    }

    public function table(): Table
    {
        return Table::make()->columns([TextColumn::make('title')]);
    }
}
