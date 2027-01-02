<?php

namespace App\Models;

use App\Helpers\Pos;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class HeldCart extends Model
{
    use HasFactory;
    use SoftDeletes;

    protected $fillable = [
        'store_id',
        'register_id',
        'user_id',
        'contact_id',
        'label',
        'note',
        'items',
        'charges',
        'discount',
        'item_count',
        'total',
        'deposit',
        'status',
        'expires_at',
        'resumed_at',
        'sync_id',
        'synced_at',
    ];

    protected $casts = [
        'items' => 'array',
        'charges' => 'array',
        'discount' => 'float',
        'expires_at' => 'datetime',
        'resumed_at' => 'datetime',
        'synced_at' => 'datetime',
        'total' => 'float',
        'deposit' => 'float',
        'item_count' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(function (HeldCart $cart) {
            if (empty($cart->sync_id)) {
                $cart->sync_id = (string) Str::uuid();
            }
            if (! Pos::isClient()) {
                $cart->synced_at = $cart->synced_at ?? now();
            }
        });

        static::updated(function (HeldCart $cart) {
            if (! Pos::isClient()) {
                return;
            }
            if ($cart->wasChanged(['status', 'items', 'charges', 'discount', 'contact_id', 'label', 'note', 'total', 'deposit', 'expires_at', 'resumed_at'])) {
                $cart->synced_at = null;
                $cart->saveQuietly();
            }
        });
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function store()
    {
        return $this->belongsTo(Store::class);
    }

    public function scopeHeld($query)
    {
        return $query->where('status', 'held')
            ->where(function ($q) {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            });
    }
}
