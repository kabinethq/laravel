<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Kabinet\Form\Form;
use Kabinet\Form\TextInput;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

/** Posts newest first, their key shown as a column of their own. */
final class LatestPostResource extends Resource
{
    public const MODEL = Post::class;

    public const NAME = 'latest_posts';

    public const LABEL = 'Latest posts';

    public function form(): Form
    {
        return Form::make([TextInput::make('title')]);
    }

    public function table(): Table
    {
        return Table::make()
            ->columns([TextColumn::make('id')->label('ID')->sortable(), TextColumn::make('title')->sortable()])
            ->defaultSort('id', 'desc');
    }
}
