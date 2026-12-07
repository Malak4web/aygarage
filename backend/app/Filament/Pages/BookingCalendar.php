<?php

namespace App\Filament\Pages;

use App\Models\Booking;
use App\Models\BookingDayOverride;
use App\Models\Setting;
use App\Support\BookingSchedule;
use BackedEnum;
use Carbon\Carbon;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class BookingCalendar extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static ?string $title = 'كالندر مواعيد الحجز وتخصيص الأيام';

    protected static ?string $navigationLabel = 'كالندر المواعيد';

    protected static ?string $slug = 'booking-calendar';

    protected string $view = 'filament.pages.booking-calendar';

    public string $currentMonth = '';

    public bool $multiSelect = false;

    /** @var array<int, string> */
    public array $selectedDates = [];

    // Editor state for selected day(s)
    public bool $isClosed = false;

    public string $startTime = '';

    public string $endTime = '';

    public string $slotDuration = '';

    public string $capacityPerSlot = '';

    /** @var array<int, string> */
    public array $closedSlots = [];

    public string $note = '';

    public static function getNavigationGroup(): ?string
    {
        return 'الورشة والصيانة';
    }

    public static function getNavigationSort(): ?int
    {
        return 2;
    }

    public function mount(): void
    {
        $now = Carbon::now('Africa/Cairo');
        $this->currentMonth = $now->format('Y-m');
        $todayStr = $now->toDateString();
        $this->selectedDates = [$todayStr];
        $this->loadEditorFromDate($todayStr);
    }

    public function previousMonth(): void
    {
        $dt = Carbon::createFromFormat('Y-m-d', $this->currentMonth . '-01', 'Africa/Cairo')->subMonth();
        $this->currentMonth = $dt->format('Y-m');
    }

    public function nextMonth(): void
    {
        $dt = Carbon::createFromFormat('Y-m-d', $this->currentMonth . '-01', 'Africa/Cairo')->addMonth();
        $this->currentMonth = $dt->format('Y-m');
    }

    public function goToToday(): void
    {
        $now = Carbon::now('Africa/Cairo');
        $this->currentMonth = $now->format('Y-m');
        $this->selectedDates = [$now->toDateString()];
        $this->loadEditorFromDate($now->toDateString());
    }

    public function toggleMultiSelect(): void
    {
        $this->multiSelect = !$this->multiSelect;
        if (!$this->multiSelect && count($this->selectedDates) > 1) {
            $first = $this->selectedDates[0];
            $this->selectedDates = [$first];
            $this->loadEditorFromDate($first);
        }
    }

    public function selectDate(string $dateStr): void
    {
        if ($this->multiSelect) {
            if (in_array($dateStr, $this->selectedDates, true)) {
                $this->selectedDates = array_values(array_diff($this->selectedDates, [$dateStr]));
            } else {
                $this->selectedDates[] = $dateStr;
                sort($this->selectedDates);
            }
            if (count($this->selectedDates) === 1) {
                $this->loadEditorFromDate($this->selectedDates[0]);
            }
        } else {
            $this->selectedDates = [$dateStr];
            $this->loadEditorFromDate($dateStr);
        }
    }

    public function loadEditorFromDate(string $dateStr): void
    {
        $override = BookingDayOverride::whereDate('date', $dateStr)->first();
        $dt = Carbon::createFromFormat('Y-m-d', $dateStr, 'Africa/Cairo');

        if ($override) {
            $this->isClosed = (bool) $override->is_closed;
            $this->startTime = (string) ($override->start_time ?? '');
            $this->endTime = (string) ($override->end_time ?? '');
            $this->slotDuration = $override->slot_duration ? (string) $override->slot_duration : '';
            $this->capacityPerSlot = $override->capacity_per_slot ? (string) $override->capacity_per_slot : '';
            $this->closedSlots = is_array($override->closed_slots) ? array_values($override->closed_slots) : [];
            $this->note = (string) ($override->note ?? '');
        } else {
            $this->isClosed = $dt->isFriday();
            $this->startTime = '';
            $this->endTime = '';
            $this->slotDuration = '';
            $this->capacityPerSlot = '';
            $this->closedSlots = [];
            $this->note = '';
        }
    }

    public function toggleSlotClosed(string $time): void
    {
        if (in_array($time, $this->closedSlots, true)) {
            $this->closedSlots = array_values(array_diff($this->closedSlots, [$time]));
        } else {
            $this->closedSlots[] = $time;
            sort($this->closedSlots);
        }
    }

    public function saveOverride(): void
    {
        if (empty($this->selectedDates)) {
            Notification::make()->title('اختر يوماً واحداً على الأقل من الكالندر')->warning()->send();

            return;
        }

        $start = trim($this->startTime) !== '' ? trim($this->startTime) : null;
        $end = trim($this->endTime) !== '' ? trim($this->endTime) : null;

        if (($start && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $start)) || ($end && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $end))) {
            Notification::make()->title('صيغة الوقت يجب أن تكون مثل 10:00 أو 20:00')->danger()->send();

            return;
        }

        $duration = is_numeric($this->slotDuration) && (int) $this->slotDuration >= 15 ? (int) $this->slotDuration : null;
        $capacity = is_numeric($this->capacityPerSlot) && (int) $this->capacityPerSlot >= 1 ? (int) $this->capacityPerSlot : null;

        foreach ($this->selectedDates as $dateStr) {
            BookingDayOverride::updateOrCreate(
                ['date' => $dateStr],
                [
                    'is_closed' => $this->isClosed,
                    'start_time' => $start,
                    'end_time' => $end,
                    'slot_duration' => $duration,
                    'capacity_per_slot' => $capacity,
                    'closed_slots' => array_values(array_unique($this->closedSlots)),
                    'note' => trim($this->note) !== '' ? trim($this->note) : null,
                ]
            );
        }

        $count = count($this->selectedDates);
        Notification::make()
            ->title($count === 1 ? "تم حفظ تخصيص يوم {$this->selectedDates[0]} بنجاح" : "تم حفظ التخصيص لـ {$count} أيام بنجاح")
            ->success()
            ->send();
    }

    public function resetOverride(): void
    {
        if (empty($this->selectedDates)) {
            return;
        }

        BookingDayOverride::whereIn('date', $this->selectedDates)->delete();

        if (count($this->selectedDates) === 1) {
            $this->loadEditorFromDate($this->selectedDates[0]);
        }

        Notification::make()
            ->title('تم إرجاع الأيام المحددة إلى الجدول الافتراضي')
            ->success()
            ->send();
    }

    public function getMonthLabelProperty(): string
    {
        return Carbon::createFromFormat('Y-m-d', $this->currentMonth . '-01', 'Africa/Cairo')
            ->locale('ar')
            ->translatedFormat('F Y');
    }

    public function getCalendarGridProperty(): array
    {
        $start = Carbon::createFromFormat('Y-m-d', $this->currentMonth . '-01', 'Africa/Cairo')->startOfDay();
        $end = $start->copy()->endOfMonth()->startOfDay();
        $todayStr = Carbon::today('Africa/Cairo')->toDateString();

        $overrides = BookingDayOverride::whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->get()
            ->keyBy(fn ($o) => $o->date->format('Y-m-d'));

        $bookingsCounts = Booking::whereBetween('date', [$start->toDateString(), $end->toDateString()])
            ->where('status', '!=', 'cancelled')
            ->selectRaw('DATE(date) as d, COUNT(*) as c')
            ->groupBy('d')
            ->pluck('c', 'd')
            ->all();

        // Week starts Saturday (6 -> 0, Sun 0 -> 1, Mon 1 -> 2, ..., Fri 5 -> 6)
        $leadingBlanks = ($start->dayOfWeek + 1) % 7;
        $cells = [];
        for ($i = 0; $i < $leadingBlanks; $i++) {
            $cells[] = null;
        }

        $cursor = $start->copy();
        while ($cursor->lte($end)) {
            $dStr = $cursor->toDateString();
            $override = $overrides->get($dStr);
            $isClosed = $override ? (bool) $override->is_closed : $cursor->isFriday();

            $cells[] = [
                'date' => $dStr,
                'day' => (int) $cursor->day,
                'isToday' => $dStr === $todayStr,
                'isFriday' => $cursor->isFriday(),
                'isClosed' => $isClosed,
                'isCustom' => (bool) $override,
                'bookingsCount' => (int) ($bookingsCounts[$dStr] ?? 0),
                'note' => $override?->note,
            ];
            $cursor->addDay();
        }

        return $cells;
    }

    public function getPreviewSlotsProperty(): array
    {
        $start = trim($this->startTime) !== '' ? trim($this->startTime) : (string) Setting::get('booking_start_time', '11:00');
        $end = trim($this->endTime) !== '' ? trim($this->endTime) : (string) Setting::get('booking_end_time', '20:00');
        $duration = is_numeric($this->slotDuration) && (int) $this->slotDuration >= 15
            ? (int) $this->slotDuration
            : (int) Setting::get('booking_slot_duration', 60);

        $slots = BookingSchedule::generateSlotsFromRange($start, $end, $duration);
        if (empty($slots)) {
            $slots = BookingSchedule::getSlots();
        }

        return $slots;
    }
}
