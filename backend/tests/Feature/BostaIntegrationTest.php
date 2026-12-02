<?php

namespace Tests\Feature;

use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\User;
use App\Services\BostaService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class BostaIntegrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    public function test_locations_returns_disabled_when_bosta_is_off(): void
    {
        Setting::set('bosta_enabled', false);

        $response = $this->getJson('/api/bosta/locations');

        $response->assertOk()
            ->assertJson([
                'enabled' => false,
                'cities' => [],
            ]);
    }

    public function test_locations_returns_bosta_cities_and_districts_when_enabled(): void
    {
        Setting::set('bosta_enabled', true);
        Setting::set('bosta_api_key', 'test-bosta-key');

        Http::fake([
            'app.bosta.co/api/v2/cities?*' => Http::response([
                'data' => [
                    'list' => [
                        ['_id' => 'c1', 'code' => 'EG-01', 'name' => 'Cairo', 'nameAr' => 'القاهرة'],
                    ],
                ],
            ]),
            'app.bosta.co/api/v2/cities/getAllDistricts?*' => Http::response([
                'data' => [
                    ['districtId' => 'd1', 'cityId' => 'c1', 'districtName' => 'Nasr City', 'districtOtherName' => 'مدينة نصر', 'dropOffAvailability' => true],
                ],
            ]),
        ]);

        $response = $this->getJson('/api/bosta/locations');

        $response->assertOk()
            ->assertJsonPath('enabled', true)
            ->assertJsonPath('cities.0.code', 'EG-01')
            ->assertJsonPath('cities.0.districts.0.id', 'd1');
    }

    public function test_order_uses_per_governorate_delivery_fee_and_bosta_ids(): void
    {
        $user = User::factory()->create(['phone' => '01012345678', 'role' => 'customer']);
        $product = Product::factory()->create(['price' => 500, 'stock' => 10, 'is_active' => true]);

        Setting::set('delivery_fee', 60);
        Setting::set('free_delivery_threshold', 3000);
        Setting::set('governorates', [
            ['name' => 'أسوان', 'delivery_fee' => 110, 'areas' => ['أسوان']],
        ]);

        $response = $this->actingAs($user)->postJson('/api/orders', [
            'items' => [['productId' => (string) $product->id, 'qty' => 1]],
            'name' => 'أحمد علي',
            'phone' => '01012345678',
            'governorate' => 'أسوان',
            'area' => 'أسوان',
            'street' => 'شارع النيل 10',
            'deliveryMethod' => 'home',
            'paymentMethod' => 'cod',
            'bostaCityId' => 'EG-21',
            'bostaDistrictId' => 'dist-aswan-1',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.deliveryFeeNum', 110)
            ->assertJsonPath('data.totalNum', 610);

        $this->assertDatabaseHas('orders', [
            'phone' => '01012345678',
            'delivery_fee' => 110,
            'bosta_city_id' => 'EG-21',
            'bosta_district_id' => 'dist-aswan-1',
        ]);
    }

    public function test_bosta_service_creates_delivery_and_webhook_updates_order(): void
    {
        Setting::set('bosta_enabled', true);
        Setting::set('bosta_api_key', 'secret-bosta-key');
        Setting::set('bosta_webhook_secret', 'wh-secret-123');

        $order = Order::create([
            'number' => '2001',
            'status' => 'new',
            'subtotal' => 500,
            'discount' => 0,
            'delivery_fee' => 60,
            'total' => 560,
            'delivery_method' => 'home',
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'name' => 'كريم محمود',
            'phone' => '01012345678',
            'governorate' => 'القاهرة',
            'area' => 'مدينة نصر',
            'street' => '12 شارع عباس العقاد',
            'bosta_city_id' => 'EG-01',
            'bosta_district_id' => 'd1',
        ]);

        Http::fake([
            'app.bosta.co/api/v2/deliveries*' => Http::response([
                'data' => [
                    '_id' => 'bosta-id-999',
                    'trackingNumber' => '88776655',
                    'state' => ['value' => 'Pickup requested'],
                ],
            ]),
        ]);

        app(BostaService::class)->createDelivery($order);

        $order->refresh();
        $this->assertSame('bosta-id-999', $order->bosta_delivery_id);
        $this->assertSame('88776655', $order->bosta_tracking_number);
        $this->assertSame('shipped', $order->status);

        // Unauthorized webhook rejected
        $this->postJson('/api/webhooks/bosta', [
            '_id' => 'bosta-id-999',
            'state' => 'Delivered',
        ], ['X-Bosta-Secret' => 'wrong'])->assertUnauthorized();

        // Valid webhook marks delivered & COD paid
        $this->postJson('/api/webhooks/bosta', [
            '_id' => 'bosta-id-999',
            'trackingNumber' => '88776655',
            'state' => 'Delivered',
        ], ['X-Bosta-Secret' => 'wh-secret-123'])
            ->assertOk()
            ->assertJson(['ok' => true, 'matched' => true]);

        $order->refresh();
        $this->assertSame('delivered', $order->status);
        $this->assertSame('paid', $order->payment_status);
        $this->assertSame('Delivered', $order->bosta_state);
    }

    public function test_guest_can_track_order_with_number_and_phone(): void
    {
        Order::create([
            'number' => '2002',
            'status' => 'shipped',
            'subtotal' => 400,
            'discount' => 0,
            'delivery_fee' => 60,
            'total' => 460,
            'delivery_method' => 'home',
            'payment_method' => 'cod',
            'payment_status' => 'pending',
            'name' => 'سعيد حسن',
            'phone' => '01099887766',
            'bosta_tracking_number' => 'TRK-5544',
            'bosta_state' => 'Out for delivery',
        ]);

        $this->getJson('/api/orders/track?number=2002&phone=01000000000')
            ->assertNotFound();

        $this->getJson('/api/orders/track?number=2002&phone=01099887766')
            ->assertOk()
            ->assertJsonPath('data.number', '2002')
            ->assertJsonPath('data.bosta.trackingNumber', 'TRK-5544');
    }
}

