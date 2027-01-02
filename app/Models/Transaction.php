<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use App\Traits\Userstamps;
use App\Models\CashLog;
use App\Services\PaymentMethodService;

class Transaction extends Model
{
    use HasFactory;
    use SoftDeletes;
    use Userstamps;
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('transaction')
            ->logOnly([
                'sales_id', 'store_id', 'contact_id', 'transaction_date', 'amount',
                'payment_method', 'transaction_type', 'note', 'reference',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn(string $eventName) => "Transaction has been {$eventName}");
    }

    protected $fillable = [
        'sales_id',          // Unique identifier for the sale
        'store_id',         // ID of the store
        'contact_id',      // ID of the customer
        'transaction_date', // Date and time of the transaction
        'amount',           // Amount paid
        'payment_method',   // Payment method
        'transaction_type',
        'note',
        'reference',
        'parent_id',
    ];

    protected static function booted()
    {
        static::created(function ($transaction) {
            // After a transaction is created, create a related Cash Log
            $transaction->createCashLog();
        });
    }

    public function createCashLog()
    {
        // Cash-drawer methods create a cash movement; the behavior is
        // configurable in Payment Methods.
        if (PaymentMethodService::isCash($this->payment_method)) {
            $description = '';
            
            // Determine the transaction type and amount based on whether it's a refund
            if ($this->amount < 0) {
                // If amount is negative, it's a refund, so it's 'cash_out' in the CashLog
                $transactionType = 'cash_out';
                $description = 'Refund';
            } else {
                // Normal cash transaction
                $transactionType = 'cash_in';
            }

            // A sale pushed from a counter already carries its shift. Carry it
            // onto the cash movement too so the master shift report matches.
            $shiftId = \App\Models\Sale::whereKey($this->sales_id)->value('shift_id');

            // Create the cash log entry using the values from the transaction
            CashLog::create([
                'transaction_date' => $this->transaction_date,  // Use transaction_date as transaction_date
                'transaction_type' => $transactionType,  // Set the transaction type (cash_in or cash_out)
                'reference_id' => $this->id,  // Reference the transaction ID
                'amount' => $this->amount,  // Use the amount as is (negative for refunds)
                'contact_id'=>$this->contact_id,
                'source' => 'sales',  // Source is 'transactions'
                'description' => $description,  // Set description based on the transaction type
                'store_id' => $this->store_id,  // Store ID from transaction
                'shift_id' => $shiftId,
            ]);
        }
    }

    // Relationship back to sales
    public function sale()
    {
        return $this->belongsTo(Sale::class, 'sales_id');
    }

    public function scopeStoreId($query, $storeId)
    {
        if ($storeId !== 'All' && $storeId !== 0) {
            return $query->where('store_id', $storeId);
        }
        return $query;
    }

    
    public function scopeDateFilter($query, $start_date, $end_date)
    {
        if (!empty($start_date) && !empty($end_date)) {
            return $query->whereBetween('transaction_date', [$start_date, $end_date]);
        }
        return $query;
    }
}
