<?php

namespace App\Console\Commands;

use App\Helpers\Pos;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Clears the demo books a fresh counter inherited from the portable bundle.
 *
 * The bundle is seeded with demo sales, purchases and expenses so a master
 * has something to show. A counter, on the other hand, must only keep the
 * books it made itself: the demo rows have no sync id, never go up to the
 * master, and would otherwise show in the counter's reports as sales the
 * master has never heard of.
 *
 * The launcher runs this once, before the counter's first sync, only when
 * the installation was set up as a counter for the first time. Catalog,
 * users, settings and everything the master mirrors are left alone.
 */
class PosPrepareCounterCommand extends Command
{
    protected $signature = 'pos:prepare-counter
                            {--force : Clear the demo books (the launcher passes this for a fresh counter)}';

    protected $description = 'Clear demo sales and bookkeeping from a fresh counter before its first sync';

    /**
     * The bookkeeping tables the demo seeders fill, children first.
     */
    private const TABLES = [
        'reload_and_bill_metas',
        'loyalty_point_transactions',
        'employee_balance_logs',
        'salary_adjustments',
        'sale_items',
        'cash_logs',
        'transactions',
        'sales',
        'purchase_items',
        'purchase_transactions',
        'purchases',
        'expenses',
        'cheques',
        'salary_records',
        'quotation_items',
        'quotations',
        'quantity_adjustments',
    ];

    public function handle(): int
    {
        if (! Pos::isClient()) {
            $this->warn('This installation is a master - its books are its own.');

            return self::SUCCESS;
        }

        if (! $this->option('force')) {
            $this->warn('This clears the counter\'s sales and cash history. Run it with --force.');

            return self::FAILURE;
        }

        $cleared = DB::transaction(function () {
            $rows = [];

            foreach (self::TABLES as $table) {
                if (! Schema::hasTable($table)) {
                    continue;
                }

                $rows[$table] = DB::table($table)->delete();
            }

            return $rows;
        });

        // Nothing from the bundle is a round the counter really ran.
        foreach ([
            'pos.last_pull',
            'pos.last_push',
            'pos.last_error',
            'pos.sync_rounds',
            'pos.sync_watermark',
        ] as $key) {
            Cache::forget($key);
        }

        $total = array_sum($cleared);

        $this->info("The fresh counter's demo books were cleared ({$total} rows).");

        return self::SUCCESS;
    }
}
