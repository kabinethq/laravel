<?php

namespace Kabinet\Laravel;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\File;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Kabinet\Backend;
use Kabinet\BulkResult;
use Kabinet\Http\UploadedFile;
use Kabinet\Run as CoreRun;

/**
 * The journal of a queued action (concept §10.2), which the client polls at `GET …/runs/{run}`.
 * A bulk run's progress is counted from the outcomes its batch's jobs store, one per record; a
 * standalone run's job stores its whole `report` at once, and maybe a `file` (an export's).
 */
class Run extends Model implements CoreRun
{
    use HasUuids;

    public const QUEUED = 'queued';

    /** Not stored: a queued run with at least one outcome. */
    public const RUNNING = 'running';

    public const COMPLETED = 'completed';

    /** A job broke for good (the database went away), not just some of its records. */
    public const FAILED = 'failed';

    /** Where runs keep their files: an export's, and uploads until their run is done. */
    public const DISK = 'local';

    protected $table = 'kabinet_runs';

    /** Only when it started: `kabinet:prune-uploads` goes by it. */
    public const UPDATED_AT = null;

    protected $guarded = [];

    /** A property, not `casts()`: Laravel before 11 reads only this. */
    protected $casts = ['total' => 'integer', 'report' => 'array'];

    /** Not `id()`: Eloquent would take a method named as a column for a relation while the column is unset. */
    public function key(): string
    {
        return $this->getKey();
    }

    /** Saved with the run's report, in the job's transaction. */
    public function keepFile(string $path): void
    {
        $this->file = $path;
    }

    public function hasOutcome(int $position): bool
    {
        return $this->outcomes()->where('position', $position)->exists();
    }

    /** Every record has its outcome. Outcomes are only ever added, so once true it stays true. */
    public function isDone(): bool
    {
        return $this->outcomes()->count() === $this->total;
    }

    /** `reason` is why the record didn't run (`not_found`, `forbidden`, …), null when it did. */
    public function record(int $position, string $id, ?string $reason): void
    {
        $this->outcomes()->insert(['run_id' => $this->id, 'position' => $position, 'record_id' => $id, 'reason' => $reason]);
    }

    /** The outcomes so far, counted as a bulk action counts them, or a standalone run's report. */
    public function result(): BulkResult
    {
        if ($this->report !== null) {
            return BulkResult::from($this->report);
        }
        $result = new BulkResult($this->total);
        foreach ($this->outcomes()->orderBy('position')->get() as $outcome) {
            $result->add($outcome->record_id, $outcome->reason);
        }

        return $result;
    }

    /** Who started it and on which resource stay the panel's business, not the client's. */
    public function toArray(): array
    {
        $result = $this->result();
        $started = $result->succeeded + $result->failed > 0;
        $status = $this->status === self::QUEUED && $started ? self::RUNNING : $this->status;

        $data = ['id' => $this->id, 'action' => $this->action, 'status' => $status, ...$result->jsonSerialize()];
        if ($this->status === self::COMPLETED && $this->file !== null) {
            $data['file'] = ['name' => basename($this->file), 'url' => Backend::url("/runs/{$this->id}/file")];
        }

        return $data;
    }

    /**
     * Keeps a file of the command for the worker, on the panel's disk: the request's temporary copy
     * is gone by then. Its extension stays, as the type of an import is told by it. Returns its path.
     */
    public function upload(string $key, UploadedFile $file): string
    {
        return Storage::disk(self::DISK)->putFileAs($this->uploads(), new File($file->path), $key.'.'.strtolower($file->extension()));
    }

    /** Where `upload` keeps files; the run's job deletes them once it's done. */
    public function uploads(): string
    {
        return "runs/{$this->id}/uploads";
    }

    private function outcomes(): Builder
    {
        return DB::table('kabinet_run_outcomes')->where('run_id', $this->id);
    }
}
