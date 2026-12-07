<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\ListingPackage;
use App\Models\Product;
use App\Models\Setting;
use App\Models\UsedBike;
use App\Models\UserSubscription;
use App\Services\ListingQuotaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class UserListingController extends Controller
{
    public function packages(): JsonResponse
    {
        $packages = ListingPackage::where('is_active', true)
            ->orderBy('sort')
            ->orderBy('price')
            ->get()
            ->map(fn (ListingPackage $p) => [
                'id' => $p->id,
                'name' => $p->name,
                'description' => $p->description,
                'price' => (float) $p->price,
                'priceFormatted' => number_format((float) $p->price, 0) . ' ج.م',
                'maxListings' => $p->max_listings,
                'quotaLabel' => $p->quota_label,
                'durationDays' => $p->duration_days,
            ]);

        return response()->json([
            'data' => $packages,
            'vodafoneCash' => (string) (Setting::get('booking_vodafone_cash_number') ?: Setting::get('phone', '')),
            'instapay' => (string) Setting::get('booking_instapay_address', ''),
        ]);
    }

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $quota = ListingQuotaService::forUser($user);

        $products = Product::where('user_id', $user->id)
            ->with(['category', 'images'])
            ->latest()
            ->get()
            ->map(fn (Product $p) => [
                'id' => $p->id,
                'slug' => $p->slug,
                'name' => $p->name,
                'brand' => $p->brand,
                'category' => $p->category?->name,
                'price' => (int) $p->price,
                'priceFormatted' => number_format((int) $p->price) . ' ج.م',
                'isActive' => (bool) $p->is_active,
                'approvalStatus' => $p->approval_status,
                'image' => $p->images->first()?->path ? asset('storage/' . ltrim($p->images->first()->path, '/')) : null,
                'createdAt' => $p->created_at?->format('Y-m-d'),
            ]);

        $bikes = UsedBike::where('user_id', $user->id)
            ->with('images')
            ->latest()
            ->get()
            ->map(fn (UsedBike $b) => [
                'id' => $b->id,
                'slug' => $b->slug,
                'modelName' => $b->model_name,
                'year' => $b->year,
                'km' => $b->km,
                'price' => (int) $b->price,
                'priceFormatted' => number_format((int) $b->price) . ' ج.م',
                'status' => $b->status,
                'approvalStatus' => $b->approval_status,
                'image' => $b->images->first()?->path ? asset('storage/' . ltrim($b->images->first()->path, '/')) : null,
                'createdAt' => $b->created_at?->format('Y-m-d'),
            ]);

        $subscriptions = UserSubscription::where('user_id', $user->id)
            ->with('package')
            ->latest()
            ->get()
            ->map(fn (UserSubscription $s) => [
                'id' => $s->id,
                'packageName' => $s->package?->name,
                'pricePaid' => (float) $s->price_paid,
                'status' => $s->status,
                'statusLabel' => $s->status_label,
                'startsAt' => $s->starts_at?->format('Y-m-d'),
                'endsAt' => $s->ends_at?->format('Y-m-d'),
                'createdAt' => $s->created_at?->format('Y-m-d'),
            ]);

        return response()->json([
            'quota' => $quota,
            'products' => $products,
            'bikes' => $bikes,
            'subscriptions' => $subscriptions,
        ]);
    }

    public function storeProduct(Request $request): JsonResponse
    {
        $user = $request->user();
        $quota = ListingQuotaService::forUser($user);

        if (!$quota['canCreate']) {
            return response()->json([
                'message' => 'لقد استخدمت الحد المجاني (إعلان واحد). اشترك في إحدى باقات الإعلانات لإضافة المزيد.',
                'requiresPackage' => true,
                'quota' => $quota,
            ], 402);
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'brand' => ['required', 'string', 'max:100'],
            'category_id' => ['nullable', 'integer', 'exists:categories,id'],
            'price' => ['required', 'integer', 'min:1'],
            'stock' => ['nullable', 'integer', 'min:1', 'max:999'],
            'description' => ['nullable', 'string', 'max:2000'],
            'seller_phone' => ['nullable', 'string', 'max:30'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'name.required' => 'اسم المنتج مطلوب',
            'brand.required' => 'الماركة مطلوبة',
            'price.required' => 'السعر مطلوب',
            'price.min' => 'السعر يجب أن يكون أكبر من صفر',
        ]);

        $categoryId = $validated['category_id'] ?? Category::orderBy('sort')->value('id');
        $slugBase = Str::slug($validated['name']) ?: 'product';
        $slug = $slugBase . '-' . Str::lower(Str::random(6));

        $product = Product::create([
            'user_id' => $user->id,
            'slug' => $slug,
            'name' => trim($validated['name']),
            'brand' => trim($validated['brand']),
            'sku' => 'USR-' . strtoupper(Str::random(6)),
            'category_id' => $categoryId,
            'type' => 'part',
            'price' => (int) $validated['price'],
            'stock' => (int) ($validated['stock'] ?? 1),
            'description' => $validated['description'] ?? null,
            'seller_phone' => !empty($validated['seller_phone']) ? $validated['seller_phone'] : $user->phone,
            'is_active' => true,
            'approval_status' => 'approved',
        ]);

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('user-listings/products', 'public');
            $product->images()->create([
                'path' => $path,
                'sort' => 0,
            ]);
        }

        return response()->json([
            'message' => 'تم إضافة المنتج بنجاح',
            'data' => [
                'id' => $product->id,
                'slug' => $product->slug,
                'name' => $product->name,
                'price' => $product->price,
            ],
            'quota' => ListingQuotaService::forUser($user),
        ], 201);
    }

    public function storeBike(Request $request): JsonResponse
    {
        $user = $request->user();
        $quota = ListingQuotaService::forUser($user);

        if (!$quota['canCreate']) {
            return response()->json([
                'message' => 'لقد استخدمت الحد المجاني (إعلان واحد). اشترك في إحدى باقات الإعلانات لإضافة المزيد.',
                'requiresPackage' => true,
                'quota' => $quota,
            ], 402);
        }

        $validated = $request->validate([
            'model_name' => ['required', 'string', 'max:150'],
            'year' => ['required', 'integer', 'min:1995', 'max:2030'],
            'km' => ['required', 'integer', 'min:0', 'max:500000'],
            'price' => ['required', 'integer', 'min:1000'],
            'color' => ['nullable', 'string', 'max:50'],
            'license_until' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'seller_phone' => ['nullable', 'string', 'max:30'],
            'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ], [
            'model_name.required' => 'اسم وموديل الموتوسيكل مطلوب',
            'year.required' => 'سنة الصنع مطلوبة',
            'km.required' => 'عدد الكيلومترات مطلوب',
            'price.required' => 'السعر المطلوب إجباري',
        ]);

        $slugBase = Str::slug($validated['model_name']) ?: 'bike';
        $slug = $slugBase . '-' . $validated['year'] . '-' . Str::lower(Str::random(5));

        $bike = UsedBike::create([
            'user_id' => $user->id,
            'slug' => $slug,
            'bike_model_code' => mb_substr(trim($validated['model_name']), 0, 50),
            'model_name' => trim($validated['model_name']),
            'family' => 'موتوسيكل مستعمل',
            'year' => (int) $validated['year'],
            'km' => (int) $validated['km'],
            'price' => (int) $validated['price'],
            'inspection_score' => 0,
            'color' => !empty($validated['color']) ? $validated['color'] : '#1d1d1d',
            'owner_label' => $user->name,
            'license_until' => $validated['license_until'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'seller_phone' => !empty($validated['seller_phone']) ? $validated['seller_phone'] : $user->phone,
            'status' => 'available',
            'approval_status' => 'approved',
        ]);

        if ($request->hasFile('image')) {
            $path = $request->file('image')->store('user-listings/bikes', 'public');
            $bike->images()->create([
                'path' => $path,
                'sort' => 0,
            ]);
        }

        return response()->json([
            'message' => 'تم نشر إعلان الموتوسيكل بنجاح',
            'data' => [
                'id' => $bike->id,
                'slug' => $bike->slug,
                'modelName' => $bike->model_name,
                'price' => $bike->price,
            ],
            'quota' => ListingQuotaService::forUser($user),
        ], 201);
    }

    public function destroy(Request $request, string $type, int $id): JsonResponse
    {
        $user = $request->user();

        if ($type === 'product') {
            $item = Product::where('id', $id)->where('user_id', $user->id)->first();
        } elseif ($type === 'bike') {
            $item = UsedBike::where('id', $id)->where('user_id', $user->id)->first();
        } else {
            return response()->json(['message' => 'نوع الإعلان غير صالح'], 422);
        }

        if (!$item) {
            return response()->json(['message' => 'الإعلان غير موجود'], 404);
        }

        $item->delete();

        return response()->json([
            'message' => 'تم حذف الإعلان بنجاح',
            'quota' => ListingQuotaService::forUser($user),
        ]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'listing_package_id' => ['required', 'integer', 'exists:listing_packages,id'],
            'payment_method' => ['required', 'string', 'in:vodafone_cash,instapay'],
            'payment_receipt' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'listing_package_id.required' => 'يرجى اختيار الباقة المطلوبة',
            'payment_method.required' => 'يرجى اختيار طريقة الدفع',
            'payment_receipt.required' => 'يرجى إرفاق صورة إيصال التحويل',
        ]);

        $package = ListingPackage::where('id', $validated['listing_package_id'])
            ->where('is_active', true)
            ->firstOrFail();

        $receiptPath = $request->file('payment_receipt')->store('subscription-receipts', 'public');

        $sub = UserSubscription::create([
            'user_id' => $user->id,
            'listing_package_id' => $package->id,
            'price_paid' => $package->price,
            'payment_method' => $validated['payment_method'],
            'payment_receipt' => $receiptPath,
            'status' => 'pending',
            'notes' => $validated['notes'] ?? null,
        ]);

        return response()->json([
            'message' => 'تم استلام طلب الاشتراك في باقة "' . $package->name . '" وجاري مراجعة الإيصال وتفعيل الباقة.',
            'data' => [
                'id' => $sub->id,
                'packageName' => $package->name,
                'status' => $sub->status,
                'statusLabel' => $sub->status_label,
            ],
            'quota' => ListingQuotaService::forUser($user),
        ], 201);
    }
}
