<?php

namespace Kabinet\Laravel\Ports;

use Closure;
use Illuminate\Support\Facades\Event;
use Kabinet\Ports\Events;
use Kabinet\RecordChanged;
use Throwable;

/** Laravel's event dispatcher, synchronous: listeners run inside the change's transaction. */
final class LaravelEvents implements Events
{
    public function listen(Closure $listener): void
    {
        Event::listen(RecordChanged::class, $listener);
    }

    public function dispatch(RecordChanged $change): void
    {
        event($change);
    }

    public function report(Throwable $failure): void
    {
        report($failure);
    }
}
