<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;
use App\Traits\Userstamps;

class CashLog extends Model
{
    use HasFactory;
    use SoftDeletes;
    use Userstamps;
    use LogsActivity;

    /**
     * The cash movements of a counter get a sync id of their own.
     *
     * The cash a counter takes for a sale is not pushed: the master writes that
     * movement down itself, when it books the sale. Every other movement -
     * a cash drop, a handover - only exists on the counter until it goes up, and
     * the sync id makes sure it goes up only once.
     */
    protected static function booted(): void
    {
        static::creating(function (CashLog $log) {
            if (! $log->shift_id) {
                $shift = \App\Models\Shift::activeForUser(
                    $log->created_by ?: \Illuminate\Support\Facades\Auth::id(),
                    $log->store_id ? (int) $log->store_id : null
                );

                if ($shift) {
                    $log->shift_id = $shift->id;
                }
            }

            if (! $log->register_id) {
                // A movement that arrived from a counter without a register
                // has to stay unassigned rather than be guessed at.
                $incomingSync = \App\Helpers\Pos::isMaster() && $log->sync_id;

                if (! $incomingSync) {
                    $log->register_id = static::resolveRegisterId($log);
                }
            }

            if (! \App\Helpers\Pos::isClient() || $log->sync_id) {
                return;
            }

            if ($log->source === 'sales') {
                return;
            }

            $log->sync_id = (string) \Illuminate\Support\Str::uuid();
        });
    }

    /**
     * The register a movement belongs to when its creator did not name one.
     *
     * Sale cash logs follow the register of their sale. Every other movement
     * follows the counter/picked register of the store, falling back to the
     * store's own register.
     */
    private static function resolveRegisterId(CashLog $log): ?int
    {
        if ($log->source === 'sales' && $log->reference_id) {
            $saleId = \Illuminate\Support\Facades\DB::table('transactions')
                ->where('id', $log->reference_id)
                ->value('sales_id');

            if ($saleId) {
                $registerId = \Illuminate\Support\Facades\DB::table('sales')
                    ->where('id', $saleId)
                    ->value('register_id');

                if ($registerId) {
                    return (int) $registerId;
                }
            }
        }

        $storeId = $log->store_id ? (int) $log->store_id : null;
        $register = \App\Helpers\Pos::resolveRegister($storeId);

        return $register?->id;
    }

    public function register()
    {
        return $this->belongsTo(Register::class, 'register_id');
    }

    public function shift()
    {
        return $this->belongsTo(Shift::class, 'shift_id');
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('cash_log')
            ->logOnly([
                'transaction_date', 'transaction_type', 'contact_id', 'reference_id',
                'amount', 'source', 'description', 'store_id', 'register_id',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn(string $eventName) => "CashLog has been {$eventName}");
    }

    protected $fillable = [
        'transaction_date',
        'transaction_type',
        'contact_id',
        'reference_id',
        'amount',
        'source',
        'description',
        'store_id',
        'register_id',
        'shift_id',
        'created_by',
        // The id a counter gives the movement, so it goes up only once.
        'sync_id',
        'synced_at',
    ];
}
