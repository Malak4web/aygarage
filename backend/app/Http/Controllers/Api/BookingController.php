<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BookingCreateRequest;
use App\Http\Resources\BookingResource;
use App\Models\Booking;
use App\Models\Service;
use App\Models\Setting;
use App\Models\WorkOrder;
use App\Support\BookingSchedule;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BookingController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $bookings = Booking::where('user_id', $request->user()->id)
            ->with(['service', 'userBike', 'workOrder.technician', 'workOrder.items'])
            ->orderByDesc('date')
            ->orderByDesc('time')
            ->orderByDesc('id')
            ->get();

        return response()->json([
            'data' => BookingResource::collection($bookings),
        ]);
    }

    public function store(BookingCreateRequest $request): JsonResponse
    {
        $date = $request->input('date');
        $time = substr($request->input('time'), 0, 5);

        // 1. Timezone verification for Cairo
        try {
            $slotDateTime = Carbon::createFromFormat('Y-m-d H:i', "{$date} {$time}", 'Africa/Cairo');
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'وقت الحجز غير صالح',
                'errors' => ['time' => ['وقت الحجز غير صالح']],
            ], 422);
        }

        if ($slotDateTime->isPast()) {
            return response()->json([
                'message' => 'الميعاد المختار قد مضى بالفعل، يرجى اختيار موعد قادم',
                'errors' => ['time' => ['الميعاد المختار قد مضى بالفعل']],
            ], 422);
        }

        $dayConfig = BookingSchedule::getForDate($date);
        if ($dayConfig['is_closed']) {
            return response()->json([
                'message' => Carbon::parse($date)->isFriday()
                    ? 'الجراج إجازة يوم الجمعة، يرجى اختيار يوم آخر'
                    : 'هذا اليوم مغلق للحجز، يرجى اختيار يوم آخر',
                'errors' => ['date' => ['هذا اليوم مغلق للحجز']],
            ], 422);
        }

        // 2. Concurrency & capacity check inside transaction with 3 retry attempts on deadlock
        $booking = DB::transaction(function () use ($request, $date, $time, $dayConfig) {
            $capacity = (int) $dayConfig['capacity'];

            $bookedCount = Booking::whereDate('date', $date)
                ->where(function ($q) use ($time) {
                    $q->where('time', $time)
                        ->orWhere('time', 'LIKE', "{$time}%");
                })
                ->where('status', '!=', 'cancelled')
                ->lockForUpdate()
                ->count();

            if ($bookedCount >= $capacity) {
                abort(response()->json([
                    'message' => 'هذا الموعد محجوز بالكامل، يرجى اختيار موعد آخر',
                    'errors' => ['time' => ['هذا الموعد محجوز بالكامل']],
                ], 422));
            }

            // Price snapshot strictly from service in DB
            $serviceId = $request->input('service_id');
            $service = Service::where('id', $serviceId)->orWhere('code', $serviceId)->firstOrFail();
            $priceSnapshot = $service->price;

            $depositEnabled = filter_var(Setting::get('booking_deposit_enabled', false), FILTER_VALIDATE_BOOLEAN);
            $configuredDeposit = (int) Setting::get('booking_deposit_amount', 0);
            $requiresDeposit = $depositEnabled && $configuredDeposit > 0;

            $receiptPath = null;
            if ($request->hasFile('deposit_receipt')) {
                $receiptPath = $request->file('deposit_receipt')->store('booking-receipts', 'public');
            }

            $createdBooking = Booking::create([
                'user_id' => $request->user()->id,
                'user_bike_id' => $request->input('user_bike_id'),
                'custom_model' => $request->input('custom_model'),
                'odometer' => $request->input('odometer'),
                'service_id' => $service->id,
                'date' => $date,
                'time' => $time,
                'price_snapshot' => $priceSnapshot,
                'deposit_amount' => $requiresDeposit ? $configuredDeposit : 0,
                'deposit_method' => $request->input('deposit_method'),
                'deposit_receipt' => $receiptPath,
                'deposit_status' => $requiresDeposit ? 'pending' : ($receiptPath ? 'pending' : 'none'),
                'status' => 'pending',
                'phone' => $request->input('phone'),
                'notes' => $request->input('notes'),
            ]);

            WorkOrder::createFromBooking($createdBooking);

            return $createdBooking;
        }, 3);

        return (new BookingResource($booking->load(['service', 'userBike', 'workOrder.technician', 'workOrder.items'])))
            ->response()
            ->setStatusCode(201);
    }

    public function cancel(Request $request, string $number): JsonResponse
    {
        $booking = Booking::where('number', $number)
            ->orWhere('id', $number)
            ->first();

        // Ownership rule: 404 for anyone else's booking
        if (!$booking || $booking->user_id !== $request->user()->id) {
            return response()->json([
                'message' => 'الحجز غير موجود',
            ], 404);
        }

        if ($booking->status === 'cancelled') {
            return response()->json([
                'message' => 'هذا الحجز تم إلغاؤه بالفعل',
            ], 422);
        }

        if ($booking->status === 'done') {
            return response()->json([
                'message' => 'لا يمكن إلغاء حجز صيانة مكتمل',
            ], 422);
        }

        // Slot must be in the future and outside the admin cancellation cutoff window (Africa/Cairo)
        try {
            $slotDateTime = Carbon::createFromFormat(
                'Y-m-d H:i',
                $booking->date->format('Y-m-d') . ' ' . substr($booking->time, 0, 5),
                'Africa/Cairo'
            );
            $nowCairo = Carbon::now('Africa/Cairo');
            if ($slotDateTime->lte($nowCairo)) {
                return response()->json([
                    'message' => 'لا يمكن إلغاء موعد حجز في الماضي',
                ], 422);
            }

            $cancelBeforeHours = max(0, (int) Setting::get('booking_cancel_before_hours', 0));
            if ($cancelBeforeHours > 0 && $nowCairo->diffInMinutes($slotDateTime, false) < ($cancelBeforeHours * 60)) {
                return response()->json([
                    'message' => "عذراً، لا يمكن إلغاء الحجز أو استرداد العربون خلال آخر {$cancelBeforeHours} ساعة قبل الموعد",
                ], 422);
            }
        } catch (\Throwable $e) {
            return response()->json([
                'message' => 'تعذر التحقق من تاريخ الميعاد لإلغائه',
            ], 422);
        }

        $booking->update(['status' => 'cancelled']);

        if ($booking->workOrder && !in_array($booking->workOrder->status, ['delivered', 'cancelled'], true)) {
            $booking->workOrder->update(['status' => 'cancelled']);
        }

        return response()->json([
            'message' => 'تم إلغاء الحجز بنجاح',
            'data' => new BookingResource($booking->load(['service', 'userBike', 'workOrder.technician', 'workOrder.items'])),
        ]);
    }
}
