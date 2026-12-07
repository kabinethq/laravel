<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Kabinet\Form\Form;
use Kabinet\Form\TextInput;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

final class NoteResource extends Resource
{
    public const MODEL = Note::class;

    public const NAME = 'notes';

    public const LABEL = 'Notes';

    public function form(): Form
    {
        return Form::make([TextInput::make('body')->label('Body')]);
    }

    public function table(): Table
    {
        return Table::make()->columns([TextColumn::make('body')->label('Body')]);
    }
}
