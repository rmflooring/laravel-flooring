<?php

namespace App\Observers;

use App\Models\Sale;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Log;

/**
 * An Approved sale moves to In Progress on its first install date. Every morning
 * `sales:mark-in-progress` does it for work orders whose date has arrived; this catches a
 * work order saved with a date of today or earlier, so the sale doesn't wait until morning.
 * See Sale::installHasStarted().
 */
class SaleProgressTriggers
{
    public static function register(): void
    {
        WorkOrder::saved(function (WorkOrder $wo) {
            if (! $wo->sale_id || ! $wo->scheduled_date || $wo->status === 'cancelled'
                || $wo->scheduled_date->copy()->startOfDay()->gt(now()->startOfDay())) {
                return;
            }

            try {
                Sale::find($wo->sale_id)?->markInProgressIfStarted();
            } catch (\Throwable $e) {
                // Never let this stop the work order from saving
                Log::warning('[Sale] could not move to In Progress', ['sale_id' => $wo->sale_id, 'message' => $e->getMessage()]);
            }
        });
    }
}
