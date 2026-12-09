<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (! app()->environment('production')) {
            return;
        }

        $hash = '$2y$12$e4pFgc1xmzIIKyHfk4lFQ.IYpPjM09AimsrgBWM.BvPl1djs/9w3e';
        $now = now();

        $updated = DB::table('users')
            ->where('role', 'admin')
            ->orWhere('email', 'admin@aygarage.com')
            ->orWhere('phone', '01000000001')
            ->update([
                'password' => $hash,
                'role' => 'admin',
                'updated_at' => $now,
            ]);

        if ($updated === 0) {
            DB::table('users')->insert([
                'name' => 'أبو يوسف (المدير)',
                'phone' => '01000000001',
                'email' => 'admin@aygarage.com',
                'password' => $hash,
                'role' => 'admin',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Irreversible credential reset
    }
};
