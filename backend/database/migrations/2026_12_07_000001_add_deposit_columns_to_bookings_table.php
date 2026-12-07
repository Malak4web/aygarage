<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('deposit_amount', 10, 2)->default(0)->after('price_snapshot');
            $table->string('deposit_method', 30)->nullable()->after('deposit_amount');
            $table->string('deposit_receipt', 255)->nullable()->after('deposit_method');
            $table->string('deposit_status', 20)->default('none')->after('deposit_receipt');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn([
                'deposit_amount',
                'deposit_method',
                'deposit_receipt',
                'deposit_status',
            ]);
        });
    }
};
