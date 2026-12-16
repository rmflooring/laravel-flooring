<?php

namespace App\Console\Commands;

use App\Models\Sale;
use Illuminate\Console\Command;

/**
 * Sets Approved / Scheduled sales from their work orders (Scheduled once any has an install
 * date, In Progress on the first install date, Approved if none is dated). Runs every night
 * so install dates arriving move sales on; also the one-off catch-up for existing sales.
 * Work order edits move their sale straight away (App\Observers\SaleProgressTriggers).
 */
class SyncSalesWorkStatus extends Command
{
    protected $signature = 'sales:sync-work-status {--dry-run : List them without changing anything}';

    protected $description = 'Set Approved / Scheduled / In Progress on sales from their work orders\' install dates';

    public function handle(): int
    {
        $dry = $this->option('dry-run');
        $moved = [];

        Sale::whereIn('status', ['approved', 'scheduled'])->orderBy('id')->each(function (Sale $sale) use ($dry, &$moved) {
            $was = $sale->status;
            $now = $dry ? $sale->scheduleStatusChange() : $sale->syncScheduleStatus();
            if ($now) {
                $first = $sale->workOrders()->where('status', '<>', 'cancelled')->whereNotNull('scheduled_date')->min('scheduled_date');
                $moved[] = [$sale->sale_number, $sale->customer_name, $sale->job_name, $was, $now, $first ? substr($first, 0, 10) : ''];
            }
        });

        if ($moved) {
            $this->table(['Sale', 'Customer', 'Job', 'Was', 'Now', 'First install'], $moved);
        }
        $this->info(($dry ? 'Would change ' : 'Changed ') . count($moved) . ' sale(s).');

        return self::SUCCESS;
    }
}
