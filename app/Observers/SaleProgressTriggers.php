<?php

namespace App\Observers;

use App\Models\Sale;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\Log;

/**
 * Keeps an Approved / Scheduled sale's status in step with its work orders whenever one is
 * saved, deleted or restored: Scheduled once any has an install date, In Progress once the
 * first install date arrives, back to Approved if none is dated any more. The nightly
 * `sales:sync-work-status` handles install dates arriving with no edit.
 * See Sale::scheduleStatusChange().
 */
class SaleProgressTriggers
{
    public static function register(): void
    {
        $sync = function (WorkOrder $wo) {
            if (! $wo->sale_id) {
                return;
            }

            try {
                Sale::find($wo->sale_id)?->syncScheduleStatus();
            } catch (\Throwable $e) {
                // Never let this stop the work order from saving
                Log::warning('[Sale] could not sync status from work orders', ['sale_id' => $wo->sale_id, 'message' => $e->getMessage()]);
            }
        };

        WorkOrder::saved($sync);
        WorkOrder::deleted($sync);
        WorkOrder::restored($sync);
    }
}
