<?php

namespace App\Support;

use App\Models\BookingDayOverride;
use App\Models\Setting;
use Carbon\Carbon;

class BookingSchedule
{
    /**
     * Generate slots from start/end/duration with an optional map of closed times.
     *
     * @param  array<string, bool>  $offMap
     * @return array<int, array{time: string, label: string, off: bool}>
     */
    public static function generateSlotsFromRange(string $start, string $end, int $duration = 60, array $offMap = []): array
    {
        if (!preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start) || !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end)) {
            return [];
        }

        $step = max(15, min(240, $duration ?: 60));
        $cursor = Carbon::createFromFormat('H:i', $start);
        $endTime = Carbon::createFromFormat('H:i', $end);
        $generated = [];

        while ($cursor->lte($endTime) && count($generated) < 48) {
            $t = $cursor->format('H:i');
            $generated[] = [
                'time' => $t,
                'label' => self::formatArabicTime($cursor),
                'off' => (bool) ($offMap[$t] ?? false),
            ];
            $cursor->addMinutes($step);
        }

        return $generated;
    }

    /**
     * Global default time slots.
     *
     * @return array<int, array{time: string, label: string, off: bool}>
     */
    public static function getSlots(): array
    {
        $start = Setting::get('booking_start_time');
        $end = Setting::get('booking_end_time');
        $duration = (int) Setting::get('booking_slot_duration', 60);

        $rawManualSlots = Setting::get('booking_slots');
        $hasMalformedManualSlots = false;

        if ($rawManualSlots === null) {
            $manualSlots = [];
        } elseif (is_string($rawManualSlots)) {
            $decoded = json_decode($rawManualSlots, true);
            if (is_array($decoded)) {
                $manualSlots = $decoded;
            } else {
                $manualSlots = [];
                $hasMalformedManualSlots = trim($rawManualSlots) !== '';
            }
        } elseif (is_array($rawManualSlots)) {
            $manualSlots = $rawManualSlots;
        } else {
            $manualSlots = [];
            $hasMalformedManualSlots = true;
        }

        if (is_string($start) && is_string($end)) {
            $offMap = [];
            foreach ($manualSlots as $ms) {
                if (is_array($ms) && !empty($ms['time']) && !empty($ms['off'])) {
                    $offMap[substr($ms['time'], 0, 5)] = true;
                }
            }

            $generated = self::generateSlotsFromRange($start, $end, $duration, $offMap);
            if (!empty($generated)) {
                return $generated;
            }
        }

        if ($hasMalformedManualSlots) {
            return [];
        }

        if (!empty($manualSlots)) {
            return array_values(array_filter($manualSlots, fn ($s) => is_array($s) && !empty($s['time']) && is_string($s['time'])));
        }

        return [
            ['time' => '11:00', 'label' => '11:00 ص', 'off' => false],
            ['time' => '12:00', 'label' => '12:00 م', 'off' => false],
            ['time' => '13:00', 'label' => '1:00 م', 'off' => false],
            ['time' => '14:00', 'label' => '2:00 م', 'off' => false],
            ['time' => '15:00', 'label' => '3:00 م', 'off' => false],
            ['time' => '16:00', 'label' => '4:00 م', 'off' => false],
            ['time' => '18:00', 'label' => '6:00 م', 'off' => false],
            ['time' => '19:00', 'label' => '7:00 م', 'off' => false],
            ['time' => '20:00', 'label' => '8:00 م', 'off' => false],
        ];
    }

    /**
     * Resolve effective schedule (slots, capacity, closed status, note) for a specific YYYY-MM-DD date.
     *
     * @return array{is_closed: bool, is_custom: bool, capacity: int, note: ?string, slots: array<int, array{time: string, label: string, off: bool}>}
     */
    public static function getForDate(string $dateStr, ?BookingDayOverride $preloadedOverride = null): array
    {
        $targetDate = Carbon::createFromFormat('Y-m-d', $dateStr, 'Africa/Cairo')->startOfDay();
        $override = $preloadedOverride ?? BookingDayOverride::whereDate('date', $dateStr)->first();

        $globalCapacity = max(1, (int) Setting::get('booking_capacity_per_slot', 2));
        $isClosed = $override ? (bool) $override->is_closed : $targetDate->isFriday();
        $capacity = ($override && $override->capacity_per_slot) ? max(1, (int) $override->capacity_per_slot) : $globalCapacity;

        $closedSet = [];
        if ($override && is_array($override->closed_slots)) {
            foreach ($override->closed_slots as $ct) {
                $closedSet[substr((string) $ct, 0, 5)] = true;
            }
        }

        if ($override && ($override->start_time || $override->end_time || $override->slot_duration)) {
            $start = $override->start_time ?: (string) Setting::get('booking_start_time', '11:00');
            $end = $override->end_time ?: (string) Setting::get('booking_end_time', '20:00');
            $duration = $override->slot_duration ?: (int) Setting::get('booking_slot_duration', 60);
            $slots = self::generateSlotsFromRange($start, $end, $duration, $closedSet);
            if (empty($slots)) {
                $slots = self::getSlots();
            }
        } else {
            $slots = self::getSlots();
            if (!empty($closedSet)) {
                $slots = array_map(function ($slot) use ($closedSet) {
                    $t = substr((string) ($slot['time'] ?? ''), 0, 5);
                    if (isset($closedSet[$t])) {
                        $slot['off'] = true;
                    }

                    return $slot;
                }, $slots);
            }
        }

        return [
            'is_closed' => $isClosed,
            'is_custom' => (bool) $override,
            'capacity' => $capacity,
            'note' => $override?->note,
            'slots' => $slots,
        ];
    }

    public static function formatArabicTime(Carbon $time): string
    {
        $hour = (int) $time->format('g');
        $minute = $time->format('i');
        $ampm = $time->format('A') === 'AM' ? 'ص' : 'م';

        return "{$hour}:{$minute} {$ampm}";
    }

    /**
     * @return array<string, string>
     */
    public static function getOptions(): array
    {
        $opts = [];
        foreach (self::getSlots() as $slot) {
            if (!empty($slot['time'])) {
                $opts[$slot['time']] = $slot['label'] ?? $slot['time'];
            }
        }

        return $opts;
    }
}
