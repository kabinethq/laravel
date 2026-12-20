<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Illuminate\Database\Eloquent\Builder;
use Kabinet\Form\Form;
use Kabinet\Form\TextInput;
use Kabinet\Resource;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;
use Kabinet\Table\TextFilter;

/** Posts searched and filtered by the app's own queries, the author eager loaded by the table's. */
final class SearchedPostResource extends Resource
{
    public const MODEL = Post::class;

    public const NAME = 'searched_posts';

    /** @var array<string, mixed>|null the filter values the table's query got last */
    public static ?array $filters = null;

    public function form(): Form
    {
        return Form::make([TextInput::make('title')]);
    }

    public function table(): Table
    {
        return Table::make()
            ->columns([TextColumn::make('title'), TextColumn::make('author')->computed(fn (Post $post) => $post->user->name)])
            ->filters([
                TextFilter::make('status'),
                TextFilter::make('author')->display(fn (string $name) => "by {$name}")->query(fn (Builder $posts, string $name) => $posts->whereHas('user', fn (Builder $users) => $users->where('name', $name))),
            ])
            ->search(fn (Builder $posts, string $term) => $posts->where('title', $term)->orWhere('status', $term))
            ->query(function (Builder $posts, array $filters) {
                self::$filters = $filters;
                $posts->with('user');
            });
    }
}
