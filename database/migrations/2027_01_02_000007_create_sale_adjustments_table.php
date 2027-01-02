<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sale_adjustments')) {
            Schema::create('sale_adjustments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('sale_id')->index();
                $table->unsignedBigInteger('charge_id')->nullable()->index();
                $table->unsignedBigInteger('parent_adjustment_id')->nullable()->index();
                $table->string('kind', 50)->default('custom');
                $table->string('name');
                $table->string('description')->nullable();
                $table->string('rate_type', 20)->nullable();
                $table->decimal('rate_value', 10, 2)->nullable();
                $table->decimal('base_amount', 12, 2)->default(0);
                // Signed final amount: positive adds to the sale total,
                // negative subtracts from it (a charge reversal on a return).
                $table->decimal('amount', 12, 2)->default(0);
                $table->boolean('is_taxable')->default(false);
                $table->boolean('is_tax_inclusive')->default(false);
                $table->integer('sort_order')->default(0);
                $table->text('notes')->nullable();
                $table->json('meta_data')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();
            });
        }

        $this->backfillLegacyCharges();
    }

    public function down(): void
    {
        if (Schema::hasTable('sale_items')) {
            // Restore the legacy charge rows the backfill soft-deleted.
            DB::table('sale_items')
                ->where('item_type', 'charge')
                ->whereNotNull('deleted_at')
                ->update(['deleted_at' => null]);
        }

        Schema::dropIfExists('sale_adjustments');
    }

    /**
     * Move existing sale_items tax/fee rows into sale_adjustments.
     */
    private function backfillLegacyCharges(): void
    {
        if (! Schema::hasTable('sale_items') || ! Schema::hasTable('sale_adjustments')) {
            return;
        }

        $legacy = DB::table('sale_items')
            ->whereNull('deleted_at')
            ->where(function ($query) {
                $query->where('item_type', 'charge')->orWhereNotNull('charge_id');
            })
            ->orderBy('id')
            ->get();

        if ($legacy->isEmpty()) {
            return;
        }

        $now = now();

        foreach ($legacy as $row) {
            $quantity = (float) ($row->quantity ?? 1);
            $unitPrice = (float) ($row->unit_price ?? 0);

            DB::table('sale_adjustments')->insert([
                'sale_id' => $row->sale_id,
                'charge_id' => $row->charge_id,
                'parent_adjustment_id' => null,
                'kind' => $row->charge_type ?: 'custom',
                'name' => $row->description ?: 'Charge',
                'description' => $row->description,
                'rate_type' => $row->rate_type,
                'rate_value' => $row->rate_value !== null ? (float) $row->rate_value : null,
                'base_amount' => $row->base_amount !== null ? (float) $row->base_amount : 0,
                'amount' => round($unitPrice * $quantity, 2),
                'is_taxable' => false,
                'is_tax_inclusive' => false,
                'sort_order' => (int) $row->id,
                'notes' => $row->notes ?? null,
                'meta_data' => $row->meta_data ?? null,
                'created_by' => $row->created_by ?? null,
                'created_at' => $row->created_at ?? $now,
                'updated_at' => $row->updated_at ?? $now,
                'deleted_at' => null,
            ]);
        }

        // Keep legacy rows out of product/report queries; the receipt and
        // return paths now read sale_adjustments.
        DB::table('sale_items')
            ->whereNull('deleted_at')
            ->where(function ($query) {
                $query->where('item_type', 'charge')->orWhereNotNull('charge_id');
            })
            ->update(['deleted_at' => $now]);
    }
};
