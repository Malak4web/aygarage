<?php

namespace App\Services;

use App\Models\Order;
use App\Models\Setting;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class BostaService
{
    public const EGYPT_COUNTRY_ID = '60e4482c7cb7d4bc4849c4d5';
    public const CACHE_KEY_CITIES = 'bosta_cities_v1';
    public const CACHE_KEY_DISTRICTS = 'bosta_districts_v1';

    public function isEnabled(): bool
    {
        $val = Setting::get('bosta_enabled', config('services.bosta.enabled', false));
        return filter_var($val, FILTER_VALIDATE_BOOLEAN);
    }

    public function isAutoDispatchEnabled(): bool
    {
        return $this->isEnabled()
            && filter_var(Setting::get('bosta_auto_dispatch', false), FILTER_VALIDATE_BOOLEAN);
    }

    public function getApiKey(): ?string
    {
        $key = Setting::get('bosta_api_key');
        if (is_string($key) && trim($key) !== '') {
            return trim($key);
        }

        $envKey = config('services.bosta.api_key');
        return is_string($envKey) && trim($envKey) !== '' ? trim($envKey) : null;
    }

    public function getWebhookSecret(): ?string
    {
        $secret = Setting::get('bosta_webhook_secret');
        if (is_string($secret) && trim($secret) !== '') {
            return trim($secret);
        }

        $envSecret = config('services.bosta.webhook_secret');
        return is_string($envSecret) && trim($envSecret) !== '' ? trim($envSecret) : null;
    }

    public function isConfigured(): bool
    {
        return $this->isEnabled() && ! empty($this->getApiKey());
    }

    public function baseUrl(): string
    {
        $env = Setting::get('bosta_env', config('services.bosta.env', 'production'));
        return $env === 'staging'
            ? 'https://stg-app.bosta.co/api/v2'
            : 'https://app.bosta.co/api/v2';
    }

    protected function client(): PendingRequest
    {
        $apiKey = $this->getApiKey();
        if (! $apiKey) {
            throw new RuntimeException('مفتاح بوسطة (API Key) غير مضبوط في الإعدادات.');
        }

        return Http::baseUrl($this->baseUrl())
            ->withHeaders([
                'Authorization' => $apiKey,
                'Accept' => 'application/json',
            ])
            ->timeout(20);
    }

    /**
     * Fetch Egypt cities from Bosta (cached 24 hours).
     */
    public function getCities(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            Cache::forget(self::CACHE_KEY_CITIES);
        }

        return Cache::remember(self::CACHE_KEY_CITIES, now()->addHours(24), function () {
            if (! $this->getApiKey()) {
                return [];
            }

            $response = $this->client()->get('/cities', [
                'countryId' => self::EGYPT_COUNTRY_ID,
            ]);

            if ($response->failed()) {
                Log::warning('Bosta getCities failed', ['status' => $response->status(), 'body' => $response->body()]);
                return [];
            }

            $data = $response->json('data.list') ?? $response->json('data') ?? $response->json();
            return is_array($data) ? $data : [];
        });
    }

    /**
     * Fetch all Egypt districts grouped or flat (cached 24 hours).
     */
    public function getAllDistricts(bool $forceRefresh = false): array
    {
        if ($forceRefresh) {
            Cache::forget(self::CACHE_KEY_DISTRICTS);
        }

        return Cache::remember(self::CACHE_KEY_DISTRICTS, now()->addHours(24), function () {
            if (! $this->getApiKey()) {
                return [];
            }

            $response = $this->client()->get('/cities/getAllDistricts', [
                'countryId' => self::EGYPT_COUNTRY_ID,
            ]);

            if ($response->failed()) {
                Log::warning('Bosta getAllDistricts failed', ['status' => $response->status(), 'body' => $response->body()]);
                return [];
            }

            $data = $response->json('data') ?? $response->json();
            return is_array($data) ? $data : [];
        });
    }

    /**
     * Fetch districts for a single Bosta cityId (cached 24 hours).
     */
    public function getDistrictsForCity(string $cityId, bool $forceRefresh = false): array
    {
        $cacheKey = "bosta_city_districts_{$cityId}_v1";
        if ($forceRefresh) {
            Cache::forget($cacheKey);
        }

        return Cache::remember($cacheKey, now()->addHours(24), function () use ($cityId) {
            if (! $this->getApiKey()) {
                return [];
            }

            $response = $this->client()->get("/cities/{$cityId}/districts");
            if ($response->failed()) {
                return [];
            }

            $data = $response->json('data') ?? $response->json();
            return is_array($data) ? $data : [];
        });
    }

    /**
     * Force-refresh cities and districts cache.
     */
    public function syncLocations(): array
    {
        $cities = $this->getCities(true);
        $districts = $this->getAllDistricts(true);

        return [
            'cities_count' => count($cities),
            'districts_count' => count($districts),
        ];
    }

    protected function normalizeArabic(string $text): string
    {
        $text = mb_strtolower(trim($text));
        return str_replace(['أ', 'إ', 'آ', 'ة', 'ى'], ['ا', 'ا', 'ا', 'ه', 'ي'], $text);
    }

    /**
     * Resolve Bosta city code (e.g., EG-01) from an Arabic or English governorate name.
     */
    public function resolveCityCode(?string $governorateName): ?string
    {
        if (! $governorateName) {
            return null;
        }

        $needle = $this->normalizeArabic($governorateName);
        $cities = $this->getCities();

        foreach ($cities as $city) {
            $name = $this->normalizeArabic((string) ($city['name'] ?? $city['cityName'] ?? ''));
            $nameAr = $this->normalizeArabic((string) ($city['nameAr'] ?? $city['nameOther'] ?? $city['cityOtherName'] ?? ''));
            if ($needle === $name || $needle === $nameAr || ($nameAr !== '' && str_contains($nameAr, $needle)) || ($name !== '' && str_contains($name, $needle))) {
                return $city['code'] ?? $city['_id'] ?? null;
            }
        }

        $fallbackMap = [
            'القاهرة' => 'EG-01',
            'الجيزة' => 'EG-02',
            'الإسكندرية' => 'EG-03',
            'الاسكندرية' => 'EG-03',
            'الدقهلية' => 'EG-04',
            'الشرقية' => 'EG-05',
            'المنوفية' => 'EG-06',
            'القليوبية' => 'EG-07',
            'البحيرة' => 'EG-08',
            'الغربية' => 'EG-09',
            'بورسعيد' => 'EG-10',
            'دمياط' => 'EG-11',
            'الإسماعيلية' => 'EG-12',
            'الاسماعيلية' => 'EG-12',
            'السويس' => 'EG-13',
            'كفر الشيخ' => 'EG-14',
            'الفيوم' => 'EG-15',
            'بني سويف' => 'EG-16',
            'المنيا' => 'EG-17',
            'أسيوط' => 'EG-18',
            'اسيوط' => 'EG-18',
            'سوهاج' => 'EG-19',
            'قنا' => 'EG-20',
            'أسوان' => 'EG-21',
            'اسوان' => 'EG-21',
            'الأقصر' => 'EG-22',
            'الاقصر' => 'EG-22',
            'البحر الأحمر' => 'EG-23',
            'البحر الاحمر' => 'EG-23',
            'الوادي الجديد' => 'EG-24',
            'مطروح' => 'EG-25',
            'شمال سيناء' => 'EG-26',
            'جنوب سيناء' => 'EG-27',
        ];

        return $fallbackMap[$governorateName] ?? null;
    }

    /**
     * Create a Bosta delivery for the given order.
     */
    public function createDelivery(Order $order, array $overrides = []): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('تكامل بوسطة غير مفعل أو مفتاح API غير موجود.');
        }

        if ($order->delivery_method !== 'home') {
            throw new RuntimeException('هذا الطلب للاستلام من الجراج وليس للتوصيل.');
        }

        if (! empty($order->bosta_delivery_id) && ($order->bosta_state ?? '') !== 'Terminated') {
            throw new RuntimeException("تم إرسال هذا الطلب لبوسطة بالفعل (رقم التتبع: {$order->bosta_tracking_number}).");
        }

        $order->loadMissing('items');

        $nameParts = preg_split('/\s+/', trim((string) $order->name), 2);
        $firstName = $nameParts[0] ?: 'Customer';
        $lastName = $nameParts[1] ?? $firstName;

        $cityCode = $overrides['city'] ?? $order->bosta_city_id ?: $this->resolveCityCode($order->governorate);
        if (! $cityCode) {
            throw new RuntimeException("تعذر تحديد كود المدينة في بوسطة للمحافظة: {$order->governorate}");
        }

        $dropOffAddress = [
            'city' => $cityCode,
            'firstLine' => $overrides['firstLine'] ?? $order->street ?? 'العنوان غير محدد',
        ];

        $districtId = $overrides['districtId'] ?? $order->bosta_district_id;
        if (! empty($districtId)) {
            $dropOffAddress['districtId'] = $districtId;
        }
        $zoneName = $overrides['zone'] ?? $order->area;
        if (! empty($zoneName)) {
            $dropOffAddress['zone'] = $zoneName;
        }

        $itemsCount = max(1, (int) $order->items->sum('qty'));
        $description = $order->items
            ->map(fn ($item) => "{$item->name_snapshot} × {$item->qty}")
            ->implode(' | ');

        $packageType = $overrides['packageType'] ?? Setting::get('bosta_default_package_type', 'SMALL') ?: 'SMALL';

        $payload = [
            'type' => 10,
            'cod' => $order->payment_method === 'cod' ? (int) $order->total : 0,
            'businessReference' => (string) $order->number,
            'notes' => $overrides['notes'] ?? "طلب #{$order->number} - جراج أبو يوسف",
            'receiver' => [
                'firstName' => $firstName,
                'lastName' => $lastName,
                'phone' => (string) $order->phone,
            ],
            'dropOffAddress' => $dropOffAddress,
            'specs' => [
                'packageType' => $packageType,
                'packageDetails' => [
                    'itemsCount' => $itemsCount,
                    'description' => mb_substr($description ?: 'قطع غيار موتوسيكلات', 0, 200),
                ],
            ],
            'webhookUrl' => url('/api/webhooks/bosta'),
        ];

        if ($secret = $this->getWebhookSecret()) {
            $payload['webhookCustomHeaders'] = [
                'X-Bosta-Secret' => $secret,
            ];
        }

        $pickupCity = Setting::get('bosta_pickup_city_id');
        $pickupAddress = Setting::get('bosta_pickup_address');
        if (! empty($pickupCity) && ! empty($pickupAddress)) {
            $payload['pickupAddress'] = array_filter([
                'city' => $pickupCity,
                'districtId' => Setting::get('bosta_pickup_district_id'),
                'zone' => Setting::get('bosta_pickup_zone'),
                'firstLine' => $pickupAddress,
            ]);
        }

        $response = $this->client()->post('/deliveries?apiVersion=1', $payload);

        if ($response->failed()) {
            $errMsg = $response->json('message') ?? $response->body();
            $order->update([
                'bosta_error' => is_string($errMsg) ? $errMsg : json_encode($errMsg, JSON_UNESCAPED_UNICODE),
            ]);
            throw new RuntimeException('فشل إرسال الشحنة لبوسطة: ' . (is_string($errMsg) ? $errMsg : 'خطأ غير معروف'));
        }

        $data = $response->json('data') ?? $response->json();
        $deliveryId = $data['_id'] ?? $data['id'] ?? null;
        $trackingNumber = $data['trackingNumber'] ?? null;
        $state = $data['state']['value'] ?? $data['state'] ?? 'Pickup requested';

        $order->update([
            'bosta_delivery_id' => $deliveryId,
            'bosta_tracking_number' => $trackingNumber,
            'bosta_state' => is_string($state) ? $state : 'Pickup requested',
            'bosta_city_id' => $cityCode,
            'bosta_district_id' => $districtId,
            'bosta_error' => null,
            'bosta_synced_at' => now(),
            'status' => in_array($order->status, ['new', 'preparing'], true) ? 'shipped' : $order->status,
        ]);

        return is_array($data) ? $data : [];
    }

    /**
     * Terminate / cancel a Bosta delivery before pickup.
     */
    public function terminateDelivery(Order $order): void
    {
        if (empty($order->bosta_delivery_id)) {
            throw new RuntimeException('لا توجد شحنة بوسطة مرتبطة بهذا الطلب.');
        }

        $response = $this->client()->delete("/deliveries/business/{$order->bosta_delivery_id}/terminate");

        if ($response->failed()) {
            $errMsg = $response->json('message') ?? $response->body();
            throw new RuntimeException('فشل إلغاء الشحنة في بوسطة: ' . (is_string($errMsg) ? $errMsg : 'خطأ غير معروف'));
        }

        $order->update([
            'bosta_state' => 'Terminated',
            'bosta_error' => null,
            'bosta_synced_at' => now(),
        ]);
    }

    /**
     * Fetch single AWB PDF binary for an order.
     */
    public function getAwbPdf(Order $order): string
    {
        if (empty($order->bosta_delivery_id)) {
            throw new RuntimeException('لا توجد شحنة بوسطة لهذا الطلب لطباعة البوليصة.');
        }

        $response = $this->client()
            ->withHeaders(['Accept' => 'application/pdf, application/json'])
            ->get("/deliveries/awb/{$order->bosta_delivery_id}");

        if ($response->failed()) {
            throw new RuntimeException('تعذر تحميل بوليصة الشحن من بوسطة.');
        }

        return $this->extractPdfBinary($response->body(), $response->header('Content-Type'));
    }

    /**
     * Fetch combined Mass AWB PDF binary for multiple tracking numbers.
     */
    public function getMassAwbPdf(array $trackingNumbers): string
    {
        $numbers = array_values(array_filter(array_map('trim', $trackingNumbers)));
        if (empty($numbers)) {
            throw new RuntimeException('لا توجد أرقام تتبع صالحة للطباعة.');
        }

        $response = $this->client()
            ->withHeaders(['Accept' => 'application/pdf, application/json'])
            ->get('/deliveries/mass-awb', [
                'trackingNumbers' => implode(',', $numbers),
            ]);

        if ($response->failed()) {
            throw new RuntimeException('تعذر تحميل البوليصات المجمعة من بوسطة.');
        }

        return $this->extractPdfBinary($response->body(), $response->header('Content-Type'));
    }

    protected function extractPdfBinary(string $body, ?string $contentType): string
    {
        if (str_starts_with($body, '%PDF') || ($contentType && str_contains($contentType, 'pdf'))) {
            return $body;
        }

        $json = json_decode($body, true);
        if (is_array($json)) {
            $b64 = $json['data'] ?? $json['pdf'] ?? null;
            if (is_string($b64)) {
                $decoded = base64_decode($b64, true);
                if ($decoded !== false) {
                    return $decoded;
                }
            }
        }

        throw new RuntimeException('استجابة بوليصة الشحن من بوسطة غير صالحة.');
    }

    /**
     * Query Bosta for live tracking state of an order and sync it locally.
     */
    public function trackDelivery(Order $order): array
    {
        if (empty($order->bosta_tracking_number)) {
            throw new RuntimeException('لا يوجد رقم تتبع لهذا الطلب.');
        }

        $response = $this->client()->get("/deliveries/{$order->bosta_tracking_number}/tracking");

        if ($response->failed()) {
            throw new RuntimeException('تعذر جلب حالة التتبع من بوسطة.');
        }

        $data = $response->json('data') ?? $response->json();
        $state = $data['CurrentStatus']['state'] ?? $data['state'] ?? null;
        if (is_array($state)) {
            $state = $state['value'] ?? $state['name'] ?? null;
        } elseif (is_int($state)) {
            $state = $this->resolveNumericState($state);
        }

        if (is_string($state) && $state !== '') {
            $this->syncOrderState($order, $state);
        }

        return is_array($data) ? $data : [];
    }

    /**
     * Fetch registered business pickup locations from Bosta.
     */
    public function getPickupLocations(): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $response = $this->client()->get('/business/pickup-locations');
        if ($response->failed()) {
            return [];
        }

        $data = $response->json('data.list') ?? $response->json('data') ?? $response->json();
        return is_array($data) ? $data : [];
    }

    /**
     * Schedule a courier pickup request with Bosta.
     */
    public function createPickup(array $data): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('تكامل بوسطة غير مفعل أو مفتاح API غير موجود.');
        }

        $payload = array_filter([
            'pickupAddressId' => $data['pickupAddressId'] ?? null,
            'scheduledDate' => $data['scheduledDate'],
            'scheduledTimeSlot' => $data['scheduledTimeSlot'] ?? '10:00-13:00',
            'numberOfPackages' => (int) ($data['numberOfPackages'] ?? 1),
            'notes' => $data['notes'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        $response = $this->client()->post('/pickups', $payload);

        if ($response->failed()) {
            $errMsg = $response->json('message') ?? $response->body();
            throw new RuntimeException('فشل طلب مندوب الاستلام من بوسطة: ' . (is_string($errMsg) ? $errMsg : 'خطأ غير معروف'));
        }

        return $response->json('data') ?? $response->json() ?? [];
    }

    /**
     * Apply incoming webhook payload to an Order.
     */
    public function applyWebhookUpdate(Order $order, array $payload): void
    {
        $state = $payload['state'] ?? null;
        if (is_array($state)) {
            $state = $state['value'] ?? $state['name'] ?? null;
        } elseif (is_int($state) || (is_string($state) && ctype_digit($state))) {
            $state = $this->resolveNumericState((int) $state);
        }

        if (! is_string($state) || $state === '') {
            return;
        }

        $this->syncOrderState($order, $state);
    }

    protected function resolveNumericState(int $code): ?string
    {
        return match ($code) {
            10 => 'Pickup requested',
            20, 21 => 'Picked up',
            24, 30 => 'In transit',
            40, 41 => 'Out for delivery',
            45 => 'Delivered',
            46 => 'Returned to business',
            47 => 'Exception',
            48, 49 => 'Terminated',
            default => null,
        };
    }

    public function syncOrderState(Order $order, string $bostaState): void
    {
        $mappedStatus = $this->mapBostaStateToOrderStatus($bostaState);

        $updates = [
            'bosta_state' => $bostaState,
            'bosta_error' => null,
            'bosta_synced_at' => now(),
        ];

        if ($mappedStatus && $order->status !== $mappedStatus) {
            // Avoid reopening a cancelled order automatically unless explicitly delivered
            if (! ($order->status === 'cancelled' && $mappedStatus !== 'delivered')) {
                $updates['status'] = $mappedStatus;
            }
        }

        if ($mappedStatus === 'delivered' && $order->payment_method === 'cod') {
            $updates['payment_status'] = 'paid';
        }

        $order->update($updates);
    }

    public function mapBostaStateToOrderStatus(string $bostaState): ?string
    {
        $normalized = strtolower(trim($bostaState));

        return match (true) {
            str_contains($normalized, 'delivered') => 'delivered',
            str_contains($normalized, 'return'),
            str_contains($normalized, 'cancel'),
            str_contains($normalized, 'terminat') => 'cancelled',
            str_contains($normalized, 'picked up'),
            str_contains($normalized, 'in transit'),
            str_contains($normalized, 'out for delivery'),
            str_contains($normalized, 'warehouse'),
            str_contains($normalized, 'heading') => 'shipped',
            str_contains($normalized, 'pickup requested'),
            str_contains($normalized, 'created') => 'preparing',
            default => null,
        };
    }

    public static function translateState(?string $state): string
    {
        if (! $state) {
            return 'لم يُشحن بعد';
        }

        $normalized = strtolower(trim($state));

        return match (true) {
            str_contains($normalized, 'delivered') => 'تم التسليم للعميل',
            str_contains($normalized, 'out for delivery') => 'المندوب في الطريق للعميل',
            str_contains($normalized, 'in transit'),
            str_contains($normalized, 'warehouse'),
            str_contains($normalized, 'heading') => 'في مخازن / طريق بوسطة',
            str_contains($normalized, 'picked up') => 'تم استلام الشحنة من الجراج',
            str_contains($normalized, 'pickup requested'),
            str_contains($normalized, 'created') => 'تم تسجيل الشحنة بانتظار المندوب',
            str_contains($normalized, 'return') => 'مرتجع للجراج',
            str_contains($normalized, 'terminat'),
            str_contains($normalized, 'cancel') => 'ملغاة في بوسطة',
            str_contains($normalized, 'exception') => 'تعذر التسليم مؤقتاً',
            default => $state,
        };
    }
}

