<x-filament-panels::page>
    @php
        $cells = $this->calendarGrid;
        $previewSlots = $this->previewSlots;
    @endphp

    <div style="display:grid; grid-template-columns:minmax(0, 1.35fr) minmax(300px, 1fr); gap:20px; align-items:start;">
        {{-- Interactive Monthly Calendar --}}
        <div style="border:1px solid rgba(128,128,128,.22); border-radius:16px; padding:18px;">
            <div style="display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:10px; margin-bottom:16px;">
                <div style="display:flex; align-items:center; gap:8px;">
                    <x-filament::button size="sm" color="gray" wire:click="previousMonth">الشهر السابق</x-filament::button>
                    <h2 style="font-size:18px; font-weight:800; margin:0 8px;">{{ $this->monthLabel }}</h2>
                    <x-filament::button size="sm" color="gray" wire:click="nextMonth">الشهر التالي</x-filament::button>
                </div>
                <div style="display:flex; gap:8px;">
                    <x-filament::button size="sm" color="gray" wire:click="goToToday">اليوم</x-filament::button>
                    <x-filament::button
                        size="sm"
                        :color="$multiSelect ? 'primary' : 'gray'"
                        wire:click="toggleMultiSelect"
                    >
                        {{ $multiSelect ? '✓ تحديد أيام متعددة (مفعّل)' : 'تحديد أيام متعددة' }}
                    </x-filament::button>
                </div>
            </div>

            {{-- Weekday headers (Sat -> Fri) --}}
            <div style="display:grid; grid-template-columns:repeat(7, 1fr); gap:6px; text-align:center; font-size:12px; font-weight:700; opacity:.7; margin-bottom:8px;">
                <div>السبت</div>
                <div>الأحد</div>
                <div>الاثنين</div>
                <div>الثلاثاء</div>
                <div>الأربعاء</div>
                <div>الخميس</div>
                <div>الجمعة</div>
            </div>

            {{-- Days Grid --}}
            <div style="display:grid; grid-template-columns:repeat(7, 1fr); gap:6px;">
                @foreach($cells as $cell)
                    @if($cell === null)
                        <div></div>
                    @else
                        @php
                            $isSelected = in_array($cell['date'], $selectedDates, true);
                            $bg = $isSelected
                                ? 'rgba(245,158,11,.18)'
                                : ($cell['isClosed'] ? 'rgba(239,68,68,.07)' : ($cell['isCustom'] ? 'rgba(59,130,246,.08)' : 'transparent'));
                            $border = $isSelected
                                ? '2px solid #d97706'
                                : ($cell['isToday'] ? '1.5px solid #2563eb' : '1px solid rgba(128,128,128,.22)');
                        @endphp
                        <button
                            type="button"
                            wire:click="selectDate('{{ $cell['date'] }}')"
                            style="border:{{ $border }}; background:{{ $bg }}; border-radius:12px; padding:8px 6px; min-height:74px; display:flex; flex-direction:column; align-items:center; justify-content:space-between; cursor:pointer; text-align:center;"
                        >
                            <div style="display:flex; justify-content:space-between; width:100%; align-items:center;">
                                <span style="font-size:14px; font-weight:800;">{{ $cell['day'] }}</span>
                                @if($cell['bookingsCount'] > 0)
                                    <span style="font-size:10px; font-weight:700; background:#2563eb; color:#fff; border-radius:999px; padding:1px 6px;">
                                        {{ $cell['bookingsCount'] }}
                                    </span>
                                @endif
                            </div>

                            <div style="font-size:10.5px; margin-top:4px;">
                                @if($cell['isClosed'])
                                    <span style="color:#dc2626; font-weight:700;">مغلق</span>
                                @elseif($cell['isCustom'])
                                    <span style="color:#2563eb; font-weight:700;">مخصص</span>
                                @else
                                    <span style="opacity:.55;">عادي</span>
                                @endif
                            </div>
                        </button>
                    @endif
                @endforeach
            </div>

            <div style="display:flex; flex-wrap:wrap; gap:14px; margin-top:14px; font-size:12px; opacity:.8;">
                <span>🟠 محدد للتعديل</span>
                <span>🔵 يوم بمواعيد مخصصة</span>
                <span>🔴 مغلق / إجازة</span>
                <span>الرقم الأزرق = عدد الحجوزات الحالية</span>
            </div>
        </div>

        {{-- Selected Day(s) Override Editor --}}
        <div style="border:1px solid rgba(128,128,128,.22); border-radius:16px; padding:18px;">
            <h3 style="font-size:16px; font-weight:800; margin:0 0 6px;">
                تخصيص المواعيد
            </h3>
            <div style="font-size:13px; opacity:.75; margin-bottom:14px;">
                @if(count($selectedDates) === 0)
                    اختر يوماً أو أكثر من الكالندر.
                @elseif(count($selectedDates) === 1)
                    اليوم المحدد: <b>{{ $selectedDates[0] }}</b>
                @else
                    تم تحديد <b>{{ count($selectedDates) }} أيام</b>: {{ implode(' ، ', array_slice($selectedDates, 0, 4)) }}{{ count($selectedDates) > 4 ? '...' : '' }}
                @endif
            </div>

            <div style="display:flex; flex-direction:column; gap:12px;">
                <label style="display:flex; align-items:center; gap:8px; cursor:pointer; font-size:14px; font-weight:700; padding:10px 12px; border:1px solid rgba(239,68,68,.35); border-radius:10px; background:rgba(239,68,68,.05);">
                    <input type="checkbox" wire:model.live="isClosed">
                    <span>إغلاق اليوم بالكامل (إجازة / غير متاح للحجز)</span>
                </label>

                @if(!$isClosed)
                    <div style="display:grid; grid-template-columns:1fr 1fr; gap:10px;">
                        <div>
                            <label style="display:block; font-size:12px; opacity:.8; margin-bottom:4px;">بداية العمل (اتركه فارغ للافتراضي)</label>
                            <input type="text" wire:model.live="startTime" placeholder="مثال: 10:00" style="width:100%; border:1px solid rgba(128,128,128,.3); border-radius:8px; padding:7px 10px; background:transparent;">
                        </div>
                        <div>
                            <label style="display:block; font-size:12px; opacity:.8; margin-bottom:4px;">نهاية العمل (اتركه فارغ للافتراضي)</label>
                            <input type="text" wire:model.live="endTime" placeholder="مثال: 22:00" style="width:100%; border:1px solid rgba(128,128,128,.3); border-radius:8px; padding:7px 10px; background:transparent;">
                        </div>
                        <div>
                            <label style="display:block; font-size:12px; opacity:.8; margin-bottom:4px;">مدة السلوت (دقيقة)</label>
                            <select wire:model.live="slotDuration" style="width:100%; border:1px solid rgba(128,128,128,.3); border-radius:8px; padding:7px 10px; background:transparent;">
                                <option value="">الافتراضي</option>
                                <option value="30">30 دقيقة</option>
                                <option value="45">45 دقيقة</option>
                                <option value="60">ساعة (60 دقيقة)</option>
                                <option value="90">ساعة ونصف (90 دقيقة)</option>
                                <option value="120">ساعتين (120 دقيقة)</option>
                            </select>
                        </div>
                        <div>
                            <label style="display:block; font-size:12px; opacity:.8; margin-bottom:4px;">سعة السلوت (عدد الأشخاص)</label>
                            <input type="number" min="1" wire:model.live="capacityPerSlot" placeholder="الافتراضي" style="width:100%; border:1px solid rgba(128,128,128,.3); border-radius:8px; padding:7px 10px; background:transparent;">
                        </div>
                    </div>

                    {{-- Clickable Slot Toggles --}}
                    <div>
                        <label style="display:block; font-size:12.5px; font-weight:700; margin-bottom:6px;">
                            اضغط على أي ساعة لغلقها أو فتحها في هذا اليوم فقط:
                        </label>
                        <div style="display:flex; flex-wrap:wrap; gap:6px;">
                            @foreach($previewSlots as $ps)
                                @php $isSlotClosed = in_array($ps['time'], $closedSlots, true); @endphp
                                <button
                                    type="button"
                                    wire:click="toggleSlotClosed('{{ $ps['time'] }}')"
                                    style="border:1px solid {{ $isSlotClosed ? '#dc2626' : '#059669' }}; background:{{ $isSlotClosed ? 'rgba(239,68,68,.12)' : 'rgba(16,185,129,.12)' }}; color:{{ $isSlotClosed ? '#dc2626' : '#059669' }}; border-radius:999px; padding:5px 11px; font-size:12px; font-weight:700; cursor:pointer; text-decoration:{{ $isSlotClosed ? 'line-through' : 'none' }};"
                                >
                                    {{ $ps['label'] }}
                                </button>
                            @endforeach
                        </div>
                    </div>
                @endif

                <div>
                    <label style="display:block; font-size:12px; opacity:.8; margin-bottom:4px;">ملاحظة تظهر للعميل في هذا اليوم (اختياري)</label>
                    <input type="text" wire:model="note" placeholder="مثال: مواعيد عمل ممتدة أو إجازة رسمية" style="width:100%; border:1px solid rgba(128,128,128,.3); border-radius:8px; padding:7px 10px; background:transparent;">
                </div>

                <div style="display:flex; gap:8px; flex-wrap:wrap; margin-top:4px;">
                    <x-filament::button wire:click="saveOverride">
                        حفظ التخصيص للأيام المحددة
                    </x-filament::button>
                    <x-filament::button color="gray" wire:click="resetOverride">
                        إرجاع للافتراضي
                    </x-filament::button>
                </div>
            </div>
        </div>
    </div>
</x-filament-panels::page>
