<?php

namespace App\Models;

use App\Services\AccountingService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class WorkOrder extends Model
{
    use HasFactory;

    public const STATUS_LABELS = [
        'pending' => 'في الانتظار',
        'inspecting' => 'قيد الفحص',
        'in_progress' => 'قيد التنفيذ',
        'waiting_parts' => 'بانتظار قطع غيار',
        'ready' => 'جاهز للاستلام',
        'delivered' => 'تم التسليم',
        'cancelled' => 'ملغي',
    ];

    public const STATUS_COLORS = [
        'pending' => 'gray',
        'inspecting' => 'info',
        'in_progress' => 'warning',
        'waiting_parts' => 'danger',
        'ready' => 'primary',
        'delivered' => 'success',
        'cancelled' => 'danger',
    ];

    public const PAYMENT_STATUS_LABELS = [
        'unpaid' => 'غير مدفوع',
        'partial' => 'مدفوع جزئياً',
        'paid' => 'مدفوع بالكامل',
    ];

    protected $fillable = [
        'number',
        'source',
        'booking_id',
        'user_id',
        'user_bike_id',
        'technician_id',
        'customer_name',
        'customer_phone',
        'bike_model',
        'bike_plate',
        'odometer_in',
        'next_service_km',
        'status',
        'complaint',
        'diagnosis',
        'internal_notes',
        'original_subtotal',
        'place_share_total',
        'maintenance_share_total',
        'discount',
        'total',
        'payment_status',
        'paid_amount',
        'payment_method',
        'stock_deducted',
        'checked_in_at',
        'started_at',
        'completed_at',
        'delivered_at',
    ];

    protected function casts(): array
    {
        return [
            'odometer_in' => 'integer',
            'next_service_km' => 'integer',
            'original_subtotal' => 'decimal:2',
            'place_share_total' => 'decimal:2',
            'maintenance_share_total' => 'decimal:2',
            'discount' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_amount' => 'decimal:2',
            'stock_deducted' => 'boolean',
            'checked_in_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (WorkOrder $wo) {
            if (empty($wo->number)) {
                $wo->number = 'WO-TMP-' . (string) Str::uuid();
            }
            if (empty($wo->checked_in_at)) {
                $wo->checked_in_at = now();
            }
        });

        static::created(function (WorkOrder $wo) {
            if (str_starts_with($wo->number, 'WO-TMP-')) {
                $wo->updateQuietly([
                    'number' => 'WO-' . (1000 + $wo->id),
                ]);
            }
        });

        static::saving(function (WorkOrder $wo) {
            if ($wo->isDirty('status')) {
                if (in_array($wo->status, ['inspecting', 'in_progress'], true) && !$wo->started_at) {
                    $wo->started_at = now();
                }
                if ($wo->status === 'ready' && !$wo->completed_at) {
                    $wo->completed_at = now();
                }
                if ($wo->status === 'delivered') {
                    if (!$wo->completed_at) {
                        $wo->completed_at = now();
                    }
                    if (!$wo->delivered_at) {
                        $wo->delivered_at = now();
                    }
                }
            }

            if ($wo->payment_status === 'paid' && (float) $wo->paid_amount <= 0 && (float) $wo->total > 0) {
                $wo->paid_amount = $wo->total;
            }
        });

        static::saved(function (WorkOrder $wo) {
            // 1. Deduct parts stock once when ready or delivered
            if (in_array($wo->status, ['ready', 'delivered'], true) && !$wo->stock_deducted) {
                $wo->deductPartsStock();
            }

            // 2. Restore parts stock if cancelled after deduction
            if ($wo->status === 'cancelled' && $wo->stock_deducted) {
                $wo->restorePartsStock();
            }

            // 3. Sync linked Booking status
            if ($wo->booking_id) {
                $booking = $wo->booking;
                if ($booking) {
                    if ($wo->status === 'delivered' && $booking->status !== 'done') {
                        $booking->updateQuietly(['status' => 'done']);
                    } elseif ($wo->status === 'cancelled' && $booking->status !== 'cancelled') {
                        $booking->updateQuietly(['status' => 'cancelled']);
                    }
                }
            }

            // 4. Update customer's bike ServiceRecord on delivery
            if ($wo->status === 'delivered' && $wo->user_bike_id) {
                $wo->syncServiceRecord();
            }

            // 5. Sync Accounting transaction
            AccountingService::syncWorkOrder($wo);
        });
    }

    public static function createFromBooking(Booking $booking): self
    {
        $existing = static::where('booking_id', $booking->id)->first();
        if ($existing) {
            return $existing;
        }

        $booking->loadMissing(['user', 'userBike', 'service']);

        $wo = static::create([
            'source' => 'booking',
            'booking_id' => $booking->id,
            'user_id' => $booking->user_id,
            'user_bike_id' => $booking->user_bike_id,
            'customer_name' => $booking->user?->name ?? 'عميل حجز',
            'customer_phone' => $booking->phone ?: ($booking->user?->phone ?? ''),
            'bike_model' => $booking->userBike?->model_name ?? $booking->custom_model,
            'bike_plate' => $booking->userBike?->plate,
            'odometer_in' => $booking->odometer,
            'status' => 'pending',
            'complaint' => $booking->notes ?: ($booking->service?->name ?? 'حجز صيانة من الموقع'),
            'checked_in_at' => now(),
        ]);

        if ($booking->service) {
            $breakdown = $booking->service->getPricingBreakdown(
                $booking->price_snapshot !== null ? (float) $booking->price_snapshot : null
            );

            $wo->items()->create([
                'item_type' => 'service',
                'service_id' => $booking->service->id,
                'title' => $booking->service->name,
                'qty' => 1,
                'original_unit_price' => $breakdown['original'],
                'place_share_unit' => $breakdown['place_share'],
                'maintenance_share_unit' => $breakdown['maintenance_share'],
                'unit_price' => $breakdown['final_price'],
                'line_total' => $breakdown['final_price'],
            ]);
        }

        return $wo->fresh(['items', 'technician', 'booking']);
    }

    public function recalculateTotals(): void
    {
        $items = $this->items()->get();

        $originalSum = 0.0;
        $placeSum = 0.0;
        $maintSum = 0.0;
        $grossSum = 0.0;

        foreach ($items as $item) {
            $qty = max(1, (int) $item->qty);
            $originalSum += (float) $item->original_unit_price * $qty;
            $placeSum += (float) $item->place_share_unit * $qty;
            $maintSum += (float) $item->maintenance_share_unit * $qty;
            $grossSum += (float) $item->line_total;
        }

        $discount = max(0, (float) $this->discount);
        $netTotal = max(0, round($grossSum - $discount, 2));

        $updates = [
            'original_subtotal' => round($originalSum, 2),
            'place_share_total' => round($placeSum, 2),
            'maintenance_share_total' => round($maintSum, 2),
            'total' => $netTotal,
        ];

        if ($this->payment_status === 'paid') {
            $updates['paid_amount'] = $netTotal;
        }

        $this->updateQuietly($updates);
        $this->refresh();
        AccountingService::syncWorkOrder($this);
    }

    public function deductPartsStock(): void
    {
        DB::transaction(function () {
            $items = $this->items()->where('item_type', 'part')->whereNotNull('product_id')->get();
            foreach ($items as $item) {
                $product = Product::whereKey($item->product_id)->lockForUpdate()->first();
                if ($product && $product->stock >= $item->qty) {
                    $product->decrement('stock', $item->qty);
                }
            }
            $this->updateQuietly(['stock_deducted' => true]);
        });
    }

    public function restorePartsStock(): void
    {
        DB::transaction(function () {
            $items = $this->items()->where('item_type', 'part')->whereNotNull('product_id')->get();
            foreach ($items as $item) {
                Product::whereKey($item->product_id)->lockForUpdate()->first()?->increment('stock', $item->qty);
            }
            $this->updateQuietly(['stock_deducted' => false]);
        });
    }

    public function syncServiceRecord(): void
    {
        $bike = $this->userBike;
        if (!$bike) {
            return;
        }

        $workSummary = $this->items()->pluck('title')->implode(' + ');
        if (empty($workSummary)) {
            $workSummary = $this->complaint ?: "أمر شغل #{$this->number}";
        }

        $match = $this->booking_id
            ? ['booking_id' => $this->booking_id]
            : ['user_bike_id' => $bike->id, 'date' => ($this->delivered_at ?? now())->toDateString(), 'work' => $workSummary];

        ServiceRecord::updateOrCreate($match, [
            'user_bike_id' => $bike->id,
            'booking_id' => $this->booking_id,
            'date' => ($this->delivered_at ?? now())->toDateString(),
            'odometer' => $this->odometer_in ?? $bike->odometer,
            'work' => $workSummary,
            'technician' => $this->technician?->name ?? 'فريق جراج أبو يوسف',
            'cost' => (int) round((float) $this->total),
            'notes' => $this->diagnosis,
        ]);

        $bikeUpdates = ['last_visit_at' => ($this->delivered_at ?? now())->toDateString()];
        if ($this->odometer_in && $this->odometer_in > (int) $bike->odometer) {
            $bikeUpdates['odometer'] = $this->odometer_in;
        }
        if ($this->next_service_km) {
            $bikeUpdates['next_service_km'] = $this->next_service_km;
        }
        $bike->updateQuietly($bikeUpdates);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function userBike(): BelongsTo
    {
        return $this->belongsTo(UserBike::class);
    }

    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(WorkOrderItem::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? $this->status;
    }

    public function getPaymentStatusLabelAttribute(): string
    {
        return self::PAYMENT_STATUS_LABELS[$this->payment_status] ?? $this->payment_status;
    }
}
