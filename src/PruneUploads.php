<?php

namespace Kabinet\Laravel;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Kabinet\Backend;

/**
 * Deletes uploads no save took within a day: a form abandoned after its upload leaves one behind. And finished runs
 * a day old with their files (an export's): the client polled them long ago.
 */
final class PruneUploads extends Command
{
    protected $signature = 'kabinet:prune-uploads';

    protected $description = 'Delete panel uploads that no save took and finished runs, older than a day';

    public function handle(): void
    {
        $before = now()->subDay();
        $pruned = Backend::files()->prune($before);
        $this->info("Pruned {$pruned} uploads.");

        // A run still queued may be a long one at work: it stays.
        $runs = Run::query()->where('status', '<>', Run::QUEUED)->where('created_at', '<', $before)->pluck('id');
        foreach ($runs as $id) {
            Storage::disk(Run::DISK)->deleteDirectory("runs/{$id}");
        }
        // Not left to the foreign key's cascade: SQLite enforces it only when the app turns it on.
        DB::table('kabinet_run_outcomes')->whereIn('run_id', $runs)->delete();
        Run::query()->whereKey($runs)->delete();
        $this->info("Pruned {$runs->count()} runs.");
    }
}
