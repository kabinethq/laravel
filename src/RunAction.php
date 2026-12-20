<?php

namespace Kabinet\Laravel;

use Closure;
use Illuminate\Bus\Batch;
use Illuminate\Bus\Batchable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Kabinet\Action;
use Kabinet\Kabinet;
use Throwable;

/**
 * The background half of a queued action: one job per selected record, in one batch that a
 * `queue:work` worker runs. Carries ids only, so it survives the worker: a job held by a worker that
 * died returns to the queue after `retry_after` and runs again.
 */
final class RunAction implements ShouldQueue
{
    use Batchable, Queueable;

    /** A worker killed mid-job counts as an attempt too. */
    public int $tries = 3;

    public function __construct(public readonly string $run, public readonly int $position, public readonly string $id, public readonly array $values) {}

    /**
     * Dispatches the run's batch. Its callbacks run in the worker and close the run, as each job also
     * tries to: callbacks aren't retried, so a worker that died before them would leave the run open.
     *
     * @param  list<string>  $ids
     */
    public static function start(Run $run, string $label, array $ids, array $values): void
    {
        $id = $run->id;
        $jobs = array_map(fn (int $position) => new self($id, $position, $ids[$position], $values), array_keys($ids));

        // allowFailures: a job that broke doesn't cancel the others, as a failed record doesn't stop a bulk action.
        // `finally` needs no `hasFailures()`: a job that broke for good stored no outcome, so the run isn't done.
        Bus::batch($jobs)
            ->allowFailures()
            ->catch(fn (Batch $batch, Throwable $failure) => self::failed($id, $label))
            ->finally(fn (Batch $batch) => self::finished($id, $label))
            ->dispatch();
    }

    /**
     * The record's change and its outcome commit together, so a retried job that finds its outcome
     * does nothing: each record runs exactly once, even if a worker dies right after the commit.
     * Then the job tries to close the run, so the last job (or its retry) does even without callbacks.
     */
    public function handle(Kabinet $kabinet): void
    {
        $run = Run::findOrFail($this->run);
        $user = self::owner($run, $kabinet);
        if ($user === null) {
            return;
        }
        $resource = $kabinet->get($run->resource, $user);
        $action = $resource->action($run->action, [Action::BULK], $user);

        DB::transaction(function () use ($run, $user, $resource, $action) {
            if ($run->hasOutcome($this->position)) {
                return;
            }
            $reason = $action->attempt($resource, $user, $this->id, $this->values);
            // A twin of this job running at the same time fails here on the key and rolls back.
            $run->record($this->position, $this->id, $reason);
        });

        // After the commit, not inside it: of two last jobs committing at once, each in its own
        // transaction would miss the other's outcome, and neither would close the run.
        self::finished($run->id, $action->getLabel());
    }

    /** Closes the run as broken; `RunStandalone` closes its runs here too. */
    public static function failed(string $id, string $label): void
    {
        self::close($id, Run::FAILED, fn (Run $run) => new Notification("{$label} failed", self::counts($run), Notification::DANGER));
    }

    /** Does nothing until every record has its outcome. */
    private static function finished(string $id, string $label): void
    {
        if (Run::findOrFail($id)->isDone()) {
            self::complete($id, $label);
        }
    }

    /** Closes the run as done; `RunStandalone` closes its runs here too. */
    /** `tell`: false for a run whose result shows where it was started (a form action's values), not in a notification. */
    public static function complete(string $id, string $label, bool $tell = true): void
    {
        self::close($id, Run::COMPLETED, ! $tell ? null : function (Run $run) use ($label) {
            $status = $run->result()->failed === 0 ? Notification::SUCCESS : Notification::WARNING;

            return new Notification("{$label} finished", self::counts($run), $status);
        });
    }

    /**
     * Moves a queued run to `status` and stores its notification, in one transaction: whoever closes
     * it first — a job, its retry or a callback — sends the only notification, the rest change no row.
     * The push follows the commit; if the worker dies in between, polling still shows the stored row.
     *
     * @param  (Closure(Run): Notification)|null  $notification  null: nobody to tell
     */
    private static function close(string $id, string $status, ?Closure $notification): void
    {
        $closed = DB::transaction(function () use ($id, $status, $notification) {
            if (Run::whereKey($id)->where('status', Run::QUEUED)->update(['status' => $status]) === 0) {
                return null;
            }
            $run = Run::findOrFail($id);
            $owner = self::user($run);
            if ($notification === null || $owner === null) {
                return null;
            }
            $sent = $notification($run);
            // Set here: Laravel would give each send its own id, and the push must carry the stored row's.
            $sent->id = (string) Str::uuid();
            $owner->notifyNow($sent, [NotificationChannel::class]);

            return [$owner, $sent];
        });

        if ($closed !== null) {
            [$owner, $sent] = $closed;
            $sent->push($owner);
        }
    }

    /**
     * Who the run acts for, checked again as a request would be (`AllowedUser`): they may be deleted or shut out
     * while it waited. Then null, and the run is closed as failed with no notification: nobody to read it.
     */
    public static function owner(Run $run, Kabinet $kabinet): ?Authenticatable
    {
        $user = self::user($run);
        if ($user !== null && $kabinet->allows($user)) {
            return $user;
        }
        self::close($run->id, Run::FAILED, null);

        return null;
    }

    private static function user(Run $run): ?Authenticatable
    {
        return Auth::createUserProvider(config('auth.guards.kabinet.provider'))->retrieveById($run->user_id);
    }

    private static function counts(Run $run): string
    {
        $result = $run->result();

        return "{$result->succeeded} succeeded, {$result->failed} failed.";
    }
}
