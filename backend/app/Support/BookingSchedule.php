<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\Carbon;

class BookingSchedule
{
    /**
     * Generate time slots dynamically from start/end/duration settings,
     * falling back to explicit booking_slots when dynamic settings aren't set.
     *
     * @return array<int, array{time: string, label: string, off: bool}>
     */
    public static function getSlots(): array
    {
        $start = Setting::get('booking_start_time');
        $end = Setting::get('booking_end_time');
        $duration = (int) Setting::get('booking_slot_duration', 60);

        // Read manual booking_slots to preserve any manually disabled ("off") slots or fallback
        $manualSlots = Setting::get('booking_slots', []);
        if (is_string($manualSlots)) {
            $manualSlots = json_decode($manualSlots, true) ?: [];
        }
        if (!is_array($manualSlots)) {
            $manualSlots = [];
        }

        if (is_string($start) && is_string($end) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end)) {
            $step = max(15, min(240, $duration ?: 60));
            $offMap = [];
            foreach ($manualSlots as $ms) {
                if (is_array($ms) && !empty($ms['time']) && !empty($ms['off'])) {
                    $offMap[substr($ms['time'], 0, 5)] = true;
                }
            }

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

            if (!empty($generated)) {
                return $generated;
            }
        }

        if (!empty($manualSlots)) {
            return $manualSlots;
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
