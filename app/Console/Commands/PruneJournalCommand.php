<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Keeps the journal of the master short.
 *
 * The journal holds the changes a counter can still learn about. A counter that
 * has been away for longer than the journal's memory is told to pull the
 * whole table instead, so the old entries can go.
 */
class PruneJournalCommand extends Command
{
    protected $signature = 'pos:prune-journal
                            {--days=30 : How long a change is kept}';

    protected $description = 'Delete the journal entries of the master that are older than the given number of days';

    public function handle(): int
    {
        if (! Schema::hasTable('sync_changes')) {
            $this->warn('This installation has no journal.');

            return self::SUCCESS;
        }

        $days = max(1, (int) $this->option('days'));

        $cutoff = now()->subDays($days);

        $deleted = DB::table('sync_changes')->where('changed_at', '<', $cutoff)->delete();

        $this->info($deleted.' journal entries older than '.$days.' days were deleted.');

        return self::SUCCESS;
    }
}
