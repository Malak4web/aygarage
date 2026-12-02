<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->string('bosta_delivery_id')->nullable()->after('delivery_date')->index();
            $table->string('bosta_tracking_number')->nullable()->after('bosta_delivery_id')->index();
            $table->string('bosta_state')->nullable()->after('bosta_tracking_number');
            $table->string('bosta_city_id')->nullable()->after('bosta_state');
            $table->string('bosta_district_id')->nullable()->after('bosta_city_id');
            $table->text('bosta_error')->nullable()->after('bosta_district_id');
            $table->timestamp('bosta_synced_at')->nullable()->after('bosta_error');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table) {
            $table->dropIndex(['bosta_delivery_id']);
            $table->dropIndex(['bosta_tracking_number']);
            $table->dropColumn([
                'bosta_delivery_id',
                'bosta_tracking_number',
                'bosta_state',
                'bosta_city_id',
                'bosta_district_id',
                'bosta_error',
                'bosta_synced_at',
            ]);
        });
    }
};

