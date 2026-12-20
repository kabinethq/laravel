<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Kabinet\Kabinet;
use Kabinet\Laravel\Run;
use Kabinet\Laravel\Tests\Fixtures\Post;
use Kabinet\Laravel\Tests\Fixtures\SlideResource;

/** `Form::forRecord`: a saved record's own fields, here images kept inside a JSON column under a key with a `/`; and `ImageColumn`. */
final class RecordFieldsTest extends TestCase
{
    private const URL = '/kabinet/resources/slides';

    private const PNG = "\x89PNG\r\n\x1A\n";

    private const IMAGE = 'options->images->47->image/png';

    private Post $slide;

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);
        $app->extend(Kabinet::class, fn (Kabinet $kabinet) => $kabinet->resource(SlideResource::class));
    }

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Run::DISK);
        $ann = $this->signIn();
        $this->slide = Post::create(['title' => 'Slide', 'status' => 'draft', 'user_id' => $ann->id, 'options' => ['sizes' => ['47', '48'], 'kept' => 1]]);
    }

    public function test_a_record_has_its_own_form_and_a_new_one_the_resources(): void
    {
        $keys = fn (array $form) => array_column($form, 'key');

        $this->assertSame(['title', 'status'], $keys($this->getJson(self::URL.'/schema')->assertOk()->json('form')));
        $record = $this->getJson(self::URL."/records/{$this->slide->id}")->assertOk()->json();
        $this->assertSame(['title', 'status', self::IMAGE, 'options->images->48->image/png'], $keys($record['form']));
        $this->assertNull($record['values'][self::IMAGE]);
    }

    public function test_a_resource_without_record_fields_sends_no_form(): void
    {
        $this->getJson("/kabinet/resources/posts/records/{$this->slide->id}")->assertOk()->assertJsonMissingPath('form');
    }

    public function test_a_record_field_takes_the_place_of_the_one_with_its_key(): void
    {
        $this->slide->update(['title' => 'Number', 'status' => '5', 'options' => null]);
        $url = self::URL."/records/{$this->slide->id}";

        $this->assertSame(['TextInput', 'NumberInput'], array_column($this->getJson($url)->json('form'), 'component'));
        $this->patchJson($url, ['values' => ['status' => 'five']])->assertUnprocessable()->assertJsonValidationErrors(['status']);
        $this->patchJson($url, ['values' => ['status' => 7]])->assertOk();
        $this->assertSame('7', (string) $this->slide->fresh()->status);
    }

    public function test_an_image_inside_json_is_uploaded_replaced_and_removed_with_its_file(): void
    {
        $first = $this->store($this->upload());
        $this->assertSame(['sizes' => ['47', '48'], 'kept' => 1], array_diff_key($this->slide->fresh()->options, ['images' => 0]));
        $this->get(self::URL."/records/{$this->slide->id}/files/".rawurlencode(self::IMAGE))->assertOk()->assertHeader('Content-Type', 'image/png');

        $second = $this->store($this->upload());
        Storage::disk(Run::DISK)->assertMissing($first);
        Storage::disk(Run::DISK)->assertExists($second);

        $this->save(null)->assertOk()->assertJsonPath('values', fn (array $values) => $values[self::IMAGE] === null);
        Storage::disk(Run::DISK)->assertMissing($second);

        $third = $this->store($this->upload());
        $this->slide->fresh()->delete();
        Storage::disk(Run::DISK)->assertMissing($third);
    }

    public function test_only_the_records_own_fields_take_an_upload(): void
    {
        $file = ['file' => UploadedFile::fake()->createWithContent('a.png', self::PNG)];

        $this->post('/kabinet/uploads', ['resource' => 'slides', 'record' => $this->slide->id, 'field' => 'options->images->99->image/png', ...$file])->assertNotFound();
        $this->post('/kabinet/uploads', ['resource' => 'slides', 'field' => self::IMAGE, ...$file])->assertNotFound();
        // A key that is no field of the record isn't written.
        $this->patchJson(self::URL."/records/{$this->slide->id}", ['values' => ['title' => 'New', 'options->images->99->image/png' => 'x']])->assertOk();
        $this->assertArrayNotHasKey('images', $this->slide->fresh()->options);
    }

    public function test_an_image_column_shows_the_files_name_and_serves_it(): void
    {
        $this->getJson(self::URL.'/records')->assertOk()->assertJsonPath('data.0.values.cover', null);
        $cover = self::URL."/records/{$this->slide->id}/files/cover";
        $this->get($cover)->assertNotFound();

        $this->store($this->upload());
        $this->getJson(self::URL.'/records')->assertOk()->assertJsonPath('data.0.values.cover', 'a.png');
        $this->get($cover)->assertOk()->assertHeader('Content-Type', 'image/png')->assertStreamedContent(self::PNG);
    }

    private function upload(): string
    {
        return $this->post('/kabinet/uploads', ['resource' => 'slides', 'record' => $this->slide->id, 'field' => self::IMAGE, 'file' => UploadedFile::fake()->createWithContent('a.png', self::PNG)])
            ->assertCreated()->json('upload');
    }

    /** Saves `upload` and returns the path stored. */
    private function store(string $upload): string
    {
        $this->save(['upload' => $upload])->assertOk();
        $path = $this->slide->fresh()->options['images']['47']['image/png'];
        Storage::disk(Run::DISK)->assertExists($path);

        return $path;
    }

    private function save(?array $value): TestResponse
    {
        return $this->patchJson(self::URL."/records/{$this->slide->id}", ['values' => [self::IMAGE => $value]]);
    }
}
