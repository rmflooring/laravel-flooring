<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Card held as security for borrowed samples. The number, expiry and name live
        // only in `encrypted_data` (encrypted with CARD_ENCRYPTION_KEY, not APP_KEY).
        // The row is hard-deleted once everything on the checkout is returned.
        // No CVC is ever stored (PCI DSS).
        Schema::create('sample_checkout_cards', function (Blueprint $table) {
            $table->id();
            $table->string('checkout_number')->unique();
            $table->string('card_brand', 20)->nullable();
            $table->char('card_last_four', 4);
            $table->text('encrypted_data');
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        // Who added / viewed / removed a card, and when it was auto-deleted.
        // Holds no card data beyond the last four digits.
        Schema::create('sample_checkout_card_events', function (Blueprint $table) {
            $table->id();
            $table->string('checkout_number')->index();
            $table->string('action', 20); // added, replaced, viewed, view_denied, removed, purged
            $table->char('card_last_four', 4)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sample_checkout_card_events');
        Schema::dropIfExists('sample_checkout_cards');
    }
};
