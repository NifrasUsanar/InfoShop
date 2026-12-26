<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use App\Models\Store;
use App\Helpers\Pos;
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
        'amount_received',  // Amount received
        'profit_amount',   // Profit amount
        'status',          // Sale status ['completed', 'pending', 'refunded']
        'payment_status',
        'note',        // Note
        'created_by',
        'deleted_by',
        'cart_snapshot',
        'sale_time',
        'public_token',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($sale) {
            if (empty($sale->public_token)) {
                $sale->public_token = Str::random(40);
            }
        });

        static::created(function ($sale) {
            // Only generate invoice number if not already provided (e.g., from mobile/offline sales)
            if (! empty($sale->invoice_number)) {
                return;
            }

            // Every till invoices under its own register, so two tills never
            // fight over one number. The register's counter is local-only.
            $register = Pos::resolveRegister($sale->store_id);

            if (! $register) {
                return;
            }

            DB::transaction(function () use ($sale, $register) {
                $sale_number = $register->takeNextSerial();

                if ($sale_number < 1) {
                    return;
                }

                $year = $sale->sale_date instanceof \Carbon\Carbon
                    ? $sale->sale_date->year
                    : \Carbon\Carbon::parse($sale->sale_date)->year;

                // {year}/{register_no}/{serial} — e.g. 2026/03/0042
                $sale->invoice_number = $year.'/'
                    .str_pad($register->register_no, 2, '0', STR_PAD_LEFT)
                    .'/'
                    .str_pad($sale_number, 4, '0', STR_PAD_LEFT);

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

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }
}
