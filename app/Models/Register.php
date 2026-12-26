<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * A till (or a store's own counter) that issues invoices.
 *
 * Each register owns its own serial, so two tills can sell at the same time
 * without fighting over one number. The counter is advanced atomically through
 * `takeNextSerial()`, which locks the row for the duration of the transaction.
 */
class Register extends Model
{
    protected $fillable = [
        'register_no',
        'store_id',
        'label',
        'prefix',
        'current_serial',
        'status',
        'sync_uuid',
    ];

    protected $casts = [
        'register_no' => 'integer',
        'store_id' => 'integer',
        'current_serial' => 'integer',
    ];

    public function store()
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    /**
     * Take the next serial for this register.
     *
     * Must be called inside a transaction: the row is locked so that two
     * concurrent sales cannot receive the same number, and the counter is
     * rolled back with the transaction if the sale fails.
     *
     * @return int the serial that was handed out
     */
    public function takeNextSerial(): int
    {
        // The lock is only held until the outermost transaction commits, so the
        // call is always wrapped in one — even when the caller has none.
        return DB::transaction(function () {
            $locked = static::query()
                ->where('register_no', $this->register_no)
                ->lockForUpdate()
                ->first();

            if (! $locked) {
                return 0;
            }

            $serial = (int) $locked->current_serial + 1;

            $locked->current_serial = $serial;
            $locked->save();

            return $serial;
        });
    }

    /**
     * The register a store's own POS falls back to.
     */
    public static function defaultFor(int $storeId): ?self
    {
        return static::query()
            ->where('store_id', $storeId)
            ->orderBy('register_no')
            ->first();
    }

    /**
     * Give a store its own register.
     *
     * Register numbers come from one pool, so a store added later gets the next
     * free number instead of one that clashes with a till's number.
     */
    public static function createForStore(Store $store): self
    {
        $existing = static::query()
            ->where('store_id', $store->id)
            ->orderBy('register_no')
            ->first();

        if ($existing) {
            return $existing;
        }

        $attempt = 0;

        while (true) {
            $next = ((int) static::query()->max('register_no')) + 1;

            try {
                return static::query()->create([
                    'register_no' => $next,
                    'store_id' => $store->id,
                    'label' => $store->name,
                    'prefix' => $store->sale_prefix,
                    'current_serial' => (int) ($store->current_sale_number ?? 0),
                    'status' => 'active',
                ]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                // Another store took the number in the meantime — try the next.
                if (++$attempt >= 5) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Is this the store's own register (as opposed to a till's assigned one)?
     */
    public function isDefaultFor(?int $storeId): bool
    {
        return $this->store_id !== null
            && $storeId !== null
            && (int) $this->store_id === (int) $storeId;
    }
}
