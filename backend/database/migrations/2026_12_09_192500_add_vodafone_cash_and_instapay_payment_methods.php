<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $row = DB::table('settings')->where('key', 'payment_methods')->first();
        if ($row) {
            $methods = json_decode((string) $row->value, true);
            if (! is_array($methods)) {
                $methods = [];
            }

            $existingIds = array_column(array_filter($methods, 'is_array'), 'id');
            $changed = false;

            if (! in_array('vodafone_cash', $existingIds, true)) {
                $methods[] = [
                    'id' => 'vodafone_cash',
                    'title' => 'فودافون كاش',
                    'desc' => 'حوّل قيمة الطلب على محفظة فودافون كاش',
                ];
                $changed = true;
            }

            if (! in_array('instapay', $existingIds, true)) {
                $methods[] = [
                    'id' => 'instapay',
                    'title' => 'إنستاباي (InstaPay)',
                    'desc' => 'حوّل قيمة الطلب فوراً عبر إنستاباي',
                ];
                $changed = true;
            }

            if ($changed) {
                DB::table('settings')
                    ->where('key', 'payment_methods')
                    ->update([
                        'value' => json_encode(array_values($methods), JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                    ]);
            }
        }

        $now = now();
        if (! DB::table('settings')->where('key', 'vodafone_cash_number')->exists()) {
            $bookingVf = DB::table('settings')->where('key', 'booking_vodafone_cash_number')->value('value');
            $phone = DB::table('settings')->where('key', 'phone')->value('value');
            $defaultVf = $bookingVf ?: ($phone ?: json_encode('01000000000'));
            DB::table('settings')->insert([
                'key' => 'vodafone_cash_number',
                'value' => $defaultVf,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        if (! DB::table('settings')->where('key', 'instapay_address')->exists()) {
            $bookingIp = DB::table('settings')->where('key', 'booking_instapay_address')->value('value');
            DB::table('settings')->insert([
                'key' => 'instapay_address',
                'value' => $bookingIp ?: json_encode(''),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    public function down(): void
    {
        // Non-destructive
    }
};
