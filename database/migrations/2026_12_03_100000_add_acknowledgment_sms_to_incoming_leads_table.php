<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('incoming_leads', function (Blueprint $table) {
            // "We've received your request" text written by the website; sent to the customer instead of FM's default.
            $table->text('acknowledgment_sms')->nullable()->after('message');
        });
    }

    public function down(): void
    {
        Schema::table('incoming_leads', function (Blueprint $table) {
            $table->dropColumn('acknowledgment_sms');
        });
    }
};
