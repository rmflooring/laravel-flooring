<?php

namespace App\Console\Commands;

use App\Models\Sale;
use App\Services\InvoiceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * One-off catch-up: re-applies the invoicing rule (Partially Invoiced / Invoiced, from the
 * invoices' total against the sale's total) to every sale that has invoices. New invoices,
 * payments, voids and change orders keep it up to date by themselves.
 */
class SyncSaleInvoiceStatus extends Command
{
    protected $signature = 'sales:sync-invoice-status {--dry-run : Show what would change without saving}';

    protected $description = 'Set Partially Invoiced / Invoiced on sales from their invoices (catch-up)';

    public function handle(InvoiceService $invoices): int
    {
        $dry = $this->option('dry-run');
        $changed = [];

        Sale::whereHas('invoices')->orderBy('id')->each(function (Sale $sale) use ($invoices, $dry, &$changed) {
            $before = $sale->status;

            DB::beginTransaction();
            $invoices->syncSaleInvoiceStatus($sale);
            $after = $sale->fresh()->status;
            $dry ? DB::rollBack() : DB::commit();

            if ($after !== $before) {
                $changed[] = [$sale->sale_number, $sale->customer_name, $before, $after, number_format((float) $sale->grand_total, 2), number_format((float) $sale->fresh()->invoiced_total, 2)];
            }
        });

        if ($changed) {
            $this->table(['Sale', 'Customer', 'Was', 'Now', 'Sale total', 'Invoiced'], $changed);
        }
        $this->info(($dry ? 'Would change ' : 'Changed ') . count($changed) . ' sale(s).');

        return self::SUCCESS;
    }
}
