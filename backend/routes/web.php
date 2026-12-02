<?php

use App\Models\Order;
use App\Services\BostaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('auth')->group(function () {
    Route::get('/admin/bosta/awb/{order}', function (Order $order, BostaService $bosta) {
        abort_unless(auth()->user()?->role === 'admin', 403);
        $pdf = $bosta->getAwbPdf($order);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"bosta-awb-{$order->number}.pdf\"",
        ]);
    })->name('admin.bosta.awb');

    Route::get('/admin/bosta/mass-awb', function (Request $request, BostaService $bosta) {
        abort_unless(auth()->user()?->role === 'admin', 403);
        $ids = array_filter(explode(',', (string) $request->query('ids', '')));
        $trackingNumbers = Order::whereIn('id', $ids)
            ->whereNotNull('bosta_tracking_number')
            ->pluck('bosta_tracking_number')
            ->all();

        $pdf = $bosta->getMassAwbPdf($trackingNumbers);

        return response($pdf, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="bosta-mass-awb.pdf"',
        ]);
    })->name('admin.bosta.mass-awb');
});
