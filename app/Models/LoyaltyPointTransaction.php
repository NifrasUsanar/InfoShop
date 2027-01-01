<?php

namespace App\Models;

use App\Helpers\Pos;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class LoyaltyPointTransaction extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'contact_id',
        'store_id',
        'points',
        'type',
        'description',
        'expires_at',
        'reference_id',
        'sync_id',
        'synced_at',
        'created_by',
    ];

    protected $casts = [
        'points' => 'float',
        'expires_at' => 'datetime',
        'synced_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (LoyaltyPointTransaction $transaction) {
            if (empty($transaction->sync_id)) {
                $transaction->sync_id = (string) Str::uuid();
            }

            if (! Pos::isClient()) {
                $transaction->synced_at = $transaction->synced_at ?? now();
            }
        });

        static::updated(function (LoyaltyPointTransaction $transaction) {
            if (! Pos::isClient()) {
                return;
            }

            if ($transaction->wasChanged(['points', 'type', 'description', 'contact_id', 'store_id'])) {
                $transaction->synced_at = null;
                $transaction->saveQuietly();
            }
        });
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
