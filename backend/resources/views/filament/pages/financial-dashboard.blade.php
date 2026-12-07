<x-filament-panels::page>
    @php
        $summary = $this->summary;
        $recent = $this->recentTransactions;
        $woStats = $this->workOrderStats;
    @endphp

    {{-- Period Filter Bar --}}
    <div style="display:flex; flex-wrap:wrap; gap:10px; align-items:center; justify-content:space-between; background:var(--fi-body-bg, #fff); border:1px solid rgba(128,128,128,.2); border-radius:12px; padding:14px 16px;">
        <div style="display:flex; flex-wrap:wrap; gap:8px;">
            @foreach([
                'today' => 'اليوم',
                'week' => 'هذا الأسبوع',
                'month' => 'هذا الشهر',
                'last_month' => 'الشهر السابق',
                'all' => 'الكل',
            ] as $key => $label)
                <x-filament::button
                    size="sm"
                    :color="$period === $key ? 'primary' : 'gray'"
                    wire:click="applyPeriod('{{ $key }}')"
                >
                    {{ $label }}
                </x-filament::button>
            @endforeach
        </div>

        <div style="display:flex; gap:8px; align-items:center; flex-wrap:wrap; font-size:13px;">
            <label>من:</label>
            <input type="date" wire:model.live="fromDate" wire:change="$set('period', 'custom')" style="border:1px solid rgba(128,128,128,.3); border-radius:8px; padding:4px 8px; background:transparent;">
            <label>إلى:</label>
            <input type="date" wire:model.live="toDate" wire:change="$set('period', 'custom')" style="border:1px solid rgba(128,128,128,.3); border-radius:8px; padding:4px 8px; background:transparent;">
        </div>
    </div>

    {{-- Primary KPIs --}}
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(220px, 1fr)); gap:16px;">
        <div style="border:1px solid rgba(16,185,129,.35); border-radius:14px; padding:18px; background:rgba(16,185,129,.06);">
            <div style="font-size:13px; opacity:.8;">إجمالي الإيرادات</div>
            <div style="font-size:26px; font-weight:800; color:#059669; margin-top:6px;">
                {{ number_format($summary['total_income'], 0) }} ج.م
            </div>
            <div style="font-size:12px; opacity:.75; margin-top:8px;">
                متجر: {{ number_format($summary['store_income'], 0) }} · ورشة: {{ number_format($summary['workshop_income'], 0) }}
                @if($summary['other_income'] > 0)
                    · أخرى: {{ number_format($summary['other_income'], 0) }}
                @endif
            </div>
        </div>

        <div style="border:1px solid rgba(239,68,68,.35); border-radius:14px; padding:18px; background:rgba(239,68,68,.06);">
            <div style="font-size:13px; opacity:.8;">إجمالي المصروفات</div>
            <div style="font-size:26px; font-weight:800; color:#dc2626; margin-top:6px;">
                {{ number_format($summary['total_expense'], 0) }} ج.م
            </div>
            <div style="font-size:12px; opacity:.75; margin-top:8px;">
                إيجار، كهرباء، رواتب، مشتريات ونثرية
            </div>
        </div>

        <div style="border:1px solid rgba(59,130,246,.35); border-radius:14px; padding:18px; background:rgba(59,130,246,.06);">
            <div style="font-size:13px; opacity:.8;">صافي الربح / رصيد الخزينة</div>
            <div style="font-size:26px; font-weight:800; color:{{ $summary['net_profit'] >= 0 ? '#2563eb' : '#dc2626' }}; margin-top:6px;">
                {{ number_format($summary['net_profit'], 0) }} ج.م
            </div>
            <div style="font-size:12px; opacity:.75; margin-top:8px;">
                عدد الحركات المالية: {{ $summary['transactions_count'] }}
            </div>
        </div>

        <div style="border:1px solid rgba(245,158,11,.35); border-radius:14px; padding:18px; background:rgba(245,158,11,.06);">
            <div style="font-size:13px; opacity:.8;">مستحقات أوامر شغل لم تُحصّل</div>
            <div style="font-size:26px; font-weight:800; color:#d97706; margin-top:6px;">
                {{ number_format(max(0, $woStats['unpaid_total']), 0) }} ج.م
            </div>
            <div style="font-size:12px; opacity:.75; margin-top:8px;">
                أوامر مفتوحة: {{ $woStats['open'] }} · تم تسليمها: {{ $woStats['delivered'] }}
            </div>
        </div>
    </div>

    {{-- Pricing Share Distribution (Original vs Place vs Maintenance) --}}
    <div style="border:1px solid rgba(128,128,128,.2); border-radius:14px; padding:18px;">
        <h3 style="font-size:16px; font-weight:700; margin-bottom:14px;">توزيع الحصص المالية (السعر الأصلي vs نسبة المكان vs نسبة الصيانة)</h3>
        <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(200px, 1fr)); gap:14px;">
            <div style="border:1px solid rgba(128,128,128,.2); border-radius:12px; padding:14px;">
                <div style="font-size:13px; opacity:.75;">إجمالي السعر الأصلي (التكلفة)</div>
                <div style="font-size:22px; font-weight:800; margin-top:4px;">{{ number_format($summary['total_original_amount'], 0) }} ج.م</div>
            </div>
            <div style="border:1px solid rgba(139,92,246,.35); border-radius:12px; padding:14px; background:rgba(139,92,246,.06);">
                <div style="font-size:13px; opacity:.8;">إجمالي حصة المكان</div>
                <div style="font-size:22px; font-weight:800; color:#7c3aed; margin-top:4px;">{{ number_format($summary['total_place_share'], 0) }} ج.م</div>
            </div>
            <div style="border:1px solid rgba(14,165,233,.35); border-radius:12px; padding:14px; background:rgba(14,165,233,.06);">
                <div style="font-size:13px; opacity:.8;">إجمالي حصة الصيانة</div>
                <div style="font-size:22px; font-weight:800; color:#0284c7; margin-top:4px;">{{ number_format($summary['total_maintenance_share'], 0) }} ج.م</div>
            </div>
        </div>
    </div>

    {{-- Payment Methods & Expense Categories --}}
    <div style="display:grid; grid-template-columns:repeat(auto-fit, minmax(320px, 1fr)); gap:16px;">
        <div style="border:1px solid rgba(128,128,128,.2); border-radius:14px; padding:18px;">
            <h3 style="font-size:15px; font-weight:700; margin-bottom:12px;">رصيد الخزينة حسب طريقة الدفع</h3>
            @if(empty($summary['by_payment_method']))
                <p style="font-size:13px; opacity:.7;">لا توجد حركات مالية في هذه الفترة.</p>
            @else
                <table style="width:100%; font-size:13px; border-collapse:collapse;">
                    <thead>
                        <tr style="border-bottom:1px solid rgba(128,128,128,.2); text-align:right;">
                            <th style="padding:8px 4px;">الطريقة</th>
                            <th style="padding:8px 4px;">وارد</th>
                            <th style="padding:8px 4px;">منصرف</th>
                            <th style="padding:8px 4px;">الصافي</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($summary['by_payment_method'] as $row)
                            <tr style="border-bottom:1px solid rgba(128,128,128,.12);">
                                <td style="padding:8px 4px; font-weight:600;">{{ $row['label'] }}</td>
                                <td style="padding:8px 4px; color:#059669;">{{ number_format($row['income'], 0) }}</td>
                                <td style="padding:8px 4px; color:#dc2626;">{{ number_format($row['expense'], 0) }}</td>
                                <td style="padding:8px 4px; font-weight:700;">{{ number_format($row['net'], 0) }} ج.م</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>

        <div style="border:1px solid rgba(128,128,128,.2); border-radius:14px; padding:18px;">
            <h3 style="font-size:15px; font-weight:700; margin-bottom:12px;">تفصيل المصروفات حسب البند</h3>
            @if(empty($summary['expense_by_category']))
                <p style="font-size:13px; opacity:.7;">لا توجد مصروفات مسجّلة في هذه الفترة.</p>
            @else
                <table style="width:100%; font-size:13px; border-collapse:collapse;">
                    <thead>
                        <tr style="border-bottom:1px solid rgba(128,128,128,.2); text-align:right;">
                            <th style="padding:8px 4px;">البند</th>
                            <th style="padding:8px 4px;">العدد</th>
                            <th style="padding:8px 4px;">الإجمالي</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($summary['expense_by_category'] as $row)
                            <tr style="border-bottom:1px solid rgba(128,128,128,.12);">
                                <td style="padding:8px 4px; font-weight:600;">{{ $row['label'] }}</td>
                                <td style="padding:8px 4px;">{{ $row['count'] }}</td>
                                <td style="padding:8px 4px; font-weight:700; color:#dc2626;">{{ number_format($row['total'], 0) }} ج.م</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>

    {{-- Recent Transactions --}}
    <div style="border:1px solid rgba(128,128,128,.2); border-radius:14px; padding:18px;">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:12px;">
            <h3 style="font-size:15px; font-weight:700;">أحدث الحركات المالية</h3>
            <a href="{{ \App\Filament\Resources\FinancialTransactions\FinancialTransactionResource::getUrl('index') }}" style="font-size:13px; text-decoration:underline;">
                عرض دفتر الخزينة بالكامل
            </a>
        </div>
        @if($recent->isEmpty())
            <p style="font-size:13px; opacity:.7;">لا توجد حركات مالية مسجّلة حتى الآن.</p>
        @else
            <div style="overflow-x:auto;">
                <table style="width:100%; font-size:13px; border-collapse:collapse;">
                    <thead>
                        <tr style="border-bottom:1px solid rgba(128,128,128,.2); text-align:right;">
                            <th style="padding:8px 6px;">المرجع</th>
                            <th style="padding:8px 6px;">التاريخ</th>
                            <th style="padding:8px 6px;">التصنيف</th>
                            <th style="padding:8px 6px;">البيان</th>
                            <th style="padding:8px 6px;">المبلغ</th>
                            <th style="padding:8px 6px;">حصة المكان</th>
                            <th style="padding:8px 6px;">حصة الصيانة</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($recent as $trx)
                            <tr style="border-bottom:1px solid rgba(128,128,128,.12);">
                                <td style="padding:8px 6px; font-weight:600;">{{ $trx->reference_number }}</td>
                                <td style="padding:8px 6px;">{{ $trx->transaction_date?->format('Y-m-d') }}</td>
                                <td style="padding:8px 6px;">{{ $trx->category_label }}</td>
                                <td style="padding:8px 6px;">{{ $trx->description }}</td>
                                <td style="padding:8px 6px; font-weight:700; color:{{ $trx->type === 'income' ? '#059669' : '#dc2626' }};">
                                    {{ $trx->type === 'income' ? '+' : '-' }} {{ number_format((float) $trx->amount, 0) }} ج.م
                                </td>
                                <td style="padding:8px 6px;">{{ (float) $trx->place_share > 0 ? number_format((float) $trx->place_share, 0) . ' ج.م' : '—' }}</td>
                                <td style="padding:8px 6px;">{{ (float) $trx->maintenance_share > 0 ? number_format((float) $trx->maintenance_share, 0) . ' ج.م' : '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</x-filament-panels::page>
