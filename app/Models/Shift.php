<?php

namespace App\Models;

use App\Helpers\Pos;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class Shift extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'user_id',
        'store_id',
        'register_id',
        'opened_at',
        'closed_at',
        'opening_float',
        'expected_cash',
        'counted_cash',
        'variance',
        'closing_note',
        'status',
        'sync_id',
        'synced_at',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'synced_at' => 'datetime',
        'opening_float' => 'float',
        'expected_cash' => 'float',
        'counted_cash' => 'float',
        'variance' => 'float',
    ];

    protected static function booted(): void
    {
        static::creating(function (Shift $shift) {
            if (empty($shift->sync_id)) {
                $shift->sync_id = (string) Str::uuid();
            }
            if ($shift->synced_at === null && ! Pos::isMaster()) {
                $shift->synced_at = null;
            }
        });

        static::updated(function (Shift $shift) {
            if (! Pos::isClient()) {
                return;
            }
            if ($shift->wasChanged(['status', 'closed_at', 'opening_float', 'expected_cash', 'counted_cash', 'variance', 'closing_note'])) {
                $shift->synced_at = null;
                $shift->saveQuietly();
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    public function register()
    {
        return $this->belongsTo(Register::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function cashLogs()
    {
        return $this->hasMany(CashLog::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /**
     * The store a shift belongs to for the current request.
     */
    public static function currentStoreId(?int $storeId = null): ?int
    {
        if ($storeId !== null) {
            return $storeId;
        }

        return Pos::storeId() ?? session('store_id') ?? Auth::user()?->store_id;
    }

    /**
     * The open shift of a user, optionally limited to the store they are
     * working in right now.
     */
    public static function activeForUser(?int $userId = null, ?int $storeId = null): ?self
    {
        $userId = $userId ?? Auth::id();

        if (! $userId) {
            return null;
        }

        $query = static::query()
            ->where('user_id', $userId)
            ->where('status', 'open');

        $resolvedStore = static::currentStoreId($storeId);

        if ($resolvedStore !== null) {
            $query->where('store_id', $resolvedStore);
        }

        return $query->latest('opened_at')->first();
    }
}
