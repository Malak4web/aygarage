<?php

namespace App\Models;

use App\Models\Concerns\HasPricingBreakdown;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Service extends Model
{
    use HasFactory;
    use HasPricingBreakdown;

    protected $fillable = [
        'code',
        'name',
        'duration_label',
        'original_price',
        'place_fee_type',
        'place_fee_value',
        'maintenance_fee_type',
        'maintenance_fee_value',
        'price',
        'price_label',
        'is_active',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'original_price' => 'decimal:2',
            'place_fee_value' => 'decimal:2',
            'maintenance_fee_value' => 'decimal:2',
            'price' => 'integer',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class);
    }
}
