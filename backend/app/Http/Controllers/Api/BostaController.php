<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrderResource;
use App\Models\Order;
use App\Services\BostaService;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class BostaController extends Controller
{
    public function locations(BostaService $bosta): JsonResponse
    {
        if (! $bosta->isConfigured()) {
            return response()->json([
                'enabled' => false,
                'cities' => [],
            ]);
        }

        $cities = $bosta->getCities();
        $districts = $bosta->getAllDistricts();

        // Group districts by cityId/cityCode and capture Arabic city names from getAllDistricts
        $districtsByCity = [];
        $cityArabicNames = [];
        foreach ($districts as $d) {
            if (! is_array($d)) {
                continue;
            }
            if (isset($d['districts']) && is_array($d['districts'])) {
                $cityKey = $d['cityId'] ?? $d['_id'] ?? $d['cityCode'] ?? null;
                if ($cityKey) {
                    $districtsByCity[$cityKey] = $d['districts'];
                    $arName = $d['cityOtherName'] ?? $d['nameAr'] ?? $d['nameOther'] ?? null;
                    if (is_string($arName) && $arName !== '') {
                        $cityArabicNames[$cityKey] = $arName;
                    }
                }
                continue;
            }
            $cityKey = $d['cityId'] ?? $d['city']['_id'] ?? $d['cityCode'] ?? null;
            if ($cityKey) {
                $districtsByCity[$cityKey][] = $d;
            }
        }

        $formattedCities = array_values(array_filter(array_map(function ($city) use ($districtsByCity, $cityArabicNames) {
            if (($city['dropOffAvailability'] ?? true) === false || ($city['showAsDropOff'] ?? true) === false) {
                return null;
            }

            $id = $city['_id'] ?? $city['id'] ?? $city['cityId'] ?? null;
            $code = $city['code'] ?? $id;
            $cityDistricts = $districtsByCity[$id] ?? $districtsByCity[$code] ?? [];

            $mappedDistricts = array_values(array_filter(array_map(function ($dist) {
                $dropOff = $dist['dropOffAvailability'] ?? true;
                if ($dropOff === false) {
                    return null;
                }

                $enName = $dist['districtName'] ?? $dist['zoneName'] ?? $dist['name'] ?? '';
                $arName = $dist['districtOtherName'] ?? $dist['zoneOtherName'] ?? $dist['nameAr'] ?? $dist['nameOther'] ?? $enName;

                return [
                    'id' => $dist['districtId'] ?? $dist['zoneId'] ?? $dist['_id'] ?? null,
                    'name' => $enName,
                    'nameAr' => $arName ?: $enName,
                    'zoneName' => $dist['zoneName'] ?? $dist['zoneOtherName'] ?? '',
                ];
            }, $cityDistricts)));

            $enCity = $city['name'] ?? $city['cityName'] ?? '';
            $arCity = $city['alias'] ?? $city['nameAr'] ?? $city['nameOther'] ?? $city['cityOtherName'] ?? ($cityArabicNames[$id] ?? null) ?? $enCity;

            return [
                'id' => $id,
                'code' => $code,
                'name' => $enCity,
                'nameAr' => $arCity ?: $enCity,
                'districts' => $mappedDistricts,
            ];
        }, $cities)));

        return response()->json([
            'enabled' => true,
            'cities' => array_values($formattedCities),
        ]);
    }

    public function webhook(Request $request, BostaService $bosta): JsonResponse
    {
        $expectedSecret = $bosta->getWebhookSecret();
        if ($expectedSecret) {
            $providedSecret = (string) $request->header('X-Bosta-Secret', '');
            if (! hash_equals($expectedSecret, $providedSecret)) {
                return response()->json(['message' => 'Unauthorized'], 401);
            }
        }

        $payload = $request->all();
        $deliveryId = $payload['_id'] ?? null;
        $trackingNumber = $payload['trackingNumber'] ?? null;
        $businessRef = $payload['businessReference'] ?? null;

        $order = Order::query()
            ->when($deliveryId, fn ($q) => $q->orWhere('bosta_delivery_id', (string) $deliveryId))
            ->when($trackingNumber, fn ($q) => $q->orWhere('bosta_tracking_number', (string) $trackingNumber))
            ->when($businessRef, fn ($q) => $q->orWhere('number', (string) $businessRef))
            ->first();

        if (! $order) {
            return response()->json(['ok' => true, 'matched' => false]);
        }

        if ($trackingNumber && empty($order->bosta_tracking_number)) {
            $order->bosta_tracking_number = (string) $trackingNumber;
        }
        if ($deliveryId && empty($order->bosta_delivery_id)) {
            $order->bosta_delivery_id = (string) $deliveryId;
        }

        $bosta->applyWebhookUpdate($order, $payload);

        return response()->json(['ok' => true, 'matched' => true]);
    }

    public function trackOrder(Request $request, BostaService $bosta): JsonResponse|OrderResource
    {
        $validated = $request->validate([
            'number' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'string', 'max:30'],
        ]);

        $phone = Phone::normalize($validated['phone']);
        $number = ltrim(trim($validated['number']), '#');

        $order = Order::with(['items.product.images'])
            ->where('number', $number)
            ->where('phone', $phone)
            ->first();

        if (! $order) {
            return response()->json([
                'message' => 'لم يتم العثور على طلب مطابق لرقم الطلب ورقم الموبايل.',
            ], 404);
        }

        // Optionally refresh live tracking if Bosta is configured and not terminal
        if (
            $bosta->isConfigured()
            && ! empty($order->bosta_tracking_number)
            && ! in_array($order->status, ['delivered', 'cancelled'], true)
        ) {
            try {
                $bosta->trackDelivery($order);
                $order->refresh();
            } catch (\Throwable) {
                // Non-fatal: return last synced state
            }
        }

        return new OrderResource($order);
    }
}

