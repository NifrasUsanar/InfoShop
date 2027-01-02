<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class PaymentMethod extends Model
{
    use LogsActivity;

    public const BEHAVIORS = ['cash', 'standard', 'credit', 'account'];

    protected $fillable = [
        'key',
        'name',
        'behavior',
        'requires_reference',
        'reference_label',
        'icon',
        'color',
        'is_active',
        'show_in_pos',
        'sort_order',
        'is_system',
    ];

    protected $casts = [
        'requires_reference' => 'boolean',
        'is_active' => 'boolean',
        'show_in_pos' => 'boolean',
        'sort_order' => 'integer',
        'is_system' => 'boolean',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('payment_method')
            ->logOnly([
                'key', 'name', 'behavior', 'requires_reference', 'reference_label',
                'icon', 'color', 'is_active', 'show_in_pos', 'sort_order',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $eventName) => "Payment method has been {$eventName}");
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    public function scopeOrdered($query)
    {
        return $query->orderBy('sort_order')->orderBy('id');
    }
}
