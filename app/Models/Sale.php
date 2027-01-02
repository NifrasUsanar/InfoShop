<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use App\Models\Store;
use App\Helpers\Pos;
use App\Services\InvoiceNumberService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Sale extends Model
{
    use HasFactory;
    use SoftDeletes;
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('sale')
            ->logOnly([
                'invoice_number', 'sale_type', 'store_id', 'contact_id', 'sale_date',
                'total_amount', 'discount', 'amount_received', 'profit_amount',
                'status', 'payment_status', 'note',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn(string $eventName) => "Sale has been {$eventName}");
    }

    protected $fillable = [
        'invoice_number',
        'sync_id',
        'reference_id',
        'sale_type',
        'store_id',        // Store ID
        'contact_id',     // Customer ID
        'sale_date',       // Sale date
        'total_amount',    //Net total (total after discount)
        'discount',        // Discount
        'loyalty_points_redeemed',
        'loyalty_discount',
        'loyalty_points_earned',
        'amount_received',  // Amount received
        'profit_amount',   // Profit amount
        'status',          // Sale status ['completed', 'pending', 'refunded']
        'payment_status',
        'note',        // Note
        'created_by',
        'deleted_by',
        // The counter the sale is invoiced under. The invoice number carries
        // the register number anyway; this is the same fact as a column.
        'register_id',
        'shift_id',
        'cart_snapshot',
        'sale_time',
        'public_token',
        'meta_data',
        // The replication's own bookkeeping: where the sale is on its way
        // to the master, and what the master said about it.
        'synced_at',
        'sync_state',
        'sync_error',
        'sync_attempts',
    ];

    protected $casts = [
        'meta_data' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($sale) {
            if (empty($sale->public_token)) {
                $sale->public_token = Str::random(40);
            }

            // A sale a counter made waits for the master. The sync page says so,
            // and says it again when the master refuses it.
            if (Pos::isClient() && ! empty($sale->sync_id) && empty($sale->sync_state)) {
                $sale->sync_state = 'pending';
            }
        });

        static::created(function ($sale) {
            // The counter this sale is invoiced under. A sale that was pushed
            // from a counter is found through the token of that counter; a sale rung
            // up here through the counter the cashier picked (or the store's
            // own). The number on the receipt names the register too, which is
            // the fallback when the machine cannot tell - an old counter, or a
            // token of a member of the staff.
            $register = Pos::resolveRegister($sale->store_id, Pos::registerForCurrentToken())
                ?? Register::fromInvoiceNumber($sale->invoice_number);

            if ($register) {
                $sale->register_id = $register->id;
            }

            // A counter that pushed the sale brings its own invoice number: the
            // number the customer got on the receipt is the number the books
            // carry. The counter of the register still moves on, so a later
            // sale under the same register never hands out the same number.
            if (! empty($sale->invoice_number)) {
                if ($register) {
                    $register->advancePast($sale->invoice_number);
                }

                $sale->save();

                return;
            }

            if (! $register) {
                return;
            }

            DB::transaction(function () use ($sale, $register) {
                $sale_number = $register->takeNextSerial();

                if ($sale_number < 1) {
                    return;
                }

                $store = Store::find($sale->store_id);
                $storePrefix = trim((string) ($store?->sale_prefix ?? ''));

                if ($storePrefix === '' && $sale->store_id !== null) {
                    $storePrefix = (string) $sale->store_id;
                }

                $sale->invoice_number = InvoiceNumberService::formatInvoice([
                    'sale_date' => $sale->sale_date,
                    'register' => $register->invoiceCode(),
                    'store' => $storePrefix,
                    'serial' => $sale_number,
                ]);

                // Save the updated invoice number
                $sale->save();

                // Keep the store's legacy counter in step when the sale used the
                // store's own register, so the store form keeps showing the truth.
                if ($register->isDefaultFor($sale->store_id)) {
                    Store::where('id', $sale->store_id)->increment('current_sale_number');
                }
            });
        });
    }

    // public function getUpdatedAtAttribute($value)
    // {
    //     return \Carbon\Carbon::parse($value)->format('Y-m-d'); // Adjust the format as needed
    // }

    // // Accessor for formatted created_at date
    // public function getCreatedAtAttribute($value)
    // {
    //     return \Carbon\Carbon::parse($value)->format('Y-m-d'); // Adjust the format as needed
    // }

    // // Accessor for formatted sale_date date
    // public function getSaleDateAttribute($value)
    // {
    //     return \Carbon\Carbon::parse($value)->format('Y-m-d'); // Adjust the format as needed
    // }

    public function shift()
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    // Relationship to transactions
    public function transactions()
    {
        return $this->hasMany(Transaction::class, 'sales_id');
    }

    // Relationship to sale items
    public function saleItems()
    {
        return $this->hasMany(SaleItem::class, 'sale_id');
    }

    // Applied taxes/fees, kept apart from merchandise lines.
    public function adjustments()
    {
        return $this->hasMany(SaleAdjustment::class, 'sale_id');
    }

    public function items()
    {
        return $this->hasMany(SaleItem::class, 'sale_id');
    }

    // Scope to filter sales by store_id
    public function scopeStoreId($query, $storeId)
    {
        if ($storeId !== 'All' && $storeId !== 0) {
            return $query->where('store_id', $storeId);
        }
        return $query;
    }

    
    // Scope to filter sales by start_date and end_date
    public function scopeDateFilter($query, $start_date, $end_date)
    {
        if (!empty($start_date) && !empty($end_date)) {
            return $query->whereBetween('sale_date', [$start_date, $end_date]);
        }
        return $query;
    }

    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    /**
     * The counter (a counter, or a store's own) the sale is invoiced under.
     */
    public function register()
    {
        return $this->belongsTo(Register::class, 'register_id');
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }
}
