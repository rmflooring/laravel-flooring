<?php

namespace App\Console\Commands;

use App\Models\Sale;
use Illuminate\Console\Command;

/**
 * Moves Approved sales to In Progress on their first install date (any work order, not
 * cancelled, dated today or earlier). Runs every morning; also catches up existing sales
 * the first time. Work orders saved with a past/today date move their sale straight away
 * (App\Observers\SaleProgressTriggers).
 */
class MarkSalesInProgress extends Command
{
    protected $signature = 'sales:mark-in-progress {--dry-run : List them without changing anything}';

    protected $description = 'Move Approved sales whose first install date has arrived to In Progress';

    public function handle(): int
    {
        $dry = $this->option('dry-run');
        $moved = [];

        Sale::where('status', 'approved')->orderBy('id')->each(function (Sale $sale) use ($dry, &$moved) {
            if ($dry ? $sale->installHasStarted() : $sale->markInProgressIfStarted()) {
                $first = $sale->workOrders()->where('status', '<>', 'cancelled')->whereNotNull('scheduled_date')->min('scheduled_date');
                $moved[] = [$sale->sale_number, $sale->customer_name, $sale->job_name, $first ? substr($first, 0, 10) : ''];
            }
        });

        if ($moved) {
            $this->table(['Sale', 'Customer', 'Job', 'First install'], $moved);
        }
        $this->info(($dry ? 'Would move ' : 'Moved ') . count($moved) . ' sale(s) to In Progress.');

        return self::SUCCESS;
    }
}
