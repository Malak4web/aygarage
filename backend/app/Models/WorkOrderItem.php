<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WorkOrderItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'work_order_id',
        'item_type',
        'service_id',
        'product_id',
        'title',
        'qty',
        'original_unit_price',
        'place_share_unit',
        'maintenance_share_unit',
        'unit_price',
        'line_total',
    ];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'original_unit_price' => 'decimal:2',
            'place_share_unit' => 'decimal:2',
            'maintenance_share_unit' => 'decimal:2',
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (WorkOrderItem $item) {
            $qty = max(1, (int) ($item->qty ?: 1));
            $item->qty = $qty;

            // Compute unit_price from breakdown if unit_price wasn't manually overridden or if breakdown is provided
            $breakdownSum = (float) $item->original_unit_price
                + (float) $item->place_share_unit
                + (float) $item->maintenance_share_unit;

            if ($breakdownSum > 0 && ((float) $item->unit_price <= 0 || $item->isDirty(['original_unit_price', 'place_share_unit', 'maintenance_share_unit']))) {
                $item->unit_price = round($breakdownSum, 2);
            } elseif ((float) $item->unit_price > 0 && $breakdownSum <= 0) {
                $item->original_unit_price = round((float) $item->unit_price, 2);
            }

            $item->line_total = round((float) $item->unit_price * $qty, 2);
        });

        static::saved(function (WorkOrderItem $item) {
            $item->workOrder?->recalculateTotals();
        });

        static::deleted(function (WorkOrderItem $item) {
            $item->workOrder?->recalculateTotals();
        });
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
