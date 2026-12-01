<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Invoice pay links: anyone holding an invoice's link can see and pay it without signing in.
 * The token is made the first time a link is needed; a payment started from the link returns there.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->string('pay_token', 64)->nullable()->unique()->after('number');
        });

        Schema::table('payment_attempts', function (Blueprint $table) {
            $table->boolean('via_link')->default(false)->after('gateway');
        });
    }

    public function down(): void
    {
        Schema::table('payment_attempts', function (Blueprint $table) {
            $table->dropColumn('via_link');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['pay_token']);
            $table->dropColumn('pay_token');
        });
    }
};
