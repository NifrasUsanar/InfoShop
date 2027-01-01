<?php

namespace App\Models;

use App\Services\InvoiceNumberService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * A counter (or a store's own series) that issues invoices.
 *
 * Each register owns its own serial, so two counters can sell at the same time
 * without fighting over one number. The counter is advanced atomically through
 * `takeNextSerial()`, which locks the row for the duration of the transaction.
 */
class Register extends Model
{
    protected $fillable = [
        'register_no',
        'code',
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
        'last_seen_at' => 'datetime',
        'last_pull_at' => 'datetime',
        'last_push_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (Register $register) {
            if (trim((string) ($register->code ?? '')) === '') {
                $register->code = str_pad((string) $register->register_no, 2, '0', STR_PAD_LEFT);
            }
        });
    }

    public function store()
    {
        return $this->belongsTo(Store::class, 'store_id');
    }

    /**
     * The code the invoice number carries for this register (e.g. "C1").
     * Falls back to the zero-padded register number for old rows.
     */
    public function invoiceCode(): string
    {
        $code = trim((string) ($this->code ?? ''));

        return $code !== '' ? $code : str_pad((string) $this->register_no, 2, '0', STR_PAD_LEFT);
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
     * Move the counter past a number that was handed out elsewhere.
     *
     * A counter that pushes a sale brings its own invoice number
     * ("2026/03/0042"); the counter of this register moves past the serial
     * in it, so the number is never handed out twice.
     *
     * @param  string|null  $invoiceNumber
     */
    public function advancePast(?string $invoiceNumber): void
    {
        if (! $invoiceNumber) {
            return;
        }

        $serial = static::serialFromInvoiceNumber($invoiceNumber);

        if ($serial === null) {
            return;
        }

        $locked = static::query()
            ->where('register_no', $this->register_no)
            ->lockForUpdate()
            ->first();

        if (! $locked) {
            return;
        }

        if ((int) $locked->current_serial < $serial) {
            $locked->current_serial = $serial;
            $locked->save();
        }
    }

    /**
     * The register number an invoice number names, when its middle part is a
     * plain number (the old `{year}/{register_no}/{serial}` form).
     */
    public static function registerNoFromInvoiceNumber(?string $invoiceNumber): ?int
    {
        $parts = static::partsOfInvoiceNumber($invoiceNumber);

        if ($parts === null) {
            return null;
        }

        $middle = trim($parts[1]);

        if ($middle === '' || ! ctype_digit($middle)) {
            return null;
        }

        $registerNo = (int) $middle;

        return $registerNo > 0 ? $registerNo : null;
    }

    /**
     * The serial an invoice number carries.
     */
    public static function serialFromInvoiceNumber(?string $invoiceNumber): ?int
    {
        return InvoiceNumberService::serialFromInvoiceNumber($invoiceNumber);
    }

    /**
     * The register an invoice number names, when it is known here.
     *
     * An invoice number looks like `{year}/{code}/{serial}` - e.g.
     * `2026/C1/0042` was invoiced under the counter with code C1. Old
     * numeric numbers (`2026/03/0042`) still resolve by register number.
     */
    public static function fromInvoiceNumber(?string $invoiceNumber): ?self
    {
        $code = InvoiceNumberService::registerCodeFromInvoiceNumber($invoiceNumber);

        if ($code !== null) {
            $byCode = static::query()
                ->whereRaw('UPPER(code) = ?', [$code])
                ->first();

            if ($byCode) {
                return $byCode;
            }
        }

        $storeCode = InvoiceNumberService::storeCodeFromInvoiceNumber($invoiceNumber);

        if ($storeCode !== null) {
            $store = \App\Models\Store::query()
                ->whereRaw('UPPER(sale_prefix) = ?', [strtoupper($storeCode)])
                ->first();

            if ($store) {
                $register = static::defaultFor((int) $store->id);

                if ($register) {
                    return $register;
                }
            }
        }

        $registerNo = static::registerNoFromInvoiceNumber($invoiceNumber);

        if ($registerNo === null) {
            return null;
        }

        return static::query()->where('register_no', $registerNo)->first();
    }

    /**
     * The three parts of an invoice number, or null when it is not one.
     *
     * @return array<int, string>|null
     */
    private static function partsOfInvoiceNumber(?string $invoiceNumber): ?array
    {
        if ($invoiceNumber === null || trim($invoiceNumber) === '') {
            return null;
        }

        $parts = explode('/', trim($invoiceNumber));

        return count($parts) >= 3 ? $parts : null;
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
     * Give a counter its own register.
     *
     * A counter is a register: the master hands it a number and a `sync_uuid`,
     * and the client invoices under that number. Registering the same counter
     * again (a reinstall, a new token) finds the register it already has, so
     * the counter keeps its identity and its invoice numbering.
     *
     * @param  string|null  $syncUuid  the id the counter already knows, if any
     * @param  string|null  $code  the counter code the shop owner wants, if any
     */
    public static function createForTill(Store $store, string $label, ?string $syncUuid = null, ?string $code = null): self
    {
        $existing = static::query()
            ->where('store_id', $store->id)
            ->whereRaw('LOWER(label) = ?', [mb_strtolower($label)])
            ->orderBy('register_no')
            ->first();

        if ($existing) {
            if ($syncUuid && ! $existing->sync_uuid) {
                $existing->sync_uuid = $syncUuid;
                $existing->save();
            }

            return $existing;
        }

        $attempt = 0;

        while (true) {
            $next = ((int) static::query()->max('register_no')) + 1;

            try {
                return static::query()->create([
                    'register_no' => $next,
                    'code' => static::normaliseCode($code)
                        ?: str_pad((string) $next, 2, '0', STR_PAD_LEFT),
                    'store_id' => $store->id,
                    'label' => $label,
                    'prefix' => $store->sale_prefix,
                    'current_serial' => 0,
                    'status' => 'active',
                    'sync_uuid' => $syncUuid ?: (string) Str::uuid(),
                ]);
            } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
                // Another counter took the number in the meantime - try the next.
                if (++$attempt >= 5) {
                    throw $e;
                }
            }
        }
    }

    /**
     * Give a store its own register.
     *
     * Register numbers come from one pool, so a store added later gets the next
     * free number instead of one that clashes with a counter's number.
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
                    'code' => str_pad((string) $next, 2, '0', STR_PAD_LEFT),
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
     * The code in the one form invoices carry: trimmed and upper-case.
     */
    public static function normaliseCode(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));

        return $code !== '' ? $code : null;
    }

    /**
     * Is this the store's own register (as opposed to a counter's assigned one)?
     */
    public function isDefaultFor(?int $storeId): bool
    {
        return $this->store_id !== null
            && $storeId !== null
            && (int) $this->store_id === (int) $storeId;
    }
}
