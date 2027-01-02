<?php

namespace App\Models;

use App\Enums\ChargeKind;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * A configured tax or fee snapshot on a sale.
 *
 * Adjustments are not merchandise: they have no product, batch, stock or
 * cost. They are kept apart from sale_items so product reports and stock
 * movements never have to filter them out.
 */
class SaleAdjustment extends Model
{
    use HasFactory;
    use SoftDeletes;
    use LogsActivity;

    /**
     * @return array<int, string>
     */
    public static function kinds(): array
    {
        return ChargeKind::values();
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('sale_adjustment')
            ->logOnly([
                'sale_id', 'charge_id', 'parent_adjustment_id', 'kind', 'name',
                'rate_type', 'rate_value', 'base_amount', 'amount',
                'is_taxable', 'is_tax_inclusive',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->setDescriptionForEvent(fn (string $eventName) => "SaleAdjustment has been {$eventName}");
    }

    protected $fillable = [
        'sale_id',
        'charge_id',
        'parent_adjustment_id',
        'kind',
        'name',
        'description',
        'rate_type',
        'rate_value',
        'base_amount',
        'amount',
        'is_taxable',
        'is_tax_inclusive',
        'sort_order',
        'notes',
        'meta_data',
        'created_by',
    ];

    protected $casts = [
        'rate_value' => 'decimal:2',
        'base_amount' => 'decimal:2',
        'amount' => 'decimal:2',
        'is_taxable' => 'boolean',
        'is_tax_inclusive' => 'boolean',
        'sort_order' => 'integer',
        'meta_data' => 'array',
    ];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function charge()
    {
        return $this->belongsTo(Charge::class);
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_adjustment_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_adjustment_id');
    }
}
