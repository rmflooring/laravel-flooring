<?php

namespace App\Services;

use App\Models\CustomerCredit;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\InvoiceRoom;
use App\Models\InvoiceItem;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\SaleRoom;
use Illuminate\Support\Collection;

class InvoiceService
{
    /**
     * Create a new invoice from a sale with a selected subset of sale items.
     *
     * $selectedItems = [
     *   sale_item_id => quantity_to_invoice,
     *   ...
     * ]
     */
    public function createFromSale(Sale $sale, array $invoiceData, array $selectedItems): Invoice
    {
        // Build the invoice header
        $invoice = Invoice::create([
            'sale_id'            => $sale->id,
            'payment_term_id'    => $invoiceData['payment_term_id'] ?? null,
            'status'             => 'draft',
            'due_date'           => $invoiceData['due_date'] ?? null,
            'customer_po_number' => $invoiceData['customer_po_number'] ?? null,
            'notes'              => $invoiceData['notes'] ?? null,
            'bill_to_name'       => ($invoiceData['bill_to_name'] ?? null) ?: null,
            'bill_to_address'    => ($invoiceData['bill_to_address'] ?? null) ?: null,
            'bill_to_email'      => ($invoiceData['bill_to_email'] ?? null) ?: null,
            'bill_to_customer_id'=> $invoiceData['bill_to_customer_id'] ?? null,
            'subtotal'           => 0,
            'tax_amount'         => 0,
            'grand_total'        => 0,
            'amount_paid'        => 0,
        ]);

        $taxRate = (float) ($sale->tax_rate_percent ?? 0) / 100;

        // Load sale rooms with items, maintaining sort order
        $saleRooms = $sale->rooms()->with(['items' => fn ($q) => $q->orderBy('sort_order')])->get();

        $subtotal = 0;
        $taxTotal = 0;
        $sort     = 0;

        foreach ($saleRooms as $saleRoom) {
            $roomItems = $saleRoom->items->filter(
                fn ($item) => isset($selectedItems[$item->id]) && $selectedItems[$item->id] > 0
            );

            if ($roomItems->isEmpty()) {
                continue;
            }

            $invoiceRoom = InvoiceRoom::create([
                'invoice_id'   => $invoice->id,
                'sale_room_id' => $saleRoom->id,
                'name'         => $saleRoom->room_name ?? '',
                'sort_order'   => $sort++,
            ]);

            $itemSort = 0;
            foreach ($roomItems as $saleItem) {
                $invoiceQty  = (float) $selectedItems[$saleItem->id];
                $saleItemQty = (float) $saleItem->quantity;

                // Scale the sale item's own exact line_total by the fraction of its
                // quantity being invoiced now, rather than recomputing qty * sell_price.
                // sell_price is stored rounded to 4 decimals and doesn't always multiply
                // back out to the real total when the line was priced via "reverse
                // total-to-price" auto-calc (a typed total that doesn't divide evenly
                // into a clean per-unit rate) — confirmed live 2026-09-22, Sale #60: a
                // $1290.01 typed total stored as sell_price=$3.07/unit recomputed as
                // 420 * 3.07 = $1289.40 here, 61 cents short. For a full-quantity
                // invoice (the common case) this fraction is exactly 1.0, reproducing
                // the sale item's real total exactly.
                $lineTotal = $saleItemQty > 0
                    ? round((float) $saleItem->line_total * ($invoiceQty / $saleItemQty), 2)
                    : round($invoiceQty * (float) $saleItem->sell_price, 2);

                $taxAmount  = round($lineTotal * $taxRate, 2);

                $label = $this->buildLabel($saleItem);

                InvoiceItem::create([
                    'invoice_id'      => $invoice->id,
                    'invoice_room_id' => $invoiceRoom->id,
                    'sale_item_id'    => $saleItem->id,
                    'item_type'       => $saleItem->item_type,
                    'label'           => $label,
                    'quantity'        => $invoiceQty,
                    'unit'            => $saleItem->unit ?? null,
                    'sell_price'      => $saleItem->sell_price,
                    'line_total'      => $lineTotal,
                    'tax_rate'        => $sale->tax_rate_percent ?? 0,
                    'tax_amount'      => $taxAmount,
                    'tax_group_id'    => $sale->tax_group_id,
                    'sort_order'      => $itemSort++,
                ]);

                $subtotal += $lineTotal;
            }
        }

        // Compute tax on total subtotal (not sum-of-rounded per-item amounts) to match sale total
        $taxTotal   = round($subtotal * $taxRate, 2);
        $grandTotal = round($subtotal + $taxTotal, 2);

        $invoice->update([
            'subtotal'    => round($subtotal, 2),
            'tax_amount'  => round($taxTotal, 2),
            'grand_total' => $grandTotal,
        ]);

        $this->syncSaleInvoiceStatus($sale);

        // Apply any unallocated sale deposits to this invoice
        $this->applyDepositsToInvoice($invoice, $sale);

        return $invoice->fresh();
    }

