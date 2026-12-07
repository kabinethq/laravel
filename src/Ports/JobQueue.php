<?php

namespace Kabinet\Laravel\Ports;

use Kabinet\Action;
use Kabinet\Http\UploadedFile;
use Kabinet\Laravel\Run;
use Kabinet\Laravel\RunAction;
use Kabinet\Laravel\RunMatching;
use Kabinet\Laravel\RunStandalone;
use Kabinet\Ports\Queue;
use Kabinet\Resource;

/** Runs on Laravel's queue: a `Run` row the client polls, then a batch of jobs or one job. */
final class JobQueue implements Queue
{
    public function bulk(Resource $resource, Action $action, object $user, array $ids, array $values): string
    {
        $run = self::run($resource, $action, $user, count($ids));
        RunAction::start($run, $action->getLabel(), $ids, $values);

        return $run->id;
    }

    /** The total is known once the worker has run the query. */
    public function matching(Resource $resource, Action $action, object $user, string $query, array $values): string
    {
        $run = self::run($resource, $action, $user, 0);
        dispatch(new RunMatching($run->id, $action->getLabel(), $query, $values));

        return $run->id;
    }

    /** The total is the handler's to count, in the worker. */
    public function standalone(Resource $resource, Action $action, object $user, string $query, array $values): string
    {
        $run = self::run($resource, $action, $user, 0);
        foreach ($values as $key => $value) {
            if ($value instanceof UploadedFile) {
                $values[$key] = $run->upload($key, $value);
            }
        }
        dispatch(new RunStandalone($run->id, $action->getLabel(), $query, $values));

        return $run->id;
    }

    private static function run(Resource $resource, Action $action, object $user, int $total): Run
    {
        return Run::create([
            'user_id' => (string) $user->getAuthIdentifier(),
            'resource' => $resource::NAME,
            'action' => $action->name,
            'status' => Run::QUEUED,
            'total' => $total,
        ]);
    }
}
