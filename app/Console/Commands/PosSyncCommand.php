<?php

namespace App\Console\Commands;

use App\Helpers\Pos;
use App\Services\Pos\ClientSyncService;
use App\Services\Pos\ContactPush;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Carbon\Carbon;

/**
 * The counter's own heartbeat: pull the master's data, push what was sold.
 *
 * The command runs every minute; it decides by itself whether the round is
 * due, so the interval is the one the counter was configured with.
 */
class PosSyncCommand extends Command
{
    protected $signature = 'pos:sync
                            {--pull : Only pull the master\'s data}
                            {--push : Only push what this counter created}
                            {--contacts : Only push the customers that are waiting}
                            {--force : Run now, even when the interval has not passed}
                            {--contacts-token= : The lock the push of a changed customer holds}';

    protected $description = 'Sync this counter with its master';

    public function handle(ClientSyncService $sync): int
    {
        if (! Pos::isClient()) {
            $this->info('This installation is a master - it has no master to sync with.');

            return self::SUCCESS;
        }

        if (! Pos::isConfigured()) {
            $this->warn('This counter is not registered with a master yet. Use "Counter setup" in the launcher.');

            return self::SUCCESS;
        }

        try {
            return $this->doTheRound($sync);
        } finally {
            // The push of a changed customer holds a lock while it runs; the
            // process that took it lets it go again. A round that did not take
            // the lock leaves it alone - it is not its lock to release.
            ContactPush::done($this->option('contacts-token') ?: null);
        }
    }

    /**
     * Do what the options ask for.
     */
    private function doTheRound(ClientSyncService $sync): int
    {
        if (! $this->option('force') && ! $this->due()) {
            $this->line('The next sync is not due yet.');

            return self::SUCCESS;
        }

        // The customers that are waiting go up on their own, without the
        // rest of the round: a customer the cashier just took should not wait
        // for the sales and the cash movements to go up as well.
        if ($this->option('contacts')) {
            $answer = ['push' => $sync->pushWaitingContacts()];

            $this->report($answer);

            return self::SUCCESS;
        }

        $onlyPull = $this->option('pull') && ! $this->option('push');
        $onlyPush = $this->option('push') && ! $this->option('pull');

        $answer = $onlyPull
            ? ['pull' => $sync->pull()]
            : ($onlyPush ? ['push' => $sync->push()] : $sync->sync());

        $this->report($answer);

        return self::SUCCESS;
    }

    /**
     * Is the next round due?
     */
    private function due(): bool
    {
        $last = Cache::get('pos.last_pull') ?: Cache::get('pos.last_push');

        if (! $last) {
            return true;
        }

        try {
            $due = Carbon::parse($last)->addMinutes(Pos::syncIntervalMinutes());
        } catch (\Throwable $e) {
            return true;
        }

        return $due->isPast();
    }

    /**
     * Tell the user what the round did.
     *
     * @param  array<string, mixed>  $answer
     */
    private function report(array $answer): void
    {
        if (isset($answer['pull'])) {
            $pull = $answer['pull'];

            if (! empty($pull['error'])) {
                $this->warn('Pull: '.$pull['error']);
            } else {
                $rows = array_sum($pull['counts'] ?? []);
                $this->info('Pull: '.$rows.' rows from the master.');
            }
        }

        if (isset($answer['push'])) {
            $push = $answer['push'];

            if (! empty($push['error'])) {
                $this->warn('Push: '.$push['error']);

                return;
            }

            $this->info('Push: '.($push['contacts']['pushed'] ?? 0).' contacts, '.($push['sales']['pushed'] ?? 0).' sales.');

            foreach (array_merge($push['contacts']['errors'] ?? [], $push['sales']['errors'] ?? []) as $error) {
                $this->warn('  '.($error['error'] ?? 'unknown error'));
            }
        }
    }
}
