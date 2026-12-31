<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('greetings', function (Blueprint $table) {
            $table->id();
            $table->string('template', 64)->index();
            // Set on automatic ones only, like "greeting_new_year:2027": one a year, whatever happens.
            $table->string('auto_key', 80)->nullable()->unique();
            $table->string('audience', 20)->default('all');
            $table->string('subject');
            $table->longText('body');
            $table->string('status', 20)->default('sending'); // sending, done, stopped
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('greeting_recipients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('greeting_id')->constrained()->cascadeOnDelete();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('email');
            $table->string('status', 20)->default('pending'); // pending, sent, failed
            $table->string('error', 500)->nullable();
            $table->timestamp('sent_at')->nullable();

            $table->unique(['greeting_id', 'email']);
            $table->index(['greeting_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('greeting_recipients');
        Schema::dropIfExists('greetings');
    }
};
