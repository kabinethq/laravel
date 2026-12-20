<?php

namespace Kabinet\Laravel\Tests;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Kabinet\Laravel\Run;
use Kabinet\Laravel\Tests\Fixtures\Post;
use Kabinet\Laravel\Tests\Fixtures\PostResource;
use Kabinet\Laravel\Tests\Fixtures\User;

/** `DiskFiles`: an upload waits in `kabinet_uploads`, bound to one user and intent (the field of a record, or of a new one), until a save takes it. */
final class FilesTest extends TestCase
{
    private const INVALID = ['message' => 'The upload is not valid.', 'errors' => ['attachment' => ['The upload is not valid.']]];

    private User $ann;

    private Post $alpha;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Run::DISK);
        PostResource::$attachmentDisk = null;
        PostResource::$attachmentDirectory = null;
        PostResource::$attachmentHashed = false;
        PostResource::$attachmentUrl = false;
        PostResource::$attachmentKept = false;
        PostResource::$attachmentFromMedia = false;
        PostResource::$pictures = false;
        $this->ann = $this->signIn();
        $this->alpha = Post::create(['title' => 'Alpha', 'status' => 'draft', 'user_id' => $this->ann->id]);
    }

    public function test_an_upload_is_bound_to_its_user_and_intent(): void
    {
        $upload = $this->upload($this->alpha)->assertCreated()->assertJsonPath('name', 'notes.txt')->json('upload');

        $row = DB::table('kabinet_uploads')->where('id', $upload)->first();
        $this->assertSame((string) $this->ann->id, $row->user_id);
        $this->assertSame(40, strlen($row->intent));
        Storage::disk(Run::DISK)->assertExists($row->path);

        // Another record of the same model doesn't take it.
        $gamma = Post::create(['title' => 'Gamma', 'status' => 'draft', 'user_id' => $this->ann->id]);
        $this->save($gamma, $upload)->assertUnprocessable()->assertExactJson(self::INVALID);
    }

    public function test_another_users_upload_is_not_valid(): void
    {
        $this->signIn($this->user('bob@example.test'));
        $bobs = $this->post('/kabinet/uploads', ['resource' => 'posts', 'field' => 'attachment', 'file' => UploadedFile::fake()->createWithContent('b.txt', 'b')])->assertCreated()->json('upload');

        $this->signIn($this->ann);
        $this->postJson('/kabinet/resources/posts/records', ['values' => ['title' => 'New', 'status' => 'draft', 'attachment' => ['upload' => $bobs]]])
            ->assertUnprocessable()->assertExactJson(self::INVALID);
    }

    public function test_an_upload_is_taken_once(): void
    {
        $upload = $this->upload($this->alpha)->json('upload');

        $this->save($this->alpha, $upload)->assertOk()->assertJsonPath('values.attachment', 'notes.txt');
        Storage::disk(Run::DISK)->assertExists($this->alpha->fresh()->attachment);
        $this->assertDatabaseMissing('kabinet_uploads', ['id' => $upload]);

        $this->save($this->alpha, $upload)->assertUnprocessable()->assertExactJson(self::INVALID);
    }

    public function test_a_field_keeps_its_files_on_its_own_disk(): void
    {
        PostResource::$attachmentDisk = 'archive';
        Storage::fake('archive');
        $upload = $this->upload($this->alpha)->json('upload');

        $this->save($this->alpha, $upload)->assertOk();
        $path = $this->alpha->fresh()->attachment;
        Storage::disk('archive')->assertExists($path);
        Storage::disk(Run::DISK)->assertMissing($path);
        $this->get("/kabinet/resources/posts/records/{$this->alpha->id}/files/attachment")->assertOk()->assertStreamedContent('hello');

        $this->alpha->fresh()->delete();
        Storage::disk('archive')->assertMissing($path);
    }

    public function test_a_field_may_leave_its_files_on_the_disk(): void
    {
        PostResource::$attachmentKept = true;
        $this->save($this->alpha, $this->upload($this->alpha)->json('upload'))->assertOk();
        $old = $this->alpha->fresh()->attachment;

        $this->save($this->alpha, $this->upload($this->alpha)->json('upload'))->assertOk();
        $new = $this->alpha->fresh()->attachment;
        Storage::disk(Run::DISK)->assertExists($old);

        $this->alpha->fresh()->delete();
        Storage::disk(Run::DISK)->assertExists($new);
    }

    public function test_a_field_keeps_its_files_in_its_directory_and_old_paths_still_open(): void
    {
        $old = $this->upload($this->alpha)->json('upload');
        $this->save($this->alpha, $old)->assertOk();
        $oldPath = $this->alpha->fresh()->attachment;
        $this->assertSame("uploads/{$old}/notes.txt", $oldPath);
        PostResource::$attachmentDirectory = 'posts/attachments/';
        $this->get("/kabinet/resources/posts/records/{$this->alpha->id}/files/attachment")->assertOk()->assertStreamedContent('hello');

        $new = $this->upload($this->alpha)->json('upload');
        $this->save($this->alpha, $new)->assertOk()->assertJsonPath('values.attachment', 'notes.txt');

        $this->assertSame("posts/attachments/{$new}/notes.txt", $this->alpha->fresh()->attachment);
        Storage::disk(Run::DISK)->assertExists("posts/attachments/{$new}/notes.txt");
        Storage::disk(Run::DISK)->assertMissing("uploads/{$new}/notes.txt");
        Storage::disk(Run::DISK)->assertMissing($oldPath);
        $this->get("/kabinet/resources/posts/records/{$this->alpha->id}/files/attachment")->assertOk()->assertStreamedContent('hello');
    }

    public function test_a_field_keeps_its_files_under_a_generated_name(): void
    {
        PostResource::$attachmentDirectory = 'slides';
        PostResource::$attachmentHashed = true;
        $sent = UploadedFile::fake()->createWithContent('Знижка 50% #1.TXT', 'hello');
        $upload = $this->post('/kabinet/uploads', ['resource' => 'posts', 'record' => $this->alpha->id, 'field' => 'attachment', 'file' => $sent])->assertCreated()->json('upload');

        $this->save($this->alpha, $upload)->assertOk();

        $this->assertMatchesRegularExpression("~^slides/{$upload}/[0-9a-f]{32}\.txt$~", $this->alpha->fresh()->attachment);
        $this->get("/kabinet/resources/posts/records/{$this->alpha->id}/files/attachment")->assertOk()->assertStreamedContent('hello');
    }

    public function test_pruning_removes_old_uploads_files_and_rows_and_keeps_new_ones(): void
    {
        $old = $this->upload($this->alpha)->json('upload');
        $new = $this->upload($this->alpha)->json('upload');
        DB::table('kabinet_uploads')->where('id', $old)->update(['created_at' => now()->subDays(2)]);

        $this->artisan('kabinet:prune-uploads')->expectsOutput('Pruned 1 uploads.')->assertSuccessful();

        $this->assertDatabaseMissing('kabinet_uploads', ['id' => $old]);
        Storage::disk(Run::DISK)->assertMissing("uploads/{$old}");
        $this->assertDatabaseHas('kabinet_uploads', ['id' => $new]);
        Storage::disk(Run::DISK)->assertExists("uploads/{$new}/notes.txt");
    }

    public function test_pruning_removes_downloads_older_than_a_day(): void
    {
        $disk = Storage::disk(Run::DISK);
        $disk->put('downloads/1/old/a.csv', 'a');
        $disk->put('downloads/1/new/b.csv', 'b');
        touch($disk->path('downloads/1/old/a.csv'), now()->subDays(2)->getTimestamp());

        $this->artisan('kabinet:prune-uploads')->assertSuccessful();

        $disk->assertMissing('downloads/1/old/a.csv');
        $disk->assertExists('downloads/1/new/b.csv');
    }

    public function test_an_upload_is_saved_only_into_a_field_with_the_settings_it_was_checked_against(): void
    {
        $upload = $this->upload($this->alpha)->json('upload');
        PostResource::$attachmentFromMedia = true; // another setting: the field is no longer the one that checked it

        $this->save($this->alpha, $upload)->assertUnprocessable();
    }

    public function test_pruning_removes_finished_runs_older_than_a_day_with_their_files(): void
    {
        $run = fn (string $status, string $age) => tap(Run::query()->create(['user_id' => (string) $this->ann->id, 'resource' => 'posts', 'action' => 'export', 'status' => $status, 'total' => 1, 'created_at' => now()->sub($age)]),
            fn (Run $run) => Storage::disk(Run::DISK)->put("runs/{$run->id}/export.csv", 'a'));
        $old = $run(Run::COMPLETED, '2 days');
        $old->record(0, '1', null);
        $new = $run(Run::COMPLETED, '1 hour');
        $running = $run(Run::QUEUED, '2 days');

        $this->artisan('kabinet:prune-uploads')->expectsOutput('Pruned 1 runs.')->assertSuccessful();

        $this->assertEqualsCanonicalizing([$new->id, $running->id], Run::query()->pluck('id')->all());
        $this->assertSame(0, DB::table('kabinet_run_outcomes')->count());
        Storage::disk(Run::DISK)->assertMissing("runs/{$old->id}/export.csv");
        Storage::disk(Run::DISK)->assertExists("runs/{$new->id}/export.csv");
    }

    public function test_uploads_are_throttled_at_30_a_minute(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->upload($this->alpha)->assertCreated();
        }

        $this->upload($this->alpha)->assertStatus(429)->assertHeader('Retry-After');
    }

    public function test_a_field_may_keep_the_files_url_and_read_it_back(): void
    {
        PostResource::$attachmentDisk = 'cdn';
        PostResource::$attachmentDirectory = 'authors';
        PostResource::$attachmentUrl = true;
        Storage::fake('cdn', ['url' => 'https://cdn.example.test/files']);

        $this->save($this->alpha, $this->upload($this->alpha)->json('upload'))->assertOk()->assertJsonPath('values.attachment', 'notes.txt');
        $url = $this->alpha->fresh()->attachment;
        $this->assertStringStartsWith('https://cdn.example.test/files/authors/', $url);
        $this->get("/kabinet/resources/posts/records/{$this->alpha->id}/files/attachment")->assertOk()->assertStreamedContent('hello');

        // A path from the site's root, as older rows keep it, is the same file.
        $this->alpha->update(['attachment' => substr($url, strlen('https://cdn.example.test'))]);
        $this->get("/kabinet/resources/posts/records/{$this->alpha->id}/files/attachment")->assertOk();

        $this->alpha->update(['attachment' => 'https://elsewhere.test/x.txt']);
        $this->get("/kabinet/resources/posts/records/{$this->alpha->id}/files/attachment")->assertNotFound();
        $this->save($this->alpha, $this->upload($this->alpha)->json('upload'))->assertOk();
        $this->assertStringStartsWith('https://cdn.example.test/files/authors/', $this->alpha->fresh()->attachment);
    }

    public function test_a_field_from_media_takes_a_file_already_on_its_disk_and_never_deletes_it(): void
    {
        PostResource::$attachmentFromMedia = true;
        Storage::fake(Run::DISK, ['url' => 'https://cdn.example.test/files']);
        Storage::disk(Run::DISK)->put('library/shared.txt', 'shared');
        $pick = fn (string $url) => $this->patchJson("/kabinet/resources/posts/records/{$this->alpha->id}", ['values' => ['attachment' => ['url' => $url]]]);

        $pick('https://cdn.example.test/files/library/shared.txt')->assertOk()->assertJsonPath('values.attachment', 'shared.txt');
        $this->assertSame('library/shared.txt', $this->alpha->fresh()->attachment);

        foreach (['https://cdn.example.test/files/library/missing.txt', 'https://elsewhere.test/library/shared.txt',
            'https://cdn.example.test/files/library/../library/shared.txt'] as $url) {
            $pick($url)->assertUnprocessable();
        }
        Storage::disk(Run::DISK)->put('library/run.php', '<?php');
        $pick('https://cdn.example.test/files/library/run.php')->assertUnprocessable();

        // Replaced, the shared file stays.
        $this->save($this->alpha, $this->upload($this->alpha)->json('upload'))->assertOk();
        Storage::disk(Run::DISK)->assertExists('library/shared.txt');
    }

    public function test_a_field_takes_a_picked_file_only_from_media(): void
    {
        Storage::disk(Run::DISK)->put('library/shared.txt', 'shared');

        $this->patchJson("/kabinet/resources/posts/records/{$this->alpha->id}", ['values' => ['attachment' => ['url' => Storage::disk(Run::DISK)->url('library/shared.txt')]]])
            ->assertUnprocessable();
    }

    public function test_an_action_takes_an_upload_made_for_its_own_field_only(): void
    {
        $url = "/kabinet/resources/posts/records/{$this->alpha->id}/actions/retitle";
        $memo = fn (string $name, string $field = 'memo') => $this->post('/kabinet/uploads', ['resource' => 'posts', 'action' => 'retitle', 'field' => $field, 'file' => UploadedFile::fake()->createWithContent($name, 'Beta')]);

        $memo('a.pdf')->assertUnprocessable();
        $memo('a.txt', 'title')->assertNotFound();
        // A form field's upload is no file for the action.
        $this->postJson($url, ['values' => ['memo' => ['upload' => $this->upload($this->alpha)->json('upload')]]])->assertUnprocessable();

        $this->postJson($url, ['values' => ['memo' => ['upload' => $memo('a.txt')->assertCreated()->json('upload')]]])->assertOk();
        $this->assertSame('Beta', $this->alpha->fresh()->title);
    }

    private function upload(Post $post): TestResponse
    {
        return $this->post('/kabinet/uploads', ['resource' => 'posts', 'record' => $post->id, 'field' => 'attachment', 'file' => UploadedFile::fake()->createWithContent('notes.txt', 'hello')]);
    }

    private function save(Post $post, string $upload): TestResponse
    {
        return $this->patchJson("/kabinet/resources/posts/records/{$post->id}", ['values' => ['attachment' => ['upload' => $upload]]]);
    }

    public function test_a_picture_put_into_a_rich_editor_is_kept_at_once_and_its_url_returned(): void
    {
        PostResource::$pictures = true;
        Storage::fake('pictures');
        $png = UploadedFile::fake()->createWithContent('My photo #1.PNG', "\x89PNG\r\n\x1A\n".str_repeat("\0", 32));

        $url = $this->post('/kabinet/uploads', ['resource' => 'posts', 'record' => $this->alpha->id, 'field' => 'excerpt', 'file' => $png])->assertCreated()->json('url');
        $path = substr($url, strlen(Storage::disk('pictures')->url('')));
        $this->assertMatchesRegularExpression('#^articles/[0-9a-f]{32}\.png$#', $path);
        Storage::disk('pictures')->assertExists($path);

        $this->post('/kabinet/uploads', ['resource' => 'posts', 'field' => 'excerpt', 'file' => $png])->assertCreated();
        $this->post('/kabinet/uploads', ['resource' => 'posts', 'field' => 'excerpt', 'file' => UploadedFile::fake()->createWithContent('a.png', 'not a picture')])->assertUnprocessable();
        $this->post('/kabinet/uploads', ['resource' => 'posts', 'field' => 'excerpt', 'file' => UploadedFile::fake()->createWithContent('big.png', "\x89PNG\r\n\x1A\n".str_repeat("\0", 2048))])->assertUnprocessable();
        $this->post('/kabinet/uploads', ['resource' => 'posts', 'field' => 'title', 'file' => $png])->assertNotFound();
    }

    public function test_a_rich_editor_that_takes_pictures_says_so_and_keeps_img(): void
    {
        PostResource::$pictures = true;

        $field = collect($this->getJson('/kabinet/resources/posts/schema')->json('form'))->firstWhere('key', 'excerpt');

        $this->assertSame(['accept' => ['.png', '.jpg', '.jpeg', '.gif', '.webp', '.avif'], 'max_size' => 1024], $field['props']['attachments']);
        $this->assertContains('img', $field['props']['markup']['elements']);
        $this->assertContains('src', $field['props']['markup']['attributes']);
    }

    public function test_a_write_the_disk_refuses_fails_instead_of_saving_a_path_to_nothing(): void
    {
        // A root under a file: every write fails, and `throw => false` (Laravel's default) answers it with false.
        config(['filesystems.disks.broken' => ['driver' => 'local', 'root' => __FILE__.'/broken', 'throw' => false]]);

        $this->expectException(\RuntimeException::class);
        (new \Kabinet\Laravel\Ports\DiskFiles('broken'))->put('a.txt', 'x');
    }
}
