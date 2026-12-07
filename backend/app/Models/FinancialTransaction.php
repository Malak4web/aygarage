<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class FinancialTransaction extends Model
{
    use HasFactory;

    public const TYPE_INCOME = 'income';
    public const TYPE_EXPENSE = 'expense';

    public const CATEGORY_LABELS = [
        'store_order' => 'مبيعات المتجر',
        'workshop_maintenance' => 'صيانة وورشة',
        'used_bike' => 'بيع موتوسيكلات مستعملة',
        'other_income' => 'إيرادات أخرى',
        'rent' => 'إيجار المكان',
        'utilities' => 'كهرباء ومياه وإنترنت',
        'salaries' => 'رواتب وعمولات الفنيين',
        'parts_purchase' => 'شراء قطع غيار وخامات',
        'tools' => 'عدد ومعدات ورشة',
        'marketing' => 'تسويق وإعلانات',
        'other_expense' => 'مصروفات نثرية وأخرى',
    ];

    public const PAYMENT_METHOD_LABELS = [
        'cash' => 'كاش (نقدي)',
        'vodafone_cash' => 'فودافون كاش',
        'instapay' => 'إنستاباي',
        'card' => 'بطاقة بنكية',
        'bank_transfer' => 'تحويل بنكي',
        'cod' => 'الدفع عند الاستلام',
        'garage' => 'الدفع في الجراج',
    ];

    protected $fillable = [
        'reference_number',
        'type',
        'category',
        'source_type',
        'source_id',
        'amount',
        'original_amount',
        'place_share',
        'maintenance_share',
        'payment_method',
        'transaction_date',
        'description',
        'notes',
        'recorded_by',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'original_amount' => 'decimal:2',
            'place_share' => 'decimal:2',
            'maintenance_share' => 'decimal:2',
            'transaction_date' => 'date',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (FinancialTransaction $trx) {
            if (empty($trx->reference_number)) {
                $trx->reference_number = 'TRX-TMP-' . (string) Str::uuid();
            }
            if (empty($trx->transaction_date)) {
                $trx->transaction_date = now()->toDateString();
            }
        });

        static::created(function (FinancialTransaction $trx) {
            if (str_starts_with($trx->reference_number, 'TRX-TMP-')) {
                $trx->updateQuietly([
                    'reference_number' => 'TRX-' . (1000 + $trx->id),
                ]);
            }
        });
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function getCategoryLabelAttribute(): string
    {
        return self::CATEGORY_LABELS[$this->category] ?? $this->category;
    }

    public function getPaymentMethodLabelAttribute(): string
    {
        return self::PAYMENT_METHOD_LABELS[$this->payment_method] ?? $this->payment_method;
    }
}
