<?php

namespace Kabinet\Laravel\Ports;

use DateTimeInterface;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Kabinet\Backend;
use Kabinet\Effect;
use Kabinet\Http\UploadedFile;
use Kabinet\Laravel\Run;
use Kabinet\Ports\Files;
use RuntimeException;

/**
 * The panel's files on the `Run::DISK` disk (or another, `on`), and its uploads waiting for a save in the
 * `kabinet_uploads` table: one per field of one record (or of a new one) and one user. Uploads wait on the
 * panel's disk; a save takes one in the record's transaction, copying it onto its field's disk or into its
 * directory, and a save that fails leaves it to be taken again (the copy is overwritten then).
 *
 * An upload is bound to the record's model rather than its resource: the form validating a save
 * knows its record, not its resource, and a save through another resource of the same model needs
 * `update` there anyway.
 *
 * Untaken uploads are pruned daily (`kabinet:prune-uploads`, scheduled by the service provider).
 */
final class DiskFiles implements Files
{
    private const UPLOADS = 'kabinet_uploads';

    public function __construct(private readonly string $disk = Run::DISK) {}

    public function on(?string $disk): self
    {
        return new self($disk ?? Run::DISK);
    }

    public function upload(UploadedFile $file, string $name, object $user, object $record, string $field): string
    {
        $id = (string) Str::uuid();
        $path = self::uploads()->putFileAs("uploads/{$id}", new File($file->path), $name) ?: self::failed("uploads/{$id}/{$name}");
        DB::table(self::UPLOADS)->insert([...self::owner($user, $record, $field), 'id' => $id, 'path' => $path, 'created_at' => now()]);

        return $id;
    }

    /** Locks the upload until the transaction ends, so two saves can't both take it. */
    public function available(string $id, object $user, object $record, string $field): bool
    {
        return Str::isUuid($id) && DB::table(self::UPLOADS)->lockForUpdate()->where(['id' => $id, ...self::owner($user, $record, $field)])->exists();
    }

    public function take(string $id, ?string $directory = null): string
    {
        $upload = DB::table(self::UPLOADS)->where('id', $id)->value('path');
        DB::table(self::UPLOADS)->where('id', $id)->delete();
        $path = $directory === null ? $upload : "{$directory}/{$id}/".basename($upload);
        if ($this->disk !== Run::DISK || $path !== $upload) {
            $stream = self::uploads()->readStream($upload) ?? self::failed($upload);
            $this->writeStream($path, $stream);
            is_resource($stream) && fclose($stream);
            Backend::records()->afterCommit(fn () => self::uploads()->deleteDirectory(dirname($upload)));
        }

        return $path;
    }

    public function prune(DateTimeInterface $before): int
    {
        $stale = DB::table(self::UPLOADS)->where('created_at', '<', $before)->pluck('id');
        foreach ($stale as $id) {
            self::uploads()->deleteDirectory("uploads/{$id}");
        }
        DB::table(self::UPLOADS)->whereIn('id', $stale)->delete();
        foreach ($this->disk()->allFiles(Effect::DOWNLOADS) as $path) {
            $this->disk()->lastModified($path) < $before->getTimestamp() && $this->disk()->delete($path);
        }

        return $stale->count();
    }

    public function exists(string $path): bool
    {
        return $this->disk()->exists($path);
    }

    public function head(string $path, int $bytes): string
    {
        $stream = $this->disk()->readStream($path);
        $head = (string) fread($stream, $bytes);
        fclose($stream);

        return $head;
    }

    public function put(string $path, string $contents): void
    {
        $this->disk()->put($path, $contents) || self::failed($path);
    }

    public function files(string $directory): array
    {
        return $this->disk()->files($directory);
    }

    public function directories(string $directory): array
    {
        return $this->disk()->directories($directory);
    }

    public function delete(array $paths): void
    {
        $this->disk()->delete($paths);
    }

    public function url(string $path): string
    {
        return $this->disk()->url($path);
    }

    public function writeStream(string $path, mixed $stream): void
    {
        $this->disk()->writeStream($path, $stream) || self::failed($path);
    }

    /**
     * A disk whose config has `throw => false` (Laravel's default) answers a failed write with false: going on would
     * save a path to no file, and delete the upload it came from once the transaction commits.
     */
    private static function failed(string $path): never
    {
        throw new RuntimeException("kabinet: could not write the file `{$path}`.");
    }

    public function readStream(string $path): mixed
    {
        return $this->disk()->readStream($path);
    }

    /** A new record's `record_id` is null: "a new record", any of them. */
    private static function owner(object $user, object $record, string $field): array
    {
        return [
            'user_id' => (string) $user->getAuthIdentifier(),
            'model' => $record->getMorphClass(),
            'record_id' => $record->exists ? (string) $record->getKey() : null,
            'field' => $field,
        ];
    }

    private function disk(): FilesystemAdapter
    {
        return Storage::disk($this->disk);
    }

    /** Where uploads wait: the panel's disk, whichever disk this is. */
    private static function uploads(): FilesystemAdapter
    {
        return Storage::disk(Run::DISK);
    }
}
