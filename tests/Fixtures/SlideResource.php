<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Kabinet\Form\Form;
use Kabinet\Form\ImageUpload;
use Kabinet\Form\NumberInput;
use Kabinet\Form\TextInput;
use Kabinet\Resource;
use Kabinet\Table\ImageColumn;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

/** Posts whose form depends on the record: an image per size its `options` name, and a status that is a number for some. */
final class SlideResource extends Resource
{
    public const MODEL = Post::class;

    public const NAME = 'slides';

    public function form(): Form
    {
        return Form::make([TextInput::make('title')->required(), TextInput::make('status')])
            ->forRecord(fn (Post $post) => [
                ...array_map(
                    fn (string $size) => ImageUpload::make("options->images->{$size}->image/png")->accept(['.png']),
                    $post->options['sizes'] ?? [],
                ),
                ...($post->title === 'Number' ? [NumberInput::make('status')] : []),
            ]);
    }

    public function table(): Table
    {
        return Table::make()->columns([
            TextColumn::make('title'),
            ImageColumn::make('cover')->computed(fn (Post $post) => $post->options['images']['47']['image/png'] ?? null),
        ]);
    }
}
