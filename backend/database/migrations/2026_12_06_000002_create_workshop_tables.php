<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('technicians', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('phone', 30)->nullable();
            $table->string('specialty', 100)->default('صيانة شاملة');
            $table->decimal('commission_rate', 5, 2)->default(0);
            $table->decimal('base_salary', 12, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('work_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->string('source', 20)->default('walk_in'); // booking | walk_in
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('user_bike_id')->nullable()->constrained('user_bikes')->nullOnDelete();
            $table->foreignId('technician_id')->nullable()->constrained('technicians')->nullOnDelete();
            $table->string('customer_name');
            $table->string('customer_phone', 30);
            $table->string('bike_model', 120)->nullable();
            $table->string('bike_plate', 60)->nullable();
            $table->unsignedInteger('odometer_in')->nullable();
            $table->unsignedInteger('next_service_km')->nullable();
            $table->string('status', 32)->default('pending');
            $table->text('complaint')->nullable();
            $table->text('diagnosis')->nullable();
            $table->text('internal_notes')->nullable();
            $table->decimal('original_subtotal', 12, 2)->default(0);
            $table->decimal('place_share_total', 12, 2)->default(0);
            $table->decimal('maintenance_share_total', 12, 2)->default(0);
            $table->decimal('discount', 12, 2)->default(0);
            $table->decimal('total', 12, 2)->default(0);
            $table->string('payment_status', 20)->default('unpaid'); // unpaid | partial | paid
            $table->decimal('paid_amount', 12, 2)->default(0);
            $table->string('payment_method', 30)->default('cash');
            $table->boolean('stock_deducted')->default(false);
            $table->timestamp('checked_in_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index('customer_phone');
        });

        Schema::create('work_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('work_order_id')->constrained('work_orders')->cascadeOnDelete();
            $table->string('item_type', 20)->default('service'); // service | part | custom
            $table->foreignId('service_id')->nullable()->constrained('services')->nullOnDelete();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('title');
            $table->unsignedInteger('qty')->default(1);
            $table->decimal('original_unit_price', 12, 2)->default(0);
            $table->decimal('place_share_unit', 12, 2)->default(0);
            $table->decimal('maintenance_share_unit', 12, 2)->default(0);
            $table->decimal('unit_price', 12, 2)->default(0);
            $table->decimal('line_total', 12, 2)->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('work_order_items');
        Schema::dropIfExists('work_orders');
        Schema::dropIfExists('technicians');
    }
};
