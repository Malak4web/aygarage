<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\WorkOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WorkOrderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        $orders = WorkOrder::query()
            ->where(function ($q) use ($user) {
                $q->where('user_id', $user->id);
                if (!empty($user->phone)) {
                    $q->orWhere('customer_phone', $user->phone);
                }
            })
            ->with(['technician', 'booking', 'items'])
            ->orderByDesc('created_at')
            ->get();

        $data = $orders->map(fn (WorkOrder $wo) => [
            'id' => $wo->id,
            'number' => $wo->number,
            'source' => $wo->source,
            'sourceLabel' => $wo->source === 'booking' ? 'حجز أونلاين' : 'زيارة مباشرة',
            'bookingNumber' => $wo->booking?->number,
            'bikeModel' => $wo->bike_model,
            'bikePlate' => $wo->bike_plate,
            'odometerIn' => $wo->odometer_in,
            'nextServiceKm' => $wo->next_service_km,
            'status' => $wo->status,
            'statusLabel' => $wo->status_label,
            'technician' => $wo->technician?->name,
            'complaint' => $wo->complaint,
            'diagnosis' => $wo->diagnosis,
            'total' => (float) $wo->total,
            'totalFormatted' => number_format((float) $wo->total) . ' ج.م',
            'paidAmount' => (float) $wo->paid_amount,
            'paymentStatus' => $wo->payment_status,
            'paymentStatusLabel' => $wo->payment_status_label,
            'items' => $wo->items->map(fn ($item) => [
                'title' => $item->title,
                'type' => $item->item_type,
                'qty' => $item->qty,
                'unitPrice' => (float) $item->unit_price,
                'lineTotal' => (float) $item->line_total,
            ])->values()->all(),
            'checkedInAt' => $wo->checked_in_at?->format('Y-m-d H:i'),
            'startedAt' => $wo->started_at?->format('Y-m-d H:i'),
            'completedAt' => $wo->completed_at?->format('Y-m-d H:i'),
            'deliveredAt' => $wo->delivered_at?->format('Y-m-d H:i'),
            'createdAt' => $wo->created_at?->format('Y-m-d H:i'),
        ]);

        return response()->json(['data' => $data]);
    }
}
