<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Kabinet\Form\Form;
use Kabinet\Form\RelationshipSelect;
use Kabinet\Form\TextInput;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

/** Posts by their author, a user: a model no resource shows and no policy scopes. */
final class AuthoredPostResource extends Resource
{
    public const MODEL = Post::class;

    public const NAME = 'authored_posts';

    public const LABEL = 'Authored posts';

    public function form(): Form
    {
        return Form::make([
            TextInput::make('title')->required()->unique(where: ['status']),
            TextInput::make('status')->required(),
            RelationshipSelect::make('user_id')->relationship('user', 'name')
                ->scope(fn (User $user, Builder $query) => $query->where('allowed', true)),
        ])->rule(fn (array $values) => $values['status'] === 'published' && $values['title'] === 'Draft'
            ? ['title' => 'A published post needs a real :attribute.'] : []);
    }

    public function table(): Table
    {
        return Table::make()
            ->columns([TextColumn::make('title'), TextColumn::make('user.name')->label('Author')->sortable()->searchable(),
                TextColumn::make('parent.title')->label('Follows')->sortable()])
            ->defaultSort('user.name');
    }
}
