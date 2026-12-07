<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\BookingSlotRequest;
use App\Models\Booking;
use App\Models\BookingDayOverride;
use App\Models\Setting;
use App\Support\BookingSchedule;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BookingSlotController extends Controller
{
    public function index(BookingSlotRequest $request): JsonResponse
    {
        $dateStr = $request->query('date') ?? $request->input('date');
        $targetDate = Carbon::createFromFormat('Y-m-d', $dateStr, 'Africa/Cairo')->startOfDay();

        $today = Carbon::today('Africa/Cairo');
        $isPastDate = $targetDate->lt($today);
        $isFriday = $targetDate->isFriday();

        $dayConfig = BookingSchedule::getForDate($dateStr);
        $slots = $dayConfig['slots'];
        $capacity = $dayConfig['capacity'];
        $isDayClosed = $dayConfig['is_closed'];

        $bookings = Booking::whereDate('date', $dateStr)
            ->where('status', '!=', 'cancelled')
            ->get(['time']);

        $counts = [];
        foreach ($bookings as $b) {
            $t = substr($b->time, 0, 5);
            $counts[$t] = ($counts[$t] ?? 0) + 1;
        }

        $nowCairo = Carbon::now('Africa/Cairo');
        $result = [];

        foreach ($slots as $slot) {
            if (!is_array($slot) || empty($slot['time'])) {
                continue;
            }
            $slotTime = substr($slot['time'], 0, 5);
            try {
                $slotDateTime = Carbon::createFromFormat('Y-m-d H:i', "{$dateStr} {$slotTime}", 'Africa/Cairo');
            } catch (\Throwable $e) {
                $slotDateTime = null;
            }

            $isPast = $isPastDate || ($targetDate->equalTo($today) && $slotDateTime && $slotDateTime->lte($nowCairo));
            $isSlotOff = !empty($slot['off']);
            $booked = $counts[$slotTime] ?? 0;
            $isFull = $booked >= $capacity;

            $available = !$isPastDate && !$isDayClosed && !$isSlotOff && !$isPast && !$isFull;

            $result[] = [
                'time' => $slotTime,
                'label' => $slot['label'] ?? $slotTime,
                'val' => $slot['label'] ?? $slotTime,
                'available' => $available,
                'off' => !$available,
                'booked' => $booked,
                'capacity' => $capacity,
            ];
        }

        return response()->json([
            'date' => $dateStr,
            'isFriday' => $isFriday,
            'isClosed' => $isDayClosed,
            'isCustom' => $dayConfig['is_custom'],
            'note' => $dayConfig['note'],
            'data' => $result,
        ]);
    }

    /**
     * Monthly calendar availability summary for modern interactive calendar UI.
     */
    public function calendar(Request $request): JsonResponse
    {
        $monthParam = (string) $request->query('month', Carbon::now('Africa/Cairo')->format('Y-m'));
        if (!preg_match('/^\d{4}-\d{2}$/', $monthParam)) {
            $monthParam = Carbon::now('Africa/Cairo')->format('Y-m');
        }

        $startOfMonth = Carbon::createFromFormat('Y-m-d', "{$monthParam}-01", 'Africa/Cairo')->startOfDay();
        $endOfMonth = $startOfMonth->copy()->endOfMonth()->startOfDay();
        $today = Carbon::today('Africa/Cairo');
        $nowCairo = Carbon::now('Africa/Cairo');
        $daysAhead = max(1, (int) Setting::get('booking_days_ahead', 30));
        $maxBookableDate = $today->copy()->addDays($daysAhead);

        $overrides = BookingDayOverride::whereBetween('date', [
            $startOfMonth->toDateString(),
            $endOfMonth->toDateString(),
        ])->get()->keyBy(fn ($o) => $o->date->format('Y-m-d'));

        $bookings = Booking::whereBetween('date', [
            $startOfMonth->toDateString(),
            $endOfMonth->toDateString(),
        ])
            ->where('status', '!=', 'cancelled')
            ->get(['date', 'time']);

        $countsByDate = [];
        foreach ($bookings as $b) {
            $d = $b->date->format('Y-m-d');
            $t = substr($b->time, 0, 5);
            $countsByDate[$d][$t] = ($countsByDate[$d][$t] ?? 0) + 1;
        }

        $days = [];
        $cursor = $startOfMonth->copy();
        while ($cursor->lte($endOfMonth)) {
            $dStr = $cursor->toDateString();
            $override = $overrides->get($dStr);
            $dayConfig = BookingSchedule::getForDate($dStr, $override);

            $isPast = $cursor->lt($today);
            $isBeyondWindow = $cursor->gt($maxBookableDate);
            $isClosed = $dayConfig['is_closed'];

            $openSlotsCount = 0;
            $remainingSpots = 0;

            if (!$isPast && !$isBeyondWindow && !$isClosed) {
                foreach ($dayConfig['slots'] as $slot) {
                    if (!empty($slot['off']) || empty($slot['time'])) {
                        continue;
                    }
                    $slotTime = substr($slot['time'], 0, 5);
                    if ($cursor->equalTo($today)) {
                        try {
                            $slotDt = Carbon::createFromFormat('Y-m-d H:i', "{$dStr} {$slotTime}", 'Africa/Cairo');
                            if ($slotDt->lte($nowCairo)) {
                                continue;
                            }
                        } catch (\Throwable $e) {
                            continue;
                        }
                    }

                    $booked = $countsByDate[$dStr][$slotTime] ?? 0;
                    $rem = max(0, $dayConfig['capacity'] - $booked);
                    if ($rem > 0) {
                        $openSlotsCount++;
                        $remainingSpots += $rem;
                    }
                }
            }

            $status = 'available';
            if ($isPast || $isBeyondWindow) {
                $status = 'disabled';
            } elseif ($isClosed) {
                $status = 'closed';
            } elseif ($openSlotsCount === 0) {
                $status = 'full';
            }

            $days[] = [
                'date' => $dStr,
                'day' => (int) $cursor->day,
                'weekday' => (int) $cursor->dayOfWeek, // 0=Sun..6=Sat
                'status' => $status,
                'availableSlots' => $openSlotsCount,
                'remainingSpots' => $remainingSpots,
                'isCustom' => $dayConfig['is_custom'],
                'note' => $dayConfig['note'],
            ];

            $cursor->addDay();
        }

        return response()->json([
            'month' => $monthParam,
            'daysAhead' => $daysAhead,
            'days' => $days,
        ]);
    }
}
