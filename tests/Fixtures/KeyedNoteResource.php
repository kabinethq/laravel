<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Kabinet\Form\Form;
use Kabinet\Form\TextInput;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

/** Notes whose table shows whose note it is: a relation manager on that record leaves those columns out. */
final class KeyedNoteResource extends Resource
{
    public const MODEL = Note::class;

    public const NAME = 'keyed_notes';

    public const LABEL = 'Notes';

    public function form(): Form
    {
        return Form::make([TextInput::make('body')->label('Body')]);
    }

    public function table(): Table
    {
        return Table::make()->columns([
            TextColumn::make('body')->label('Body'),
            TextColumn::make('noteable_type')->label('Owner'),
            TextColumn::make('noteable_id')->label('Owner ID'),
        ]);
    }
}
