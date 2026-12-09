<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\BostaService;
use App\Support\BookingSchedule;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;

class SettingController extends Controller
{
    public function index(BostaService $bosta): JsonResponse
    {
        $raw = Setting::pluck('value', 'key')->all();

        $deliveryDaysCount = (int) ($raw['delivery_days_count'] ?? 3);
        $deliveryEstimateDays = $raw['delivery_estimate_days'] ?? '2-4 أيام عمل';
        $returnDays = (int) ($raw['return_days'] ?? 14);

        $targetDate = Carbon::now()->addDays($deliveryDaysCount)->locale('ar');
        $dayName = $targetDate->isoFormat('dddd');
        $dayNum = $targetDate->isoFormat('D');
        $monthName = $targetDate->isoFormat('MMMM');
        $deliveryEstimate = "يوصلك {$dayName} {$dayNum} {$monthName}";

        $heroKitPrice = (int) ($raw['hero_kit_price'] ?? 5350);

        // Item 16: Dynamically format trust items from returnDays and deliveryEstimateDays
        $trustItems = $raw['trust_items'] ?? [];
        if (is_array($trustItems)) {
            foreach ($trustItems as &$item) {
                if (isset($item['icon'])) {
                    if ($item['icon'] === 'truck') {
                        $item['desc'] = "خلال {$deliveryEstimateDays}";
                    } elseif ($item['icon'] === 'ret') {
                        $item['title'] = "استرجاع خلال {$returnDays} يوم";
                    }
                }
            }
            unset($item);
        }

        $data = [
            'name' => $raw['store_name'] ?? 'جراج أبو يوسف',
            'nameEn' => $raw['store_name_en'] ?? 'Abu Yousef Garage',
            'tagline' => $raw['tagline'] ?? 'ZONTES SPECIALIST',
            'phone' => $raw['phone'] ?? '010 0000 0000',
            'whatsapp' => $raw['whatsapp'] ?? '201000000000',
            'announcement' => $raw['announcement'] ?? '',
            'deliveryFee' => (int) ($raw['delivery_fee'] ?? 60),
            'freeDeliveryThreshold' => (int) ($raw['free_delivery_threshold'] ?? 3000),
            'deliveryDaysCount' => $deliveryDaysCount,
            'deliveryEstimateDays' => $deliveryEstimateDays,
            'deliveryEstimate' => $deliveryEstimate,
            'returnDays' => $returnDays,
            'returnPolicyNote' => $raw['return_policy_note'] ?? '',
            'totalInspectedBikes' => (int) ($raw['total_inspected_bikes'] ?? 22),
            'defaultInstallmentMonthly' => (int) ($raw['default_installment_monthly'] ?? 10200),
            'heroKitPrice' => $heroKitPrice,
            'heroKitPriceFormatted' => number_format($heroKitPrice) . ' ج.م',
            'heroKitDiscount' => $raw['hero_kit_discount'] ?? '10%',
            'models' => $raw['models'] ?? [],
            'years' => $raw['years'] ?? [],
            'paymentMethods' => $raw['payment_methods'] ?? [],
            'vodafoneCashNumber' => (string) ($raw['vodafone_cash_number'] ?? ($raw['booking_vodafone_cash_number'] ?? ($raw['phone'] ?? ''))),
            'instapayAddress' => (string) ($raw['instapay_address'] ?? ($raw['booking_instapay_address'] ?? '')),
            'governorates' => $raw['governorates'] ?? [],
            'serviceFeatures' => $raw['service_features'] ?? [],
            'trustItems' => $trustItems,
            'pickupTimes' => $raw['pickup_times'] ?? 'جاهز النهارده بعد 3 العصر',
            'bookingSlots' => BookingSchedule::getSlots(),
            'bookingCapacityPerSlot' => (int) ($raw['booking_capacity_per_slot'] ?? 2),
            'bookingStartTime' => (string) ($raw['booking_start_time'] ?? '11:00'),
            'bookingEndTime' => (string) ($raw['booking_end_time'] ?? '20:00'),
            'bookingSlotDuration' => (int) ($raw['booking_slot_duration'] ?? 60),
            'bookingDaysAhead' => (int) ($raw['booking_days_ahead'] ?? 30),
            'bookingDepositEnabled' => filter_var($raw['booking_deposit_enabled'] ?? false, FILTER_VALIDATE_BOOLEAN),
            'bookingDepositAmount' => (int) ($raw['booking_deposit_amount'] ?? 0),
            'bookingVodafoneCashNumber' => (string) ($raw['booking_vodafone_cash_number'] ?? ($raw['vodafone_cash_number'] ?? ($raw['phone'] ?? ''))),
            'bookingInstapayAddress' => (string) ($raw['booking_instapay_address'] ?? ($raw['instapay_address'] ?? '')),
            'bookingCancelBeforeHours' => (int) ($raw['booking_cancel_before_hours'] ?? 2),
            'bookingRefundDisclaimer' => (string) ($raw['booking_refund_disclaimer'] ?? 'يمكن إلغاء الحجز واسترداد عربون جدية الحجز قبل الموعد بمدة لا تقل عن {hours} ساعة. في حالة الدخول في آخر {hours} ساعة قبل الموعد أو عدم الحضور لا يمكن إلغاء الحجز أو استرداد العربون.'),
            'bostaEnabled' => $bosta->isConfigured(),
        ];

        return response()->json($data);
    }
}
