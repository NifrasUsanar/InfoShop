<?php

use App\Models\Store;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the `registers` table — the invoice counters.
 *
 * Invoice numbers used to be built from the *store's* counter
 * (`{year}/{sale_id}/{store_serial}`), which meant two counters of the same store
 * fought over one number. Every counter now owns a register with its own serial,
 * and the invoice number is `{year}/{register_no}/{serial}`.
 *
 * The counter itself lives in `registers.current_serial`, which is local-only:
 * each side advances its own copy, nobody overwrites anybody's serial.
 *
 * The backfill gives every existing store its own register (numbered in store
 * order) so that current installations keep a continuous, unchanged numbering.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('registers')) {
            Schema::create('registers', function (Blueprint $table) {
                $table->id();
                $table->unsignedSmallInteger('register_no')->unique();
                $table->unsignedBigInteger('store_id')->nullable()->index();
                $table->string('label')->nullable();
                $table->string('prefix', 20)->nullable();
                $table->unsignedBigInteger('current_serial')->default(0);
                $table->string('status', 20)->default('active');
                $table->uuid('sync_uuid')->nullable()->unique();
                $table->timestamps();
            });
        }

        $this->backfillRegisters();
    }

    public function down(): void
    {
        Schema::dropIfExists('registers');
    }

    /**
     * One register per existing store, numbered from 1 upwards.
     */
    private function backfillRegisters(): void
    {
        $stores = DB::table('stores')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get();

        if ($stores->isEmpty()) {
            return;
        }

        $next = ((int) DB::table('registers')->max('register_no')) + 1;
        $now = now();

        foreach ($stores as $store) {
            $exists = DB::table('registers')->where('store_id', $store->id)->exists();

            if ($exists) {
                continue;
            }

            DB::table('registers')->insert([
                'register_no' => $next,
                'store_id' => $store->id,
                'label' => $store->name,
                'prefix' => $store->sale_prefix,
                // Continue where the store's own counter left off.
                'current_serial' => (int) ($store->current_sale_number ?? 0),
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $next++;
        }
    }
};
