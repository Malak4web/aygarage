<?php

namespace App\Services;

use App\Models\FinancialTransaction;
use App\Models\Order;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Auth;

class AccountingService
{
    public static function syncOrder(Order $order): ?FinancialTransaction
    {
        $isPaid = $order->payment_status === 'paid' || $order->status === 'delivered';

        if ($order->status === 'cancelled' || !$isPaid) {
            FinancialTransaction::where('source_type', 'order')
                ->where('source_id', $order->id)
                ->delete();

            return null;
        }

        $order->loadMissing('items');

        $originalSum = 0.0;
        $placeSum = 0.0;
        $maintSum = 0.0;

        foreach ($order->items as $item) {
            $qty = max(1, (int) $item->qty);
            $origUnit = (float) $item->original_unit_price;
            $placeUnit = (float) $item->place_share_unit;
            $maintUnit = (float) $item->maintenance_share_unit;

            if ($origUnit <= 0 && $placeUnit <= 0 && $maintUnit <= 0) {
                $origUnit = (float) $item->unit_price;
            }

            $originalSum += $origUnit * $qty;
            $placeSum += $placeUnit * $qty;
            $maintSum += $maintUnit * $qty;
        }

        return FinancialTransaction::updateOrCreate(
            [
                'source_type' => 'order',
                'source_id' => $order->id,
            ],
            [
                'type' => FinancialTransaction::TYPE_INCOME,
                'category' => 'store_order',
                'amount' => round((float) $order->total, 2),
                'original_amount' => round($originalSum, 2),
                'place_share' => round($placeSum, 2),
                'maintenance_share' => round($maintSum, 2),
                'payment_method' => $order->payment_method ?: 'cod',
                'transaction_date' => ($order->updated_at ?? $order->created_at ?? now())->toDateString(),
                'description' => "طلب متجر #{$order->number} — {$order->name}",
                'recorded_by' => Auth::id(),
            ]
        );
    }

    public static function syncWorkOrder(WorkOrder $workOrder): ?FinancialTransaction
    {
        $collected = (float) $workOrder->paid_amount;
        if ($workOrder->payment_status === 'paid' && $collected <= 0) {
            $collected = (float) $workOrder->total;
        }

        if ($workOrder->status === 'cancelled' || $collected <= 0) {
            FinancialTransaction::where('source_type', 'work_order')
                ->where('source_id', $workOrder->id)
                ->delete();

            return null;
        }

        $total = (float) $workOrder->total;
        $ratio = $total > 0 ? min(1, $collected / $total) : 1;

        $originalAmount = round((float) $workOrder->original_subtotal * $ratio, 2);
        $placeShare = round((float) $workOrder->place_share_total * $ratio, 2);
        $maintShare = round((float) $workOrder->maintenance_share_total * $ratio, 2);

        return FinancialTransaction::updateOrCreate(
            [
                'source_type' => 'work_order',
                'source_id' => $workOrder->id,
            ],
            [
                'type' => FinancialTransaction::TYPE_INCOME,
                'category' => 'workshop_maintenance',
                'amount' => round($collected, 2),
                'original_amount' => $originalAmount,
                'place_share' => $placeShare,
                'maintenance_share' => $maintShare,
                'payment_method' => $workOrder->payment_method ?: 'cash',
                'transaction_date' => ($workOrder->delivered_at ?? $workOrder->updated_at ?? now())->toDateString(),
                'description' => "أمر شغل صيانة #{$workOrder->number} — {$workOrder->customer_name}",
                'recorded_by' => Auth::id(),
            ]
        );
    }

    public static function summary(?string $fromDate = null, ?string $toDate = null): array
    {
        $query = FinancialTransaction::query();

        if ($fromDate) {
            $query->whereDate('transaction_date', '>=', $fromDate);
        }
        if ($toDate) {
            $query->whereDate('transaction_date', '<=', $toDate);
        }

        $transactions = $query->get();

        $income = $transactions->where('type', FinancialTransaction::TYPE_INCOME);
        $expense = $transactions->where('type', FinancialTransaction::TYPE_EXPENSE);

        $totalIncome = round((float) $income->sum('amount'), 2);
        $totalExpense = round((float) $expense->sum('amount'), 2);

        $byPaymentMethod = [];
        foreach ($transactions->groupBy('payment_method') as $method => $group) {
            $in = round((float) $group->where('type', FinancialTransaction::TYPE_INCOME)->sum('amount'), 2);
            $out = round((float) $group->where('type', FinancialTransaction::TYPE_EXPENSE)->sum('amount'), 2);
            $byPaymentMethod[] = [
                'method' => $method,
                'label' => FinancialTransaction::PAYMENT_METHOD_LABELS[$method] ?? $method,
                'income' => $in,
                'expense' => $out,
                'net' => round($in - $out, 2),
            ];
        }

        $expenseByCategory = [];
        foreach ($expense->groupBy('category') as $cat => $group) {
            $expenseByCategory[] = [
                'category' => $cat,
                'label' => FinancialTransaction::CATEGORY_LABELS[$cat] ?? $cat,
                'total' => round((float) $group->sum('amount'), 2),
                'count' => $group->count(),
            ];
        }
        usort($expenseByCategory, fn ($a, $b) => $b['total'] <=> $a['total']);

        return [
            'total_income' => $totalIncome,
            'total_expense' => $totalExpense,
            'net_profit' => round($totalIncome - $totalExpense, 2),
            'store_income' => round((float) $income->where('category', 'store_order')->sum('amount'), 2),
            'workshop_income' => round((float) $income->where('category', 'workshop_maintenance')->sum('amount'), 2),
            'other_income' => round((float) $income->whereNotIn('category', ['store_order', 'workshop_maintenance'])->sum('amount'), 2),
            'total_original_amount' => round((float) $income->sum('original_amount'), 2),
            'total_place_share' => round((float) $income->sum('place_share'), 2),
            'total_maintenance_share' => round((float) $income->sum('maintenance_share'), 2),
            'transactions_count' => $transactions->count(),
            'by_payment_method' => $byPaymentMethod,
            'expense_by_category' => $expenseByCategory,
        ];
    }
}
