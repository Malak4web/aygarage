<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ListingPackage extends Model
{
    protected $fillable = [
        'name',
        'description',
        'price',
        'max_listings',
        'duration_days',
        'is_active',
        'sort',
    ];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'max_listings' => 'integer',
            'duration_days' => 'integer',
            'is_active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(UserSubscription::class);
    }

    public function getQuotaLabelAttribute(): string
    {
        if ($this->max_listings === 0) {
            return 'إعلانات غير محدودة';
        }

        return "+{$this->max_listings} إعلان إضافي";
    }
}
