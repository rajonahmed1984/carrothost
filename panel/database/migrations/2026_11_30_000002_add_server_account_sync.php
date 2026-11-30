<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The last account sync with the hosting server, shown on Servers Config.
        Schema::table('servers', function (Blueprint $table) {
            $table->unsignedInteger('accounts_total')->nullable()->after('connection_checked_at');
            $table->unsignedInteger('accounts_active')->nullable()->after('accounts_total');
            $table->unsignedInteger('accounts_suspended')->nullable()->after('accounts_active');
            $table->json('accounts_sync_report')->nullable()->after('accounts_suspended');
            $table->string('accounts_sync_error', 500)->nullable()->after('accounts_sync_report');
            $table->timestamp('accounts_synced_at')->nullable()->after('accounts_sync_error');
        });
    }

    public function down(): void
    {
        Schema::table('servers', function (Blueprint $table) {
            $table->dropColumn(['accounts_total', 'accounts_active', 'accounts_suspended', 'accounts_sync_report', 'accounts_sync_error', 'accounts_synced_at']);
        });
    }
};
