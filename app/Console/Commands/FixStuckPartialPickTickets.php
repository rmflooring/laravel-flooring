<?php

namespace App\Console\Commands;

use App\Models\PickTicket;
use App\Services\PickTicketService;
use Illuminate\Console\Command;

/**
 * One-off repair: pick tickets showing "Partially Delivered" although every line
 * is fully delivered, left behind by a float rounding bug in
 * PickTicketService::deliver() (fixed 2026-12-03). Finishes each one the way its
 * last delivery should have: status delivered, stock reservations released,
 * linked POs moved to delivered. Safe to re-run.
 */
class FixStuckPartialPickTickets extends Command
{
    protected $signature = 'pick-tickets:fix-stuck-partial {--dry-run : List the tickets without changing anything}';

    protected $description = 'Mark pick tickets stuck at Partially Delivered as Delivered when every line is fully delivered';

    public function handle(PickTicketService $service): int
    {
        $tickets = PickTicket::with(['items', 'sale'])
            ->where('status', 'partially_delivered')
            ->orderBy('id')
            ->get()
            ->filter(fn (PickTicket $pt) => $pt->items->isNotEmpty() && $pt->items->every(
                fn ($i) => (float) $i->delivered_qty + 0.005 >= (float) $i->quantity
            ));

        if ($tickets->isEmpty()) {
            $this->info('No stuck pick tickets found.');
            return self::SUCCESS;
        }

        $this->table(
            ['PT #', 'ID', 'Sale #', 'First delivery'],
            $tickets->map(fn (PickTicket $pt) => [
                $pt->pt_number,
                $pt->id,
                $pt->sale?->sale_number ?? '—',
                $pt->delivered_at?->format('Y-m-d') ?? '—',
            ])->all()
        );

        if ($this->option('dry-run')) {
            $this->info($tickets->count() . ' stuck pick ticket(s). Dry run — nothing changed.');
            return self::SUCCESS;
        }

        $fixed = 0;
        foreach ($tickets as $pt) {
            if ($service->completeIfFullyDelivered($pt)) {
                $fixed++;
            }
        }

        $this->info("Marked {$fixed} pick ticket(s) as Delivered.");

        return self::SUCCESS;
    }
}
