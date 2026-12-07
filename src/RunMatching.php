<?php

namespace Kabinet\Laravel;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Kabinet\Action;
use Kabinet\Key;
use Kabinet\Kabinet;
use Kabinet\Table\ListQuery;
use Throwable;

/**
 * The first half of a queued bulk action over every record a list query matches: runs the query when
 * the worker gets to it, not when the user asked, then starts the run's batch as a selection would.
 */
final class RunMatching implements ShouldQueue
{
    use Queueable;

    /** A worker killed mid-job counts as an attempt too. */
    public int $tries = 3;

    public function __construct(public readonly string $run, public readonly string $label, public readonly string $query, public readonly array $values) {}

    /**
     * The total and the batch's jobs commit together (the queue is the database), so a retried job
     * finds the total set, or the run closed when nothing matched, and does nothing.
     */
    public function handle(Kabinet $kabinet): void
    {
        $empty = DB::transaction(function () use ($kabinet) {
            $run = Run::lockForUpdate()->findOrFail($this->run);
            if ($run->status !== Run::QUEUED || $run->total > 0) {
                return false;
            }
            $user = RunAction::owner($run, $kabinet);
            if ($user === null) {
                return false;
            }
            $resource = $kabinet->get($run->resource, $user);
            $resource->action($run->action, [Action::BULK], $user);
            $ids = Key::all($resource->listed($user, $kabinet->within($resource, ListQuery::parse($this->query), $user)));
            if ($ids === []) {
                return true;
            }
            $run->forceFill(['total' => count($ids)])->save();
            RunAction::start($run, $this->label, $ids, $this->values);

            return false;
        });

        // No jobs, so no batch to close it.
        if ($empty) {
            RunAction::complete($this->run, $this->label);
        }
    }

    public function failed(Throwable $failure): void
    {
        RunAction::failed($this->run, $this->label);
    }
}
