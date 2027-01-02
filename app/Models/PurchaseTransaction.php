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

class PurchaseTransaction extends Model
{
    use HasFactory;
    use SoftDeletes;
    use Userstamps;
    use LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('purchase_transaction')
            ->logOnly([
                'store_id', 'contact_id', 'transaction_date', 'amount', 'payment_method',
                'purchase_id', 'transaction_type', 'note', 'reference',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn(string $eventName) => "PurchaseTransaction has been {$eventName}");
    }

    protected $fillable = [
        'store_id',
        'contact_id',
        'transaction_date',
        'amount',
        'payment_method',
        'purchase_id',
        'transaction_type',
        'note',
        'reference',
        'parent_id',
    ];

    // Boot method to create CashLog entry after a PurchaseTransaction is created
    protected static function booted()
    {
        static::created(function ($purchaseTransaction) {
            // After a purchase transaction is created, create a related Cash Log
            $purchaseTransaction->createCashLog();
        });
    }

    // Create CashLog entry based on PurchaseTransaction logic
    public function createCashLog()
    {
        // Cash-drawer methods create a cash movement; the behavior is
        // configurable in Payment Methods.
        if (PaymentMethodService::isCash($this->payment_method)) {
            $description = '';

            // Determine the transaction type based on the amount
            if ($this->amount < 0) {
                // If amount is negative, it's a refund (cash comes back to us), so it's 'cash_in'
                $transactionType = 'cash_in';
                $description = 'Refund';
                $amount = abs($this->amount);
            } else {
                // Normal cash payment to vendor (outflow of cash), so it's 'cash_out'
                $transactionType = 'cash_out';
                $amount = -$this->amount;
            }

            // Create the cash log entry using the values from the purchase transaction
            CashLog::create([
                'transaction_date' => $this->transaction_date,  // Use transaction_date as transaction_date
                'transaction_type' => $transactionType,  // Set the transaction type (cash_in or cash_out)
                'reference_id' => $this->id,  // Reference the purchase transaction ID
                'amount' => $amount,  // Use the amount as is (negative for purchases, positive for refund)
                'contact_id' => $this->contact_id,  // Add contact_id from purchase transaction
                'source' => 'purchases',  // Source is 'purchases'
                'description' => $description,  // Set description based on the transaction type
                'store_id' => $this->store_id,  // Store ID from purchase transaction
            ]);
        }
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
