<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Kabinet\Action;
use Kabinet\Form\Form;
use Kabinet\Form\TextInput;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

/** Posts nobody edits here, out of the menu; an action still publishes one. */
final class ReadonlyPostResource extends Resource
{
    public const MODEL = Post::class;

    public const NAME = 'readonly_posts';

    public const LABEL = 'Read-only posts';

    public const READONLY = true;

    public const MENU = false;

    public function form(): Form
    {
        return Form::make([TextInput::make('title')]);
    }

    public function table(): Table
    {
        return Table::make()->columns([TextColumn::make('title')]);
    }

    public function actions(): array
    {
        return [Action::record('publish', fn (User $user, Post $post) => $post->update(['status' => 'published']))];
    }
}
