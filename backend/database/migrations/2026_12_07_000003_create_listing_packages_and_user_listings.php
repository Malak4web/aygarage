<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('listing_packages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->text('description')->nullable();
            $table->decimal('price', 10, 2)->default(0);
            $table->unsignedInteger('max_listings')->default(5); // 0 = unlimited
            $table->unsignedSmallInteger('duration_days')->default(30);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('user_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('listing_package_id')->constrained('listing_packages')->cascadeOnDelete();
            $table->decimal('price_paid', 10, 2)->default(0);
            $table->string('payment_method', 30)->default('vodafone_cash');
            $table->string('payment_receipt', 255)->nullable();
            $table->string('status', 20)->default('pending'); // pending | active | expired | rejected
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'status']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained('users')->nullOnDelete();
            $table->string('approval_status', 20)->default('approved')->after('is_active');
            $table->string('seller_phone', 30)->nullable()->after('approval_status');
        });

        Schema::table('used_bikes', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('id')->constrained('users')->nullOnDelete();
            $table->string('approval_status', 20)->default('approved')->after('status');
            $table->string('seller_phone', 30)->nullable()->after('approval_status');
        });
    }

    public function down(): void
    {
        Schema::table('used_bikes', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['approval_status', 'seller_phone']);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
            $table->dropColumn(['approval_status', 'seller_phone']);
        });

        Schema::dropIfExists('user_subscriptions');
        Schema::dropIfExists('listing_packages');
    }
};
