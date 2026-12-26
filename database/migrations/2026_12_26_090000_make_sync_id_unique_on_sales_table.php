<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Makes `sales.sync_id` unique.
 *
 * `sync_id` is the idempotency key for offline sales: a client that pushes the
 * same sale twice must never create two sales. Until now the check lived in
 * application code only (SyncController::pushSales), which two concurrent
 * requests could both pass. The unique index makes the guarantee a property of
 * the database.
 *
 * Existing duplicates are resolved first: the oldest *active* row keeps the
 * sync_id and the others are cleared, so no sale loses its identity.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sales', 'sync_id')) {
            return;
        }

        $this->clearDuplicateSyncIds();

        $plainIndex = $this->indexName('sales', 'sync_id', false);
        $uniqueIndex = $this->indexName('sales', 'sync_id', true);

        Schema::table('sales', function (Blueprint $table) use ($plainIndex, $uniqueIndex) {
            if ($uniqueIndex !== null) {
                $table->dropUnique($uniqueIndex);
            }

            if ($plainIndex !== null) {
                $table->dropIndex($plainIndex);
            }

            $table->unique('sync_id', 'sales_sync_id_unique');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('sales', 'sync_id')) {
            return;
        }

        $uniqueIndex = $this->indexName('sales', 'sync_id', true);

        Schema::table('sales', function (Blueprint $table) use ($uniqueIndex) {
            if ($uniqueIndex !== null) {
                $table->dropUnique($uniqueIndex);
            }

            $table->index('sync_id', 'sales_sync_id_index');
        });
    }

    /**
     * Keep the oldest active duplicate, clear the rest.
     */
    private function clearDuplicateSyncIds(): void
    {
        $duplicates = DB::table('sales')
            ->select('sync_id')
            ->whereNotNull('sync_id')
            ->groupBy('sync_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('sync_id');

        foreach ($duplicates as $syncId) {
            $rows = DB::table('sales')
                ->where('sync_id', $syncId)
                ->orderByRaw('deleted_at IS NOT NULL')   // active rows first
                ->orderBy('id')
                ->pluck('id');

            $keep = $rows->shift();

            if ($keep === null) {
                continue;
            }

            DB::table('sales')->whereIn('id', $rows)->update(['sync_id' => null]);
        }
    }

    /**
     * The name of the index on the given column, when it matches the kind.
     */
    private function indexName(string $table, string $column, bool $unique): ?string
    {
        foreach (DB::getSchemaBuilder()->getIndexes($table) as $index) {
            // The schema builder returns plain arrays.
            $columns = $index['columns'] ?? [];
            $isUnique = (bool) ($index['unique'] ?? false);

            if ($isUnique !== $unique) {
                continue;
            }

            if (in_array($column, $columns, true)) {
                return $index['name'] ?? null;
            }
        }

        return null;
    }
};
