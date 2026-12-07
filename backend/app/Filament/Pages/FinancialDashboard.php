<?php

namespace App\Filament\Pages;

use App\Filament\Resources\FinancialTransactions\FinancialTransactionResource;
use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\WorkOrder;
use App\Services\AccountingService;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

class FinancialDashboard extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static ?string $title = 'التقارير المالية والخزينة';

    protected static ?string $navigationLabel = 'التقارير والخزينة';

    protected static ?string $slug = 'accounting';

    protected string $view = 'filament.pages.financial-dashboard';

    public string $period = 'month';

    public ?string $fromDate = null;

    public ?string $toDate = null;

    public static function getNavigationGroup(): ?string
    {
        return 'الحسابات والمالية';
    }

    public static function getNavigationSort(): ?int
    {
        return 1;
    }

    public function mount(): void
    {
        $this->applyPeriod('month');
    }

    public function applyPeriod(string $period): void
    {
        $this->period = $period;
        $now = Carbon::now('Africa/Cairo');

        match ($period) {
            'today' => [
                $this->fromDate = $now->toDateString(),
                $this->toDate = $now->toDateString(),
            ],
            'week' => [
                $this->fromDate = $now->copy()->startOfWeek()->toDateString(),
                $this->toDate = $now->toDateString(),
            ],
            'month' => [
                $this->fromDate = $now->copy()->startOfMonth()->toDateString(),
                $this->toDate = $now->copy()->endOfMonth()->toDateString(),
            ],
            'last_month' => [
                $this->fromDate = $now->copy()->subMonth()->startOfMonth()->toDateString(),
                $this->toDate = $now->copy()->subMonth()->endOfMonth()->toDateString(),
            ],
            'all' => [
                $this->fromDate = null,
                $this->toDate = null,
            ],
            default => null,
        };
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newTransaction')
                ->label('تسجيل مصروف / إيراد')
                ->icon('heroicon-o-plus-circle')
                ->url(fn () => FinancialTransactionResource::getUrl('create')),
            Action::make('syncSources')
                ->label('مزامنة الطلبات وأوامر الشغل')
                ->icon('heroicon-o-arrow-path')
                ->color('gray')
                ->action(function (): void {
                    $syncedOrders = 0;
                    $syncedWorkOrders = 0;

                    Order::with('items')->chunk(100, function ($orders) use (&$syncedOrders) {
                        foreach ($orders as $order) {
                            if (AccountingService::syncOrder($order)) {
                                $syncedOrders++;
                            }
                        }
                    });

                    WorkOrder::chunk(100, function ($workOrders) use (&$syncedWorkOrders) {
                        foreach ($workOrders as $wo) {
                            if (AccountingService::syncWorkOrder($wo)) {
                                $syncedWorkOrders++;
                            }
                        }
                    });

                    Notification::make()
                        ->title("تمت المزامنة: {$syncedOrders} طلب متجر و {$syncedWorkOrders} أمر شغل")
                        ->success()
                        ->send();
                }),
        ];
    }

    public function getSummaryProperty(): array
    {
        return AccountingService::summary($this->fromDate, $this->toDate);
    }

    public function getRecentTransactionsProperty()
    {
        $query = FinancialTransaction::query()->orderByDesc('transaction_date')->orderByDesc('id');

        if ($this->fromDate) {
            $query->whereDate('transaction_date', '>=', $this->fromDate);
        }
        if ($this->toDate) {
            $query->whereDate('transaction_date', '<=', $this->toDate);
        }

        return $query->limit(12)->get();
    }

    public function getWorkOrderStatsProperty(): array
    {
        return [
            'open' => WorkOrder::whereIn('status', ['pending', 'inspecting', 'in_progress', 'waiting_parts', 'ready'])->count(),
            'delivered' => WorkOrder::where('status', 'delivered')->count(),
            'unpaid_total' => round((float) WorkOrder::where('status', '!=', 'cancelled')->where('payment_status', '!=', 'paid')->sum('total') - (float) WorkOrder::where('status', '!=', 'cancelled')->where('payment_status', '!=', 'paid')->sum('paid_amount'), 2),
        ];
    }
}