    /**
     * Apply any unallocated sale deposits to the given invoice as invoice payments, at their
     * full, true amount — a payment record must always match what was actually received, so
     * the books stay correct. If the sale was edited down after deposits were taken (or a
     * partial invoice doesn't cover the full deposit total), the invoice legitimately ends up
     * overpaid (see Invoice::is_overpaid) and the excess is separately issued to the customer
     * as a redeemable CustomerCredit, for staff to later refund or let the customer apply
     * toward future work.
     * A deposit is "unallocated" if it has no invoice_payment linked to a non-voided invoice.
     */
    public function applyDepositsToInvoice(Invoice $invoice, Sale $sale): void
    {
        // IDs of deposits already applied to a non-voided invoice for this sale
        $appliedIds = \DB::table('invoice_payments')
            ->join('invoices', 'invoices.id', '=', 'invoice_payments.invoice_id')
            ->where('invoices.sale_id', $sale->id)
            ->whereNotIn('invoices.status', ['voided'])
            ->whereNotNull('invoice_payments.sale_payment_id')
            ->pluck('invoice_payments.sale_payment_id')
            ->toArray();

        $pendingDeposits = SalePayment::where('sale_id', $sale->id)
            ->when(! empty($appliedIds), fn ($q) => $q->whereNotIn('id', $appliedIds))
            ->orderBy('payment_date')
            ->get();

        if ($pendingDeposits->isEmpty()) {
            return;
        }

        $created = collect();

        foreach ($pendingDeposits as $deposit) {
            $created[] = InvoicePayment::create([
                'invoice_id'       => $invoice->id,
                'sale_payment_id'  => $deposit->id,
                'customer_payment_id' => $deposit->customer_payment_id,
                'amount'           => $deposit->amount,
                'payment_date'     => $deposit->payment_date,
                'payment_method'   => $deposit->payment_method,
                'reference_number' => $deposit->reference_number,
                'notes'            => $deposit->notes ?: 'Deposit',
                'recorded_by'      => $deposit->recorded_by,
            ]);
        }

        $this->recalculateAfterPayment($invoice);

        $pendingTotal = round((float) $pendingDeposits->sum('amount'), 2);
        $excess       = round($pendingTotal - (float) $invoice->grand_total, 2);
        if ($excess > 0.005) {
            $this->issueOverpaymentCredit($sale, $invoice, $excess, $pendingTotal);
        }

        $this->pushAppliedDepositsToQbo($invoice, $created);
    }

