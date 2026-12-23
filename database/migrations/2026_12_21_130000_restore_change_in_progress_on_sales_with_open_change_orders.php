<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Saving the sale edit form during a change order used to drop the sale from
 * Change In Progress to Open (the status dropdown had no such option), which then
 * let POs and work orders be made for unapproved changes. Put any sale that still
 * has a draft/sent change order back to Change In Progress.
 */
return new class extends Migration
{
    public function up(): void
    {
        $saleIds = DB::table('sale_change_orders')
            ->whereIn('status', ['draft', 'sent'])
            ->pluck('sale_id')
            ->unique();

        $fixed = DB::table('sales')
            ->whereIn('id', $saleIds)
            ->whereNull('deleted_at')
            ->where('status', '<>', 'change_in_progress')
            ->get(['id', 'sale_number', 'status']);

        foreach ($fixed as $sale) {
            DB::table('sales')->where('id', $sale->id)->update(['status' => 'change_in_progress', 'updated_at' => now()]);
            Log::info('[Migration] sale restored to Change In Progress', ['sale_id' => $sale->id, 'sale_number' => $sale->sale_number, 'was' => $sale->status]);
        }
    }

    public function down(): void
    {
        // Data repair; nothing to undo.
    }
};
