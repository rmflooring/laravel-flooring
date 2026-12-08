<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Web push notifications for the mobile app (/m).
 *
 * push_subscriptions  one row per phone/browser a user turned notifications on in
 * users.push_preferences  which notification types each user wants (JSON, null = defaults)
 * rfms / showroom_visits.push_reminder_sent_at  so each appointment reminder is pushed once
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique(); // sha256 of endpoint (endpoint is too long to index)
            $table->string('public_key');                // p256dh
            $table->string('auth_token');                // auth secret
            $table->string('user_agent', 500)->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->json('push_preferences')->nullable();
        });

        Schema::table('rfms', function (Blueprint $table) {
            $table->timestamp('push_reminder_sent_at')->nullable();
        });

        Schema::table('showroom_visits', function (Blueprint $table) {
            $table->timestamp('push_reminder_sent_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('showroom_visits', fn (Blueprint $table) => $table->dropColumn('push_reminder_sent_at'));
        Schema::table('rfms', fn (Blueprint $table) => $table->dropColumn('push_reminder_sent_at'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('push_preferences'));
        Schema::dropIfExists('push_subscriptions');
    }
};
