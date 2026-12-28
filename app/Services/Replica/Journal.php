<?php

namespace App\Services\Replica;

use App\Helpers\Pos;
use App\Models\Collection;
use App\Models\Contact;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * The journal of the master.
 *
 * Every change to a row a counter mirrors is written down here, so a counter can
 * learn about the change without pulling the whole table again. The journal
 * knows a row by the id the master gave it - the same id the counter knows the
 * row by - so no extra identity column is needed on the mirrored tables.
 *
 * The journal lives on the master only. A counter has nobody to serve, so it
 * keeps no journal of its own.
 */
class Journal
{
    /**
     * The models that are written down, and the name the sync api uses for
     * their table.
     *
     * Only the tables that are big enough to be worth a change feed are in
     * here. The small ones - the settings, the stores, the roles - are pulled
     * whole in every round, so a change to them cannot be missed.
     */
    private const TABLES = [
        Product::class => 'products',
        ProductBatch::class => 'batches',
        ProductStock::class => 'stocks',
        Contact::class => 'contacts',
        Collection::class => 'collections',
        // The product-collection links are written down by CollectionProducts:
        // they are a pivot table and have no model of their own.
    ];

    /**
     * Whether this installation keeps a journal.
     *
     * The question is asked once: an installation that has not been migrated
     * yet must not write a warning for every row it saves.
     */
    private static ?bool $keepsJournal = null;

    /**
     * Does this installation keep a journal?
     */
    private static function keepsJournal(): bool
    {
        if (self::$keepsJournal === null) {
            self::$keepsJournal = Schema::hasTable('sync_changes');
        }

        return self::$keepsJournal;
    }

    /**
     * The name the sync api uses for the table of a model.
     */
    public static function tableFor(Model $model): ?string
    {
        return self::TABLES[$model::class] ?? null;
    }

    /**
     * A row was written.
     */
    public function handleSaved(Model $model): void
    {
        $this->record($model, 'upsert');
    }

    /**
     * A row was removed.
     *
     * A soft delete counts as a removal: the row is still there, but nobody
     * should sell it any more.
     */
    public function handleDeleted(Model $model): void
    {
        $this->record($model, 'delete');
    }

    /**
     * Write a change down.
     *
     * The journal must never stand in the way of the shop: a row that cannot
     * be written down is a lost change, not a broken sale.
     */
    private function record(Model $model, string $op): void
    {
        $table = self::tableFor($model);

        if ($table === null) {
            return;
        }

        $this->recordRow(
            $table,
            (int) $model->getKey(),
            $op,
            $op === 'upsert' ? $model->getAttributes() : null
        );
    }

    /**
     * Write down a row that has no model of its own, such as a pivot row.
     *
     * @param  array<string, mixed>|null  $payload  the row as the master holds it
     */
    public function recordRow(string $table, int $rowId, string $op = 'upsert', ?array $payload = null): void
    {
        if ($rowId <= 0 || ! Pos::isMaster()) {
            return;
        }

        if (! self::keepsJournal()) {
            return;
        }

        try {
            DB::table('sync_changes')->insert([
                'table_name' => $table,
                'row_id' => $rowId,
                'op' => $op,
                'payload' => $op === 'upsert' ? json_encode($payload ?? []) : null,
                'changed_at' => now(),
                'client_id' => $this->clientId(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Pos journal: a change could not be written down', [
                'table' => $table,
                'row_id' => $rowId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * The counter that caused the change, if a counter did.
     *
     * The master books what a counter pushes; such a change belongs to that
     * counter and says so.
     */
    private function clientId(): ?string
    {
        try {
            $token = request()->user()?->currentAccessToken();
        } catch (\Throwable $e) {
            return null;
        }

        if (! $token instanceof PersonalAccessToken) {
            return null;
        }

        $clientId = $token->getAttribute('client_id');

        return $clientId ? (string) $clientId : null;
    }
}
