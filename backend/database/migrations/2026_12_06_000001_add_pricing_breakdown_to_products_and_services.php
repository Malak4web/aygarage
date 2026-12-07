<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->decimal('original_price', 12, 2)->nullable()->after('color');
            $table->string('place_fee_type', 16)->default('fixed')->after('original_price');
            $table->decimal('place_fee_value', 10, 2)->default(0)->after('place_fee_type');
            $table->string('maintenance_fee_type', 16)->default('fixed')->after('place_fee_value');
            $table->decimal('maintenance_fee_value', 10, 2)->default(0)->after('maintenance_fee_type');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->decimal('original_price', 12, 2)->nullable()->after('duration_label');
            $table->string('place_fee_type', 16)->default('fixed')->after('original_price');
            $table->decimal('place_fee_value', 10, 2)->default(0)->after('place_fee_type');
            $table->string('maintenance_fee_type', 16)->default('fixed')->after('place_fee_value');
            $table->decimal('maintenance_fee_value', 10, 2)->default(0)->after('maintenance_fee_type');
        });

        Schema::table('order_items', function (Blueprint $table) {
            $table->decimal('original_unit_price', 12, 2)->default(0)->after('unit_price');
            $table->decimal('place_share_unit', 12, 2)->default(0)->after('original_unit_price');
            $table->decimal('maintenance_share_unit', 12, 2)->default(0)->after('place_share_unit');
        });
    }

    public function down(): void
    {
        Schema::table('order_items', function (Blueprint $table) {
            $table->dropColumn(['original_unit_price', 'place_share_unit', 'maintenance_share_unit']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn([
                'original_price',
                'place_fee_type',
                'place_fee_value',
                'maintenance_fee_type',
                'maintenance_fee_value',
            ]);
        });

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn([
                'original_price',
                'place_fee_type',
                'place_fee_value',
                'maintenance_fee_type',
                'maintenance_fee_value',
            ]);
        });
    }
};
