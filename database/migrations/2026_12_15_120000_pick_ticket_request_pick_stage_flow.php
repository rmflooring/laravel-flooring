<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pick ticket flow, redefined (2026-12-15):
 *
 *   pending  "Stock In"       system — stock arrived for the job, nobody has asked for it yet
 *   ready    "Ready to Pick"  admin requested it (pickup/delivery, date) → warehouse to-do list
 *   picked   "Picked"         warehouse pulled it off the shelves
 *   staged   "Staged"         warehouse set it in a staging spot (staging_location)
 *   delivered / partially_delivered — "Picked Up" / "Delivered" by fulfillment type
 *
 * Before this, "staged" was what the admin's Stage button set (a request, not a
 * physical staging). Active tickets in that state are moved to "ready".
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pick_tickets', function (Blueprint $table) {
            $table->foreignId('requested_by')->nullable()->after('status')->constrained('users')->nullOnDelete();
            $table->foreignId('picked_by')->nullable()->after('picked_at')->constrained('users')->nullOnDelete();
            $table->timestamp('staged_at')->nullable()->after('picked_by');
            $table->foreignId('staged_by')->nullable()->after('staged_at')->constrained('users')->nullOnDelete();
            $table->string('staging_location', 255)->nullable()->after('staged_by');
        });

        // Old admin "Stage" = a request → Ready to Pick.
        DB::table('pick_tickets')->where('status', 'staged')->update([
            'status' => 'ready',
            'requested_by' => DB::raw('created_by'),
            'ready_at' => DB::raw('COALESCE(ready_at, created_at)'),
        ]);

        // Delivered tickets that came from an admin Stage request have no ready_at; fill it
        // so the timeline shows when they were requested.
        DB::table('pick_tickets')
            ->whereNull('ready_at')
            ->whereNotNull('fulfillment_type')
            ->update([
                'requested_by' => DB::raw('COALESCE(requested_by, created_by)'),
                'ready_at' => DB::raw('created_at'),
            ]);
    }

    public function down(): void
    {
        DB::table('pick_tickets')->where('status', 'staged')->update(['status' => 'picked']);

        Schema::table('pick_tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('requested_by');
            $table->dropConstrainedForeignId('picked_by');
            $table->dropConstrainedForeignId('staged_by');
            $table->dropColumn(['staged_at', 'staging_location']);
        });
    }
};
