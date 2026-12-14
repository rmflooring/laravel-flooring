{{-- PO lines (not yet received) that no longer match anything on this sale --}}
@php $detachedPoLines = \App\Models\PurchaseOrderItem::detachedForSale($sale->id); @endphp
@if ($detachedPoLines->isNotEmpty())
    <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/20 dark:text-amber-200">
        <p class="font-semibold">
            {{ $detachedPoLines->count() === 1 ? 'A purchase order line no longer matches' : $detachedPoLines->count() . ' purchase order lines no longer match' }} anything on this sale
        </p>
        <p class="mt-1 text-xs">
            Usually the product was changed on the sale after it was ordered. Until it's fixed, receiving these won't reserve the stock for this job.
            On the PO, add the new product from "Add Items from Sale" and delete the old line (or change the order with the vendor).
        </p>
        <ul class="mt-2 space-y-1">
            @foreach ($detachedPoLines->groupBy('purchase_order_id') as $lines)
                @php $po = $lines->first()->purchaseOrder; @endphp
                <li>
                    @can('edit purchase orders')
                        <a href="{{ route('pages.purchase-orders.edit', $po) }}" class="font-semibold underline">PO {{ $po->po_number }}</a>
                    @else
                        <a href="{{ route('pages.purchase-orders.show', $po) }}" class="font-semibold underline">PO {{ $po->po_number }}</a>
                    @endcan
                    <span class="text-xs">({{ ucfirst($po->status) }})</span>:
                    {{ $lines->map(fn ($l) => $l->item_name . ' — ' . (float) $l->quantity . ' ' . $l->unit)->implode('; ') }}
                </li>
            @endforeach
        </ul>
    </div>
@endif
