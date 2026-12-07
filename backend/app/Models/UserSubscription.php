<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

class UserSubscription extends Model
{
    public const STATUS_LABELS = [
        'pending' => 'قيد المراجعة',
        'active' => 'مفعّل',
        'expired' => 'منتهي',
        'rejected' => 'مرفوض',
    ];

    protected $fillable = [
        'user_id',
        'listing_package_id',
        'price_paid',
        'payment_method',
        'payment_receipt',
        'status',
        'starts_at',
        'ends_at',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'price_paid' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saved(function (UserSubscription $sub) {
            if ($sub->status === 'active' && (float) $sub->price_paid > 0) {
                $sub->loadMissing(['user', 'package']);
                FinancialTransaction::updateOrCreate(
                    [
                        'source_type' => 'subscription',
                        'source_id' => $sub->id,
                    ],
                    [
                        'type' => FinancialTransaction::TYPE_INCOME,
                        'category' => 'other_income',
                        'amount' => round((float) $sub->price_paid, 2),
                        'original_amount' => 0,
                        'place_share' => round((float) $sub->price_paid, 2),
                        'maintenance_share' => 0,
                        'payment_method' => $sub->payment_method ?: 'vodafone_cash',
                        'transaction_date' => ($sub->starts_at ?? now())->toDateString(),
                        'description' => 'اشتراك باقة إعلانات (' . ($sub->package?->name ?? '') . ') — ' . ($sub->user?->name ?? ''),
                        'recorded_by' => Auth::id(),
                    ]
                );
            } elseif (in_array($sub->status, ['rejected', 'pending'], true)) {
                FinancialTransaction::where('source_type', 'subscription')
                    ->where('source_id', $sub->id)
                    ->delete();
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(ListingPackage::class, 'listing_package_id');
    }

    public function isActiveNow(): bool
    {
        return $this->status === 'active' && ($this->ends_at === null || $this->ends_at->isFuture());
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }
}
