<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Kabinet\Form\Form;
use Kabinet\Form\TextInput;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

final class DefaultedPostResource extends Resource
{
    public const MODEL = DefaultedPost::class;

    public const NAME = 'defaulted_posts';

    public function form(): Form
    {
        return Form::make([TextInput::make('title'), TextInput::make('status'), TextInput::make('options->a')]);
    }

    public function table(): Table
    {
        return Table::make()->columns([TextColumn::make('title')]);
    }

    public function presets(): array
    {
        return ['user_id' => fn (User $user) => $user->id];
    }
}
