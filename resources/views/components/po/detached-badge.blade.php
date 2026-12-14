@props(['item', 'po' => null])
{{-- Shows when a sale PO line no longer matches anything on the sale (e.g. the product was changed there). --}}
@php
    if ($po && ! $item->relationLoaded('purchaseOrder')) {
        $item->setRelation('purchaseOrder', $po);
    }
@endphp
@if ($item->isDetachedFromSale())
    <span {{ $attributes->merge(['class' => 'mt-1 inline-flex items-center gap-1 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900/40 dark:text-amber-200']) }}
          title="This line doesn't match anything on the sale any more, usually because the product was changed there. Receiving it won't reserve the stock for this job or make a pick ticket. Add the new product from the sale and delete this line.">
        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.007v.008H12v-.008z"/></svg>
        No longer on the sale
    </span>
@endif
