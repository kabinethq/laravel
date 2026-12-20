<?php

namespace Kabinet\Laravel\Tests\Fixtures;

use Kabinet\Action;
use Illuminate\Support\Facades\Storage;
use Kabinet\Form\FileInput;
use Kabinet\Form\FileUpload;
use Kabinet\Form\Form;
use Kabinet\Form\RichEditor;
use Kabinet\Form\TextInput;
use Kabinet\Laravel\Run;
use Kabinet\Resource;
use Kabinet\Table\SelectFilter;
use Kabinet\Table\Table;
use Kabinet\Table\TextColumn;

final class PostResource extends Resource
{
    public const MODEL = Post::class;

    public const NAME = 'posts';

    public const LABEL = 'Posts';

    /** The attachment's disk for a test to choose; null: the panel's. */
    public static ?string $attachmentDisk = null;

    /** The attachment's directory for a test to choose; null: where uploads wait. */
    public static ?string $attachmentDirectory = null;

    /** Whether the attachment is kept under a generated name, for a test to choose. */
    public static bool $attachmentHashed = false;

    /** Whether the column keeps the attachment's URL (`storeUrl`), for a test to choose. */
    public static bool $attachmentUrl = false;

    /** Whether the attachment's files stay on the disk (`keepFiles`), for a test to choose. */
    public static bool $attachmentKept = false;

    /** Whether the attachment also takes a picked file (`fromMedia`), for a test to choose. */
    public static bool $attachmentFromMedia = false;

    /** A rich editor that takes pictures (`RichEditor::attachments`), on the `pictures` disk. */
    public static bool $pictures = false;

    public function form(): Form
    {
        return Form::make([
            TextInput::make('title')->label('Title')->required()->maxLength(100),
            TextInput::make('status')->label('Status')->required(),
            self::attachment(),
            ...self::$pictures ? [RichEditor::make('excerpt')->label('Excerpt')->attachments('pictures', 'articles', maxSize: 1024)] : [],
        ]);
    }

    public function table(): Table
    {
        return Table::make()
            ->columns([
                TextColumn::make('title')->label('Title')->sortable()->searchable(),
                TextColumn::make('status')->label('Status'),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(['draft' => 'Draft', 'published' => 'Published']),
            ]);
    }

    public function actions(): array
    {
        return [
            Action::bulk('publish', fn (User $user, Post $post) => $post->update(['status' => 'published'])),
            Action::bulk('archive', fn (User $user, Post $post) => $post->update(['status' => 'archived']))->queued(),
            Action::bulk('review', fn (User $user, array $posts) => Post::whereKey(array_map(fn (Post $post) => $post->id, $posts))->update(['status' => 'reviewed']))->together(),
            // The title from a text file: the handler reads the upload by its path on the panel's disk.
            Action::record('retitle', fn (User $user, Post $post, array $values) => $post->update(['title' => Storage::disk(Run::DISK)->get($values['memo'])]))
                ->field(FileInput::make('memo')->accept(['.txt'])->required()),
        ];
    }

    public function presets(): array
    {
        return ['user_id' => fn (User $user) => $user->id];
    }

    private static function attachment(): FileUpload
    {
        $field = FileUpload::make('attachment')->label('Attachment')->accept(['.txt'])->disk(fn (Post $post) => self::$attachmentDisk)->directory(self::$attachmentDirectory);

        $field = self::$attachmentUrl ? $field->storeUrl() : $field;
        $field = self::$attachmentKept ? $field->keepFiles() : $field;
        $field = self::$attachmentFromMedia ? $field->fromMedia() : $field;

        return self::$attachmentHashed ? $field->hashedName() : $field;
    }
}
