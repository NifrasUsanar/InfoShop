<?php

namespace App\Console\Commands;

use App\Helpers\Pos;
use App\Services\Pos\ClientSyncService;
use Illuminate\Console\Command;

/**
 * Downloads the master's data from scratch again.
 *
 * What the counter made goes up to the master first; if anything of it cannot
 * be sent, the resync stops before a row is touched. The local database is
 * backed up, every mirrored table is pulled whole and the rows the master no
 * longer has are removed. The launcher runs this after its own confirmation
 * dialog.
 */
class PosResyncCommand extends Command
{
    protected $signature = 'pos:resync
                            {--force : Run without asking for confirmation (the launcher confirms first)}';

    protected $description = 'Send waiting local work, back up, and download every master table again';

    public function handle(ClientSyncService $sync): int
    {
        if (! Pos::isClient()) {
            $this->warn('This installation is a master - it has no master to resync with.');

            return self::SUCCESS;
        }

        if (! Pos::isConfigured()) {
            $this->warn('This counter is not registered with a master yet.');

            return self::FAILURE;
        }

        if (! $this->option('force')
            && ! $this->confirm('This sends the waiting sales and customers, backs up the local database and downloads all master data again. Continue?')) {
            return self::SUCCESS;
        }

        $result = $sync->resync();

        if (! $result['ok']) {
            $this->error((string) ($result['error'] ?? 'The fresh resync failed.'));

            return self::FAILURE;
        }

        $pull = (array) ($result['pull'] ?? []);
        $received = array_sum((array) ($pull['counts'] ?? []));
        $push = (array) ($result['pushed'] ?? []);
        $sent = (int) ($push['sales']['pushed'] ?? 0)
            + (int) ($push['contacts']['pushed'] ?? 0)
            + (int) ($push['cash_logs']['pushed'] ?? 0);
        $removed = array_sum(array_map('intval', (array) ($result['removed'] ?? [])));

        if (! empty($result['backup'])) {
            $this->line('Local database backed up to ' . $result['backup']);
        }

        $this->line("Fresh resync complete: {$received} rows received from the master, {$sent} sent, {$removed} stale rows removed.");

        return self::SUCCESS;
    }
}
