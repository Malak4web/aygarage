<?php

namespace App\Http\Resources;

use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $timeArabic = null;
        if ($this->time) {
            try {
                $parsed = Carbon::createFromFormat('H:i', substr($this->time, 0, 5));
                if ($parsed) {
                    $hour = (int) $parsed->format('g');
                    $minute = $parsed->format('i');
                    $ampm = $parsed->format('A') === 'AM' ? 'ص' : 'م';
                    $timeArabic = "{$hour}:{$minute} {$ampm}";
                }
            } catch (\Throwable $e) {
                $timeArabic = (string) $this->time;
            }
        }

        $dateStr = null;
        $dateArabic = null;
        if ($this->date) {
            try {
                $parsedDate = Carbon::parse($this->date)->locale('ar');
                $dateStr = $parsedDate->format('Y-m-d');
                $dayName = $parsedDate->translatedFormat('l');
                $dayNum = $parsedDate->format('j');
                $monthName = $parsedDate->translatedFormat('F');
                $dateArabic = "{$dayName} {$dayNum} {$monthName}";
            } catch (\Throwable $e) {
                $dateStr = (string) $this->date;
                $dateArabic = (string) $this->date;
            }
        }

        $bikeTitle = $this->userBike
            ? ($this->userBike->model_name ?: ('Zontes ' . $this->userBike->bike_model_code)) . ' · ' . $this->userBike->year
            : ($this->custom_model ?: 'موتوسيكل');

        $statusLabels = [
            'pending' => 'جاري التأكيد',
            'confirmed' => 'مؤكد',
            'done' => 'تم',
            'cancelled' => 'ملغي',
        ];
        $statusLabel = $statusLabels[$this->status] ?? $this->status;

        $depositMethodLabels = [
            'vodafone_cash' => 'فودافون كاش',
            'instapay' => 'إنستاباي',
            'cash' => 'كاش',
        ];
        $depositStatusLabels = [
            'none' => 'بدون عربون',
            'pending' => 'قيد مراجعة الإيصال',
            'verified' => 'تم تأكيد العربون',
            'rejected' => 'مرفوض',
        ];

        $costFormatted = null;
        if ($this->price_snapshot !== null) {
            $costFormatted = $this->price_snapshot > 0 ? number_format($this->price_snapshot) . ' ج.م' : 'حسب الفحص';
        } elseif ($this->service && $this->service->price !== null) {
            $costFormatted = $this->service->price > 0 ? number_format($this->service->price) . ' ج.م' : 'حسب الفحص';
        }

        $canCancel = false;
        $cancelDisabledReason = null;
        if (in_array($this->status, ['pending', 'confirmed'], true) && $this->date && $this->time) {
            try {
                $slotDt = Carbon::createFromFormat(
                    'Y-m-d H:i',
                    Carbon::parse($this->date)->format('Y-m-d') . ' ' . substr($this->time, 0, 5),
                    'Africa/Cairo'
                );
                $nowCairo = Carbon::now('Africa/Cairo');
                $cancelBeforeHours = max(0, (int) Setting::get('booking_cancel_before_hours', 0));

                if ($slotDt->gt($nowCairo)) {
                    if ($cancelBeforeHours > 0 && $nowCairo->diffInMinutes($slotDt, false) < ($cancelBeforeHours * 60)) {
                        $canCancel = false;
                        $cancelDisabledReason = "لا يمكن الإلغاء أو الاسترداد خلال آخر {$cancelBeforeHours} ساعة قبل الموعد";
                    } else {
                        $canCancel = true;
                    }
                }
            } catch (\Throwable $e) {
                $canCancel = false;
            }
        }

        return [
            'id' => $this->number ?: (string) $this->id,
            'dbId' => $this->id,
            'number' => $this->number,
            'userId' => $this->user_id,
            'userBikeId' => $this->user_bike_id,
            'bike' => $bikeTitle,
            'customModel' => $this->custom_model,
            'odometer' => $this->odometer,
            'serviceId' => $this->service_id,
            'service' => $this->service?->name ?: 'صيانة',
            'serviceName' => $this->service?->name ?: 'صيانة',
            'serviceObj' => new ServiceResource($this->whenLoaded('service')),
            'date' => $dateArabic ?: $dateStr,
            'dateRaw' => $dateStr,
            'dateFormatted' => $dateArabic ?: $dateStr,
            'time' => $timeArabic ?: substr($this->time, 0, 5),
            'timeRaw' => substr($this->time, 0, 5),
            'timeArabic' => $timeArabic,
            'price' => $this->price_snapshot,
            'priceSnapshot' => $this->price_snapshot,
            'depositAmount' => (float) ($this->deposit_amount ?? 0),
            'depositMethod' => $this->deposit_method,
            'depositMethodLabel' => $this->deposit_method ? ($depositMethodLabels[$this->deposit_method] ?? $this->deposit_method) : null,
            'depositStatus' => $this->deposit_status ?? 'none',
            'depositStatusLabel' => $depositStatusLabels[$this->deposit_status ?? 'none'] ?? ($this->deposit_status ?? 'none'),
            'depositReceiptUrl' => $this->deposit_receipt ? asset('storage/' . ltrim($this->deposit_receipt, '/')) : null,
            'cost' => $costFormatted,
            'status' => $statusLabel,
            'rawStatus' => $this->status,
            'canCancel' => $canCancel,
            'cancelDisabledReason' => $cancelDisabledReason,
            'phone' => $this->phone,
            'notes' => $this->notes,
            'workOrder' => $this->whenLoaded('workOrder', function () {
                if (!$this->workOrder) {
                    return null;
                }
                return [
                    'id' => $this->workOrder->id,
                    'number' => $this->workOrder->number,
                    'status' => $this->workOrder->status,
                    'statusLabel' => $this->workOrder->status_label,
                    'technician' => $this->workOrder->technician?->name,
                    'diagnosis' => $this->workOrder->diagnosis,
                    'total' => (float) $this->workOrder->total,
                    'totalFormatted' => number_format((float) $this->workOrder->total) . ' ج.م',
                    'paymentStatus' => $this->workOrder->payment_status,
                    'paymentStatusLabel' => $this->workOrder->payment_status_label,
                    'items' => $this->workOrder->relationLoaded('items')
                        ? $this->workOrder->items->map(fn ($item) => [
                            'title' => $item->title,
                            'type' => $item->item_type,
                            'qty' => $item->qty,
                            'unitPrice' => (float) $item->unit_price,
                            'lineTotal' => (float) $item->line_total,
                        ])->values()->all()
                        : [],
                ];
            }),
            'createdAt' => $this->created_at ? $this->created_at->format('Y-m-d H:i:s') : null,
        ];
    }
}