    /**
     * If the invoice is already in QBO, send the deposit payments just applied to it
     * right away (split customer payments are re-pushed once each). An invoice not in
     * QBO yet gets them when it's pushed — see QboSyncService::pushInvoice().
     * Never throws: a QBO problem must not stop the invoice from being saved.
     */
    private function pushAppliedDepositsToQbo(Invoice $invoice, \Illuminate\Support\Collection $created): void
    {
        if ($created->isEmpty() || ! $invoice->fresh()?->qbo_id) {
            return;
        }

        try {
            if (! app(\App\Services\QuickBooksService::class)->isConnected()) {
                return;
            }

            app(\App\Services\CustomerPaymentService::class)->resync($created->pluck('customer_payment_id'));
            app(\App\Services\QboSyncService::class)->pushUnsyncedInvoicePayments($invoice->fresh());
        } catch (\Throwable $e) {
            \Log::error('[Invoice] Pushing applied deposits to QBO failed', ['invoice_id' => $invoice->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Issue a redeemable CustomerCredit for deposit money that exceeded this invoice's total.
     * This does not reduce the recorded payment — the full deposit stays applied to the
     * invoice (which will show as overpaid) — it's a separate, additional record of usable
     * credit. Attributed to the sale's resolved bill-to customer, mirroring
     * QboSyncService::pushInvoice()'s billTo resolution (job site -> parent -> sale's
     * free-text customer).
     */
    private function issueOverpaymentCredit(Sale $sale, Invoice $invoice, float $excess, float $depositsConsidered): void
    {
        // An explicit Bill To pick on this specific invoice wins over the sale-level default.
        $billTo = $invoice->billToCustomer ?? $sale->bill_to_customer;

        if (! $billTo) {
            return;
        }

        CustomerCredit::create([
            'customer_id'        => $billTo->id,
            'source_sale_id'     => $sale->id,
            'source_invoice_id'  => $invoice->id,
            'amount'             => $excess,
            'status'             => 'open',
            'notes'              => "Auto-issued: deposits on Sale #{$sale->sale_number} ("
                . number_format($depositsConsidered, 2)
                . ') exceeded Invoice #' . $invoice->invoice_number . "'s total ("
                . number_format((float) $invoice->grand_total, 2) . ').',
        ]);
    }

    /**
     * Recalculate invoice totals from its items and update amount_paid from payments.
     */
    public function recalculateTotals(Invoice $invoice): void
    {
        $invoice->load(['items', 'payments']);

        $subtotal  = (float) $invoice->items->sum('line_total');
        $taxTotal  = (float) $invoice->items->sum('tax_amount');
        $amountPaid = (float) $invoice->payments->sum('amount');

        $invoice->update([
            'subtotal'    => round($subtotal, 2),
            'tax_amount'  => round($taxTotal, 2),
            'grand_total' => round($subtotal + $taxTotal, 2),
            'amount_paid' => round($amountPaid, 2),
        ]);

        // Derive status from payment state (don't override voided/draft)
        if (! in_array($invoice->status, ['voided', 'draft'])) {
            $this->derivePaymentStatus($invoice);
        }

        $this->syncSaleInvoiceStatus($invoice->sale);
    }

    /**
     * After adding/removing a payment, update amount_paid and derive status.
     */
    public function recalculateAfterPayment(Invoice $invoice): void
    {
        $invoice->load('payments');
        $amountPaid = round((float) $invoice->payments->sum('amount'), 2);

        $invoice->update(['amount_paid' => $amountPaid]);
        $invoice->refresh();

        $this->derivePaymentStatus($invoice);
        $this->syncSaleInvoiceStatus($invoice->sale);
    }

    /**
     * Sync the parent sale's invoiced_total and is_fully_invoiced fields.
     * Also updates sale status to partially_invoiced or invoiced.
     */
    public function syncSaleInvoiceStatus(Sale $sale): void
    {
        $sale->load('invoices');

        $activeInvoices = $sale->invoices->whereNotIn('status', ['voided']);

        $invoicedTotal = round($activeInvoices->sum('grand_total'), 2);
        $currentTotal  = (float) $sale->grand_total;

        // Fully invoiced means the invoice covers the current sale items — not the locked amount.
        // A separate locked-shortfall alert handles cases where the approved amount was higher.
        // (a cent of rounding across several invoices still counts as fully invoiced)
        $isFullyInvoiced = $currentTotal > 0 && $invoicedTotal >= $currentTotal - 0.01;

        $sale->update([
            'invoiced_total'    => $invoicedTotal,
            'is_fully_invoiced' => $isFullyInvoiced,
        ]);

        // Update sale status — only if currently in an invoiceable state
        $invoiceableStatuses = ['approved', 'scheduled', 'in_progress', 'completed', 'partially_invoiced', 'invoiced'];

        if (in_array($sale->status, $invoiceableStatuses)) {
            if ($invoicedTotal <= 0) {
                // No active invoices — revert to approved if was invoiced/partially invoiced
                if (in_array($sale->status, ['partially_invoiced', 'invoiced'])) {
                    $sale->update(['status' => 'approved']);
                    // ...or Scheduled / In Progress, from its work orders
                    $sale->syncScheduleStatus();
                }
            } elseif ($isFullyInvoiced) {
                $sale->update(['status' => 'invoiced']);
            } else {
                $sale->update(['status' => 'partially_invoiced']);
            }
        }
    }

    /**
     * Set invoice status based on payment amount vs total.
     */
    public function derivePaymentStatus(Invoice $invoice): void
    {
        $grand      = (float) $invoice->grand_total;
        $paid       = (float) $invoice->amount_paid + (float) $invoice->creditApplications()->sum('amount');

        if ($paid <= 0) {
            // No payment — check if overdue
            $status = ($invoice->due_date && $invoice->due_date->isPast()) ? 'overdue' : 'sent';
        } elseif ($paid >= $grand) {
            $status = 'paid';
        } else {
            $status = 'partially_paid';
        }

        $invoice->update(['status' => $status]);
    }

    /**
     * Returns how much quantity of a given sale_item_id has already been invoiced
     * across all non-voided invoices for the sale.
     */
    public function getInvoicedQtyBySaleItem(Sale $sale): array
    {
        $results = \DB::table('invoice_items')
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->where('invoices.sale_id', $sale->id)
            ->whereNotIn('invoices.status', ['voided'])
            ->whereNull('invoices.deleted_at')
            ->whereNotNull('invoice_items.sale_item_id')
            ->selectRaw('invoice_items.sale_item_id, SUM(invoice_items.quantity) as invoiced_qty')
            ->groupBy('invoice_items.sale_item_id')
            ->pluck('invoiced_qty', 'sale_item_id')
            ->toArray();

        return array_map('floatval', $results);
    }

    /**
     * Build a human-readable label for an invoice item from a sale item.
     */
    private function buildLabel($saleItem): string
    {
        if ($saleItem->item_type === 'material') {
            $parts = array_filter([
                $saleItem->product_type,
                $saleItem->manufacturer,
                $saleItem->style,
                $saleItem->color_item_number,
            ]);
            return implode(' — ', $parts) ?: 'Material';
        }

        if ($saleItem->item_type === 'labour') {
            $labType = trim($saleItem->labour_type ?? '');
            $desc    = trim($saleItem->description ?? '');
            return ($labType && $desc) ? "{$labType} — {$desc}" : ($labType ?: ($desc ?: 'Labour'));
        }

        if ($saleItem->item_type === 'freight') {
            return $saleItem->freight_description ?: 'Freight';
        }

        return $saleItem->label ?? 'Item';
    }
}
