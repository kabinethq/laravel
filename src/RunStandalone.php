<?php

namespace Kabinet\Laravel;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;
use Kabinet\Action;
use Kabinet\Kabinet;
use Kabinet\Table\ListQuery;
use Throwable;

/**
 * The background half of a queued standalone action, such as an export or an import: one job that
 * runs the handler on the user's records and stores its report. Carries ids and values only, so it
 * survives the worker: a job held by a worker that died returns to the queue and runs again.
 */
final class RunStandalone implements ShouldQueue
{
    use Queueable;

    /** A worker killed mid-job counts as an attempt too. */
    public int $tries = 3;

    /** `query` narrows the records as the list's query string does; `values` are the form's, uploads as paths. */
    public function __construct(public readonly string $run, public readonly string $label, public readonly string $query, public readonly array $values, public readonly ?string $record = null) {}

    /**
     * The handler's writes and the report commit together, so a retried job either redoes all of it
     * or finds the report and does nothing: the action runs exactly once. A file it writes before
     * the commit is written again by the retry, at the same path.
     */
    public function handle(Kabinet $kabinet): void
    {
        $run = Run::findOrFail($this->run);
        $user = RunAction::owner($run, $kabinet);
        if ($user === null) {
            return;
        }
        $resource = $kabinet->get($run->resource, $user);
        $action = $resource->action($run->action, [Action::STANDALONE], $user);
        $record = Action::formRecord($resource, $user, $this->record);

        DB::transaction(function () use ($kabinet, $user, $resource, $action, $record) {
            // Locked: a twin of this job waits here, then finds the report.
            $run = Run::lockForUpdate()->findOrFail($this->run);
            if ($run->report !== null) {
                return;
            }
            $result = $action->work($user, $resource->listed($user, $kabinet->within($resource, ListQuery::parse($this->query), $user)), $this->values, $run, $record);
            $run->forceFill(['total' => $result->total, 'report' => $result->jsonSerialize()])->save();
        });

        RunAction::complete($run->id, $this->label, tell: ! $action->fillsForm());
    }

    /** The last try broke: the run is closed as failed, as a bulk run's batch does. */
    public function failed(Throwable $failure): void
    {
        RunAction::failed($this->run, $this->label);
    }
}
