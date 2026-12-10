<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Kabinet\Form\Form;
use Kabinet\Form\TextInput;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

/** A post with its summary note's body on its form: a field of a morph-one related record. */
final class SummarizedPostResource extends Resource
{
    public const MODEL = Post::class;

    public const NAME = 'summarized_posts';

    public function form(): Form
    {
        return Form::make([TextInput::make('title'), TextInput::make('status'), TextInput::make('summary.body')->label('Summary')->required(),
            TextInput::make('heading')->value(fn (Post $post) => strtoupper($post->title))]);
    }

    public function presets(): array
    {
        return ['user_id' => fn (User $user) => $user->id];
    }

    public function table(): Table
    {
        return Table::make()->columns([TextColumn::make('title')]);
    }
}
