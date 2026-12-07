<?php

namespace Tests\Feature;

use App\Models\Booking;
use App\Models\BookingDayOverride;
use App\Models\Category;
use App\Models\FinancialTransaction;
use App\Models\ListingPackage;
use App\Models\Order;
use App\Models\Product;
use App\Models\Service;
use App\Models\Setting;
use App\Models\Technician;
use App\Models\User;
use App\Models\UserBike;
use App\Models\UserSubscription;
use App\Models\WorkOrder;
use App\Services\AccountingService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkshopAndAccountingTest extends TestCase
{
    use RefreshDatabase;

    public function test_product_and_service_pricing_breakdown_fixed_and_percent(): void
    {
        $category = Category::create([
            'slug' => 'oils',
            'name' => 'زيوت',
            'sort' => 1,
            'is_active' => true,
        ]);

        // Fixed fees: 1000 + 100 + 150 = 1250
        $product = Product::create([
            'slug' => 'test-oil-fixed',
            'name' => 'زيت تجريبي',
            'brand' => 'Motul',
            'sku' => 'TEST-OIL-001',
            'type' => 'oil',
            'category_id' => $category->id,
            'original_price' => 1000,
            'place_fee_type' => 'fixed',
            'place_fee_value' => 100,
            'maintenance_fee_type' => 'fixed',
            'maintenance_fee_value' => 150,
            'price' => 0,
            'stock' => 10,
            'is_active' => true,
        ]);

        $this->assertSame(1250, $product->price);
        $this->assertEquals(100.0, $product->place_fee_amount);
        $this->assertEquals(150.0, $product->maintenance_fee_amount);

        // Percentage fees: 500 + 10% (50) + 20% (100) = 650
        $service = Service::create([
            'code' => 'full-check',
            'name' => 'فحص وصيانة شاملة',
            'duration_label' => '60 دقيقة',
            'original_price' => 500,
            'place_fee_type' => 'percent',
            'place_fee_value' => 10,
            'maintenance_fee_type' => 'percent',
            'maintenance_fee_value' => 20,
            'price' => 0,
            'is_active' => true,
        ]);

        $this->assertSame(650, $service->price);
        $this->assertEquals(50.0, $service->place_fee_amount);
        $this->assertEquals(100.0, $service->maintenance_fee_amount);
    }

    public function test_booking_creates_linked_work_order_and_syncs_accounting_and_stock(): void
    {
        $user = User::factory()->create([
            'name' => 'عميل تجريبي',
            'phone' => '01099998888',
            'role' => 'customer',
        ]);

        $bike = UserBike::create([
            'user_id' => $user->id,
            'bike_model_code' => 'ZT350-T',
            'model_name' => 'Zontes ZT350-T',
            'year' => 2024,
            'plate' => 'أ ب ج 123',
            'odometer' => 5000,
        ]);

        $service = Service::create([
            'code' => 'oil-change',
            'name' => 'تغيير زيت وفلتر',
            'duration_label' => '45 دقيقة',
            'original_price' => 300,
            'place_fee_type' => 'fixed',
            'place_fee_value' => 50,
            'maintenance_fee_type' => 'fixed',
            'maintenance_fee_value' => 100,
            'price' => 0,
            'is_active' => true,
        ]);

        $category = Category::create([
            'slug' => 'filters',
            'name' => 'فلاتر',
            'sort' => 1,
            'is_active' => true,
        ]);

        $part = Product::create([
            'slug' => 'oil-filter-1',
            'name' => 'فلتر زيت أصلي',
            'brand' => 'Zontes',
            'sku' => 'TEST-FLT-001',
            'type' => 'filter',
            'category_id' => $category->id,
            'original_price' => 200,
            'place_fee_type' => 'percent',
            'place_fee_value' => 10, // 20
            'maintenance_fee_type' => 'fixed',
            'maintenance_fee_value' => 30, // 30
            'price' => 0, // auto 250
            'stock' => 5,
            'is_active' => true,
        ]);

        $tech = Technician::create([
            'name' => 'أبو يوسف',
            'phone' => '01000000001',
            'specialty' => 'صيانة شاملة',
            'is_active' => true,
        ]);

        Setting::set('booking_slots', [
            ['time' => '10:00', 'label' => '10:00 ص'],
            ['time' => '12:00', 'label' => '12:00 م'],
            ['time' => '14:00', 'label' => '2:00 م'],
        ]);

        // Pick next non-Friday date
        $date = Carbon::now('Africa/Cairo')->addDays(2);
        if ($date->isFriday()) {
            $date->addDay();
        }

        // 1. Customer books via website API
        $res = $this->actingAs($user)->postJson('/api/bookings', [
            'service_id' => $service->id,
            'user_bike_id' => $bike->id,
            'odometer' => 6000,
            'date' => $date->toDateString(),
            'time' => '12:00',
            'phone' => $user->phone,
            'notes' => 'صوت بسيط في الكاتينة',
        ]);

        $res->assertCreated()
            ->assertJsonPath('data.workOrder.status', 'pending')
            ->assertJsonPath('data.workOrder.total', 450);

        $wo = WorkOrder::first();
        $this->assertNotNull($wo);
        $this->assertSame('booking', $wo->source);
        $this->assertEquals(300.0, (float) $wo->original_subtotal);
        $this->assertEquals(50.0, (float) $wo->place_share_total);
        $this->assertEquals(100.0, (float) $wo->maintenance_share_total);

        // 2. Workshop adds a part, assigns technician, marks delivered & paid
        $partBreakdown = $part->getPricingBreakdown();
        $wo->items()->create([
            'item_type' => 'part',
            'product_id' => $part->id,
            'title' => $part->name,
            'qty' => 1,
            'original_unit_price' => $partBreakdown['original'],
            'place_share_unit' => $partBreakdown['place_share'],
            'maintenance_share_unit' => $partBreakdown['maintenance_share'],
            'unit_price' => $partBreakdown['final_price'],
        ]);

        $wo->refresh();
        $this->assertEquals(700.0, (float) $wo->total); // 450 + 250

        $wo->update([
            'technician_id' => $tech->id,
            'status' => 'delivered',
            'diagnosis' => 'تم تغيير الزيت والفلتر وشد الكاتينة',
            'next_service_km' => 9000,
            'payment_status' => 'paid',
            'paid_amount' => 700,
            'payment_method' => 'cash',
        ]);

        // Stock deducted
        $this->assertSame(4, $part->fresh()->stock);

        // Booking synced to done
        $this->assertSame('done', Booking::first()->status);

        // ServiceRecord created & Bike updated
        $this->assertDatabaseHas('service_records', [
            'user_bike_id' => $bike->id,
            'technician' => 'أبو يوسف',
            'cost' => 700,
        ]);
        $this->assertSame(6000, $bike->fresh()->odometer);
        $this->assertSame(9000, $bike->fresh()->next_service_km);

        // FinancialTransaction auto-synced with exact shares (original 500, place 70, maint 130)
        $this->assertDatabaseHas('financial_transactions', [
            'source_type' => 'work_order',
            'source_id' => $wo->id,
            'type' => 'income',
            'category' => 'workshop_maintenance',
            'amount' => 700.00,
            'original_amount' => 500.00,
            'place_share' => 70.00,
            'maintenance_share' => 130.00,
        ]);

        // 3. Add a manual expense and verify AccountingService::summary()
        FinancialTransaction::create([
            'type' => FinancialTransaction::TYPE_EXPENSE,
            'category' => 'utilities',
            'amount' => 200,
            'payment_method' => 'cash',
            'transaction_date' => now()->toDateString(),
            'description' => 'فاتورة كهرباء الورشة',
        ]);

        $summary = AccountingService::summary();
        $this->assertEquals(700.0, $summary['total_income']);
        $this->assertEquals(200.0, $summary['total_expense']);
        $this->assertEquals(500.0, $summary['net_profit']);
        $this->assertEquals(70.0, $summary['total_place_share']);
        $this->assertEquals(130.0, $summary['total_maintenance_share']);

        // 4. Customer can view live work orders via GET /api/me/work-orders
        $woRes = $this->actingAs($user)->getJson('/api/me/work-orders');
        $woRes->assertOk()
            ->assertJsonPath('data.0.number', $wo->number)
            ->assertJsonPath('data.0.status', 'delivered')
            ->assertJsonPath('data.0.technician', 'أبو يوسف');
    }

    public function test_booking_dynamic_schedule_deposit_receipt_and_pending_status(): void
    {
        Storage::fake('public');

        Setting::set('booking_start_time', '10:00');
        Setting::set('booking_end_time', '13:00');
        Setting::set('booking_slot_duration', 90);
        Setting::set('booking_capacity_per_slot', 2);
        Setting::set('booking_deposit_enabled', true);
        Setting::set('booking_deposit_amount', 100);
        Setting::set('booking_vodafone_cash_number', '01011112222');

        $user = User::factory()->create([
            'name' => 'عميل العربون',
            'phone' => '01055556666',
            'role' => 'customer',
        ]);

        $service = Service::create([
            'code' => 'general-service',
            'name' => 'صيانة دورية',
            'duration_label' => '90 دقيقة',
            'price' => 500,
            'is_active' => true,
        ]);

        $date = Carbon::now('Africa/Cairo')->addDays(2);
        if ($date->isFriday()) {
            $date->addDay();
        }

        // Dynamic slots should generate 10:00, 11:30, 13:00
        $slotsRes = $this->getJson('/api/booking/slots?date=' . $date->toDateString());
        $slotsRes->assertOk()
            ->assertJsonPath('data.0.time', '10:00')
            ->assertJsonPath('data.1.time', '11:30')
            ->assertJsonPath('data.2.time', '13:00');

        // Booking without receipt should fail validation (422) when deposit is enabled
        $failRes = $this->actingAs($user)->post('/api/bookings', [
            'service_id' => $service->id,
            'custom_model' => 'ZT350-T',
            'date' => $date->toDateString(),
            'time' => '11:30',
        ], ['Accept' => 'application/json']);
        $failRes->assertStatus(422)
            ->assertJsonValidationErrors(['deposit_method', 'deposit_receipt']);

        // Booking with Vodafone Cash receipt succeeds with pending ("جاري التأكيد") status
        $receipt = UploadedFile::fake()->create('receipt.jpg', 100, 'image/jpeg');
        $okRes = $this->actingAs($user)->post('/api/bookings', [
            'service_id' => $service->id,
            'custom_model' => 'ZT350-T',
            'date' => $date->toDateString(),
            'time' => '11:30',
            'deposit_method' => 'vodafone_cash',
            'deposit_receipt' => $receipt,
        ], ['Accept' => 'application/json']);

        $okRes->assertCreated()
            ->assertJsonPath('data.rawStatus', 'pending')
            ->assertJsonPath('data.status', 'جاري التأكيد')
            ->assertJsonPath('data.depositAmount', 100)
            ->assertJsonPath('data.depositMethod', 'vodafone_cash')
            ->assertJsonPath('data.depositStatus', 'pending');

        $booking = Booking::first();
        $this->assertNotNull($booking->deposit_receipt);
        Storage::disk('public')->assertExists($booking->deposit_receipt);

        // Cutoff cancellation window enforcement (last 2 hours cannot cancel/refund)
        Setting::set('booking_cancel_before_hours', 2);
        $soon = Carbon::now('Africa/Cairo')->addMinutes(45);
        $soonBooking = Booking::create([
            'user_id' => $user->id,
            'service_id' => $service->id,
            'custom_model' => 'ZT350-T',
            'date' => $soon->toDateString(),
            'time' => $soon->format('H:i'),
            'status' => 'confirmed',
        ]);

        $cancelBlocked = $this->actingAs($user)->postJson("/api/me/bookings/{$soonBooking->number}/cancel");
        $cancelBlocked->assertStatus(422);
    }

    public function test_per_day_calendar_override_controls_slots_and_monthly_calendar(): void
    {
        $target = Carbon::now('Africa/Cairo')->addDays(4);
        if ($target->isFriday()) {
            $target->addDay();
        }
        $dateStr = $target->toDateString();

        BookingDayOverride::create([
            'date' => $dateStr,
            'is_closed' => false,
            'start_time' => '14:00',
            'end_time' => '17:00',
            'slot_duration' => 60,
            'capacity_per_slot' => 4,
            'closed_slots' => ['15:00'],
            'note' => 'مواعيد خاصة لليوم',
        ]);

        $slotsRes = $this->getJson('/api/booking/slots?date=' . $dateStr);
        $slotsRes->assertOk()
            ->assertJsonPath('isCustom', true)
            ->assertJsonPath('note', 'مواعيد خاصة لليوم')
            ->assertJsonPath('data.0.time', '14:00')
            ->assertJsonPath('data.0.capacity', 4)
            ->assertJsonPath('data.1.time', '15:00')
            ->assertJsonPath('data.1.available', false);

        $calRes = $this->getJson('/api/booking/calendar?month=' . $target->format('Y-m'));
        $calRes->assertOk();
        $dayEntry = collect($calRes->json('days'))->firstWhere('date', $dateStr);
        $this->assertNotNull($dayEntry);
        $this->assertSame('available', $dayEntry['status']);
        $this->assertTrue($dayEntry['isCustom']);
        $this->assertSame(3, $dayEntry['availableSlots']); // 14:00, 16:00, 17:00
    }

    public function test_user_can_add_one_free_listing_then_must_subscribe_to_admin_package(): void
    {
        Storage::fake('public');

        $user = User::factory()->create([
            'name' => 'بائع تجريبي',
            'phone' => '01077778888',
            'role' => 'customer',
        ]);

        $category = Category::create([
            'slug' => 'accessories',
            'name' => 'إكسسوارات',
            'sort' => 1,
            'is_active' => true,
        ]);

        $package = ListingPackage::create([
            'name' => 'باقة 5 إعلانات',
            'price' => 150,
            'max_listings' => 5,
            'duration_days' => 30,
            'is_active' => true,
        ]);

        // 1. First listing (free) succeeds
        $first = $this->actingAs($user)->postJson('/api/me/listings/bike', [
            'model_name' => 'Zontes ZT350-T',
            'year' => 2024,
            'km' => 8000,
            'price' => 145000,
        ]);
        $first->assertCreated()
            ->assertJsonPath('quota.usedCount', 1)
            ->assertJsonPath('quota.canCreate', false);

        // 2. Second listing without package is blocked (402 requiresPackage)
        $blocked = $this->actingAs($user)->postJson('/api/me/listings/product', [
            'name' => 'خوذة أصلية',
            'brand' => 'MT',
            'category_id' => $category->id,
            'price' => 2500,
        ]);
        $blocked->assertStatus(402)
            ->assertJsonPath('requiresPackage', true);

        // 3. User subscribes to admin package with receipt
        $receipt = UploadedFile::fake()->create('sub.jpg', 80, 'image/jpeg');
        $subRes = $this->actingAs($user)->post('/api/me/subscriptions', [
            'listing_package_id' => $package->id,
            'payment_method' => 'vodafone_cash',
            'payment_receipt' => $receipt,
        ], ['Accept' => 'application/json']);
        $subRes->assertCreated()
            ->assertJsonPath('data.status', 'pending');

        // 4. Admin activates subscription -> unlocks quota + records accounting revenue
        $sub = UserSubscription::first();
        $sub->update([
            'status' => 'active',
            'starts_at' => now(),
            'ends_at' => now()->addDays(30),
        ]);

        $this->assertDatabaseHas('financial_transactions', [
            'source_type' => 'subscription',
            'source_id' => $sub->id,
            'amount' => 150.00,
        ]);

        // 5. Second listing now succeeds!
        $second = $this->actingAs($user)->postJson('/api/me/listings/product', [
            'name' => 'خوذة أصلية',
            'brand' => 'MT',
            'category_id' => $category->id,
            'price' => 2500,
        ]);
        $second->assertCreated()
            ->assertJsonPath('quota.usedCount', 2)
            ->assertJsonPath('quota.totalLimit', 6)
            ->assertJsonPath('quota.remainingCount', 4);
    }
}
