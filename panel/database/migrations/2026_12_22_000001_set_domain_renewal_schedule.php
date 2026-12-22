<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Domain renewals: the invoice is raised 30 days before expiry, then expiry reminders go out
 * 15, 7, 3 and 1 days before it, and 3 days after. Both stay editable in Settings > Automation.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['domain_renewal_notice_days' => '30', 'domain_reminder_days' => '15,7,3,1,-3'] as $key => $value) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'updated_at' => now(), 'created_at' => now()]);
        }
        Cache::forget('panel.settings');
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'domain_renewal_notice_days')->delete();
        Cache::forget('panel.settings');
    }
};
