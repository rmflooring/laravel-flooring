<x-admin-layout>

<div class="py-6">

    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
		
		@if (session('success'))
    <div class="mb-4 rounded-lg border border-green-200 bg-green-100 px-4 py-3 text-green-800">
        {{ session('success') }}
    </div>
@endif
		
		@php
    $saveUrl = $recordType === 'estimate'
        ? route('pages.estimates.profits.save-costs', $record->id)
        : route('pages.sales.profits.save-costs', $record->id);
@endphp

<form id="profit-costs-form" method="POST" action="{{ $saveUrl }}">
    @csrf

{{-- Page Header --}}
<div class="flex items-start justify-between mb-6">

    <div>
        <h1 class="text-2xl font-bold text-gray-900">

            @if($recordType === 'estimate')
                Estimate Profit Analysis
            @else
                Sale Profit Analysis
            @endif

        </h1>

        <p class="text-sm text-gray-600 mt-1">
            @if($recordType === 'estimate')
                Estimate #: <span class="font-semibold">{{ $record->estimate_number ?? $record->id }}</span>
            @else
                Sale #: <span class="font-semibold">{{ $record->sale_number ?? $record->id }}</span>
            @endif
        </p>
    </div>

    <div class="flex items-center gap-2">

    @if($recordType === 'estimate')
        <a href="{{ route('pages.estimates.edit', $record->id) }}"
           class="inline-flex items-center rounded-lg bg-gray-200 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-300">
            Back to Estimate
        </a>
    @else
        <a href="{{ route('pages.sales.edit', $record->id) }}"
           class="inline-flex items-center rounded-lg bg-gray-200 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-300">
            Back to Sale
        </a>
    @endif

    <button
        type="submit"
        id="save-profit-costs-btn"
        class="inline-flex items-center rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700"
    >
        Save Costs
    </button>

</div>

</div>      
				{{-- Overall Profit Summary panel --}}
		@php
    $totalSell = $rooms->sum(fn($room) =>
        $room->items->sum(fn($item) => (float) ($item->line_total ?? 0))
    );

    $totalCost = $rooms->sum(fn($room) =>
        $room->items->sum(function ($item) {
            $savedCost = (float)($item->cost_price ?? 0);
            if ($savedCost == 0) {
                $catalogCost = (float)($item->productStyle?->cost_price ?? 0);
                if ($catalogCost == 0) {
                    $catalogCost = (float)($item->sourceEstimateItem?->productStyle?->cost_price ?? 0);
                }
                $savedCost = $catalogCost;
            }
            $qty = (float)(($item->order_qty ?? 0) ?: ($item->quantity ?? 0));
            return $qty > 0 ? round($qty * $savedCost, 2) : $savedCost;
        })
    );

    $totalVendorCredit = isset($vendorCredits) ? $vendorCredits->sum(fn($c) => (float) $c->line_total) : 0;

    // Map of sale_item_id => total credit for that item (used by JS per-row)
    $vendorCreditBySaleItem = isset($vendorCredits)
        ? $vendorCredits->groupBy('sale_item_id')->map(fn($g) => round($g->sum('line_total'), 2))
        : collect();

    $totalBillSurcharges = isset($billSurcharges) ? $billSurcharges->sum(fn($s) => (float) $s->line_total) : 0;

    $totalProfit = $totalSell - $totalCost + $totalVendorCredit - $totalBillSurcharges;

    $profitMargin = $totalSell > 0
        ? ($totalProfit / $totalSell) * 100
        : 0;

    // Cost card: line costs net of vendor credits. Bill surcharges get their own
    // card, so Sell − Cost − Surcharges = Profit reads straight across.
    $summaryCost = $totalCost - $totalVendorCredit;
    $hasSurcharges = $totalBillSurcharges > 0;
@endphp

<div class="bg-white shadow rounded-lg p-6 mb-6">

    <h2 class="text-lg font-semibold text-gray-900 mb-4">
        Profit Summary
    </h2>

    {{-- Column count inline: the compiled Tailwind CSS has no plain grid-cols-5, so the class did nothing and the cards stacked --}}
    <div class="grid gap-6 text-sm" style="grid-template-columns: repeat({{ $hasSurcharges ? 5 : 4 }}, minmax(0, 1fr));">

        <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
            <p class="text-gray-500">Total Sell</p>
            <p class="text-lg font-semibold" data-summary-sell>
                ${{ number_format($totalSell, 2) }}
            </p>
        </div>

        <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
            <p class="text-gray-500">Total Cost</p>
            <p class="text-lg font-semibold" data-summary-cost>
                ${{ number_format($summaryCost, 2) }}
            </p>
        </div>

        @if ($hasSurcharges)
        {{-- Freight / fuel / other charges from vendor bills; see the Bill Surcharges card below --}}
        <div class="rounded-lg border p-4" style="background:#fffbeb; border-color:#fcd34d;">
            <p style="color:#92400e;">Surcharges</p>
            <p class="text-lg font-semibold" style="color:#92400e;" data-summary-surcharges>
                ${{ number_format($totalBillSurcharges, 2) }}
            </p>
            <p class="mt-0.5 text-xs" style="color:#b45309;">Included in profit &amp; margin</p>
        </div>
        @endif

        <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
            <p class="text-gray-500">Total Profit</p>
            <p class="text-lg font-semibold text-green-600" data-summary-profit>
                ${{ number_format($totalProfit, 2) }}
            </p>
        </div>

        <div class="bg-gray-50 border border-gray-200 rounded-lg p-4">
            <p class="text-gray-500">Profit Margin</p>
            <p class="text-lg font-semibold" data-summary-margin>
                {{ number_format($profitMargin, 2) }}%
            </p>
        </div>

    </div>

</div>
		
        <div class="bg-white shadow rounded-lg p-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">Rooms</h2>

            @if(isset($rooms) && $rooms->count())
                <div class="space-y-3">
                    @foreach($rooms as $room)
                        @php
                            $roomItemIds = $room->items->pluck('id');
                            $roomVendorCredit = isset($vendorCreditBySaleItem)
                                ? $roomItemIds->sum(fn($id) => (float) ($vendorCreditBySaleItem[$id] ?? 0))
                                : 0;
                        @endphp
                        <div class="border rounded-lg p-4" data-room-card data-room-vendor-credit="{{ $roomVendorCredit }}">
                            <h3 class="font-semibold text-gray-800">
                                {{ $room->room_name ?: 'Unnamed Room' }}
                            </h3>

                            <p class="text-sm text-gray-500 mb-3">
                                Room ID: {{ $room->id }} | Items in room: {{ $room->items->count() }}
                            </p>

                            @if($room->items->count())
                                <div class="overflow-x-auto">
                                    <table class="min-w-full text-sm border border-gray-200">
                                        <thead class="bg-gray-50">
                                            <tr>
                                                <th class="px-3 py-2 text-left border-b">Type</th>
                                                <th class="px-3 py-2 text-left border-b">Description</th>
                                                <th class="px-3 py-2 text-right border-b">Qty</th>
                                                <th class="px-3 py-2 text-left border-b">Unit</th>
                                                <th class="px-3 py-2 text-right border-b">Sell</th>
												<th class="px-3 py-2 text-right border-b">Line Total</th>
												<th class="px-3 py-2 text-right border-b">Cost</th>
												<th class="px-3 py-2 text-right border-b">Cost Total</th>
												<th class="px-3 py-2 text-right border-b">Profit</th>
												<th class="px-3 py-2 text-right border-b">Margin</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($room->items->sortBy(fn($i) => ['material' => 0, 'freight' => 1, 'labour' => 2][$i->item_type] ?? 3) as $item)
                                                <tr
													class="odd:bg-white even:bg-gray-50"
													data-profit-row
													data-item-id="{{ $item->id }}"
												>
                                                    <td class="px-3 py-2 border-b">
                                                        {{ ucfirst($item->item_type ?? '') }}
                                                    </td>

                                                    <td class="px-3 py-2 border-b">
                                                        @if(($item->item_type ?? '') === 'material')
                                                            {{ $item->product_type }}{{ $item->style ? ' - '.$item->style : '' }}{{ $item->color_item_number ? ' - '.$item->color_item_number : '' }}
                                                        @elseif(($item->item_type ?? '') === 'labour')
                                                            {{ $item->labour_type }}{{ $item->description ? ' - '.$item->description : '' }}
                                                        @elseif(($item->item_type ?? '') === 'freight')
                                                            {{ $item->freight_description }}
                                                        @else
                                                            -
                                                        @endif
                                                    </td>

                                                    @php
														$effectiveQty = (float)(($item->order_qty ?? 0) ?: ($item->quantity ?? 0));
													@endphp
                                                    <td
														class="px-3 py-2 text-right border-b"
														data-qty="{{ $effectiveQty }}"
													>
														{{ rtrim(rtrim(number_format($effectiveQty, 2), '0'), '.') }}
													</td>

                                                    <td class="px-3 py-2 border-b">
                                                        {{ $item->unit }}
                                                    </td>

                                                    <td class="px-3 py-2 text-right border-b">
                                                        ${{ number_format((float)($item->sell_price ?? 0), 2) }}
                                                    </td>

                                                    <td
														class="px-3 py-2 text-right border-b"
														data-line-total
														data-value="{{ (float)($item->line_total ?? 0) }}"
													>
														${{ number_format((float)($item->line_total ?? 0), 2) }}
													</td>

                                                    <td class="px-3 py-2 text-right border-b">
@php
    $displayCost = (float)($item->cost_price ?? 0);
    if ($displayCost == 0) {
        // Try direct product style link
        $catalogCost = (float)($item->productStyle?->cost_price ?? 0);
        // For sale items, fall back through source estimate item's style
        if ($catalogCost == 0 && $recordType === 'sale') {
            $catalogCost = (float)($item->sourceEstimateItem?->productStyle?->cost_price ?? 0);
        }
        $displayCost = $catalogCost;
    }
@endphp
    <input
    type="text"
    inputmode="decimal"
    name="items[{{ $item->id }}][cost_price]"
    value="{{ number_format($displayCost, 2, '.', '') }}"
    class="w-24 rounded-md border-gray-300 text-sm text-right profit-cost-input"
    onblur="if(this.value!==''&&!isNaN(parseFloat(this.value)))this.value=parseFloat(this.value).toFixed(2)"
>
    <input
        type="hidden"
        name="items[{{ $item->id }}][id]"
        value="{{ $item->id }}"
    >
</td>

                                                    @php
    $lineTotal = (float)($item->line_total ?? 0);
    $qty = (float)(($item->order_qty ?? 0) ?: ($item->quantity ?? 0));
    $displayCostTotal = $qty > 0 ? round($qty * $displayCost, 2) : $displayCost;
    $displayProfit = $lineTotal - $displayCostTotal;
    $displayMargin = $lineTotal > 0 ? ($displayProfit / $lineTotal) * 100 : 0;
@endphp
                                                    <td
														class="px-3 py-2 text-right border-b"
														data-cost-total
														data-value="{{ $displayCostTotal }}"
													>
														${{ number_format($displayCostTotal, 2) }}
													</td>
													<td
														class="px-3 py-2 text-right border-b"
														data-profit
													>
														${{ number_format($displayProfit, 2) }}
													</td>
													<td
														class="px-3 py-2 text-right border-b"
														data-margin
													>
														{{ number_format($displayMargin, 2) }}%
													</td>
                                                </tr>
                                            @endforeach                                        </tbody>
                                       <tfoot class="bg-gray-100 font-semibold">
    @php
        $roomSellTotal = $room->items->sum(fn($item) => (float) ($item->line_total ?? 0));
        $roomCostTotal = $room->items->sum(function ($item) {
            $savedCost = (float)($item->cost_price ?? 0);
            if ($savedCost == 0) {
                $catalogCost = (float)($item->productStyle?->cost_price ?? 0);
                if ($catalogCost == 0) {
                    $catalogCost = (float)($item->sourceEstimateItem?->productStyle?->cost_price ?? 0);
                }
                $savedCost = $catalogCost;
            }
            $qty = (float)(($item->order_qty ?? 0) ?: ($item->quantity ?? 0));
            return $qty > 0 ? round($qty * $savedCost, 2) : $savedCost;
        });
        $roomProfitTotal = $roomSellTotal - $roomCostTotal + $roomVendorCredit;
        $roomMargin = $roomSellTotal > 0 ? ($roomProfitTotal / $roomSellTotal) * 100 : 0;
    @endphp

    <tr>
        <td colspan="8" class="px-3 py-2 text-right border-t">Room Sell Total</td>
        <td class="px-3 py-2 text-right border-t" data-room-sell-total data-value="{{ $roomSellTotal }}">
            ${{ number_format($roomSellTotal, 2) }}
        </td>
        <td class="px-3 py-2 border-t"></td>
    </tr>

    <tr>
        <td colspan="8" class="px-3 py-2 text-right border-t">Room Cost Total</td>
        <td class="px-3 py-2 text-right border-t" data-room-cost-total data-value="{{ $roomCostTotal }}">
            ${{ number_format($roomCostTotal, 2) }}
        </td>
        <td class="px-3 py-2 border-t"></td>
    </tr>

    @if ($roomVendorCredit > 0)
    <tr class="text-green-700">
        <td colspan="8" class="px-3 py-2 text-right border-t font-medium">Vendor Credit</td>
        <td class="px-3 py-2 text-right border-t font-semibold" data-room-vendor-credit-display data-value="{{ $roomVendorCredit }}">
            −${{ number_format($roomVendorCredit, 2) }}
        </td>
        <td class="px-3 py-2 border-t"></td>
    </tr>
    @endif

    <tr>
        <td colspan="8" class="px-3 py-2 text-right border-t">Room Profit</td>
        <td class="px-3 py-2 text-right border-t" data-room-profit data-value="{{ $roomProfitTotal }}">
            ${{ number_format($roomProfitTotal, 2) }}
        </td>
        <td class="px-3 py-2 border-t"></td>
    </tr>

    <tr>
        <td colspan="9" class="px-3 py-2 text-right border-t">Room Margin</td>
        <td class="px-3 py-2 text-right border-t" data-room-margin data-value="{{ $roomMargin }}">
            {{ number_format($roomMargin, 2) }}%
        </td>
    </tr>
</tfoot>
                                    </table>
                                </div>
                            @else
                                <p class="text-sm text-gray-500">No items in this room.</p>
                            @endif
                        </div>
                    @endforeach
                </div>
            @else
                <p class="text-gray-500">No rooms found for this record.</p>
            @endif
        </div>

        {{-- Hidden elements for JS totals --}}
        <div data-total-vendor-credit="{{ $totalVendorCredit }}" style="display:none"></div>
        <div data-total-bill-surcharges="{{ $totalBillSurcharges }}" style="display:none"></div>

        {{-- Vendor Credits card (sales only, when credits exist) --}}
        @if (isset($vendorCredits) && $vendorCredits->isNotEmpty())
        <div class="bg-white shadow rounded-lg p-6 border-l-4 border-green-500">
            <h2 class="text-base font-semibold text-gray-900 mb-1">Vendor Credits</h2>
            <p class="text-sm text-gray-500 mb-4">Cost credits applied from resolved Return to Vendor (RTV) records.</p>

            <div class="overflow-x-auto">
                <table class="min-w-full text-sm border border-gray-200">
                    <thead class="bg-green-50">
                        <tr>
                            <th class="px-3 py-2 text-left border-b text-green-800">RTV #</th>
                            <th class="px-3 py-2 text-left border-b text-green-800">Sale Item</th>
                            <th class="px-3 py-2 text-right border-b text-green-800">Qty Returned</th>
                            <th class="px-3 py-2 text-right border-b text-green-800">Unit Cost</th>
                            <th class="px-3 py-2 text-right border-b text-green-800">Credit Value</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($vendorCredits as $credit)
                        <tr class="odd:bg-white even:bg-green-50/40">
                            <td class="px-3 py-2 border-b">
                                @if ($credit->inventoryReturn)
                                    <a href="{{ route('pages.inventory.rtv.show', $credit->inventoryReturn) }}"
                                       class="text-green-700 hover:underline font-mono">
                                        {{ $credit->inventoryReturn->return_number }}
                                    </a>
                                @else
                                    —
                                @endif
                            </td>
                            <td class="px-3 py-2 border-b text-gray-700">
                                {{ $credit->item_name_resolved }}
                                @if ($credit->saleItem)
                                    <div class="text-xs text-gray-400">
                                        {{ $credit->saleItem->style ?? $credit->saleItem->description ?? $credit->saleItem->freight_description ?? '' }}
                                    </div>
                                @endif
                            </td>
                            <td class="px-3 py-2 border-b text-right text-gray-700">
                                {{ rtrim(rtrim(number_format((float) $credit->quantity_returned, 2), '0'), '.') }}
                                <span class="text-xs text-gray-400">{{ $credit->unit_resolved }}</span>
                            </td>
                            <td class="px-3 py-2 border-b text-right text-gray-600">
                                ${{ number_format((float) $credit->unit_cost, 2) }}
                            </td>
                            <td class="px-3 py-2 border-b text-right font-semibold text-green-700">
                                +${{ number_format((float) $credit->line_total, 2) }}
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-green-50 font-semibold">
                        <tr>
                            <td colspan="4" class="px-3 py-2 text-right border-t text-green-800">Total Vendor Credit</td>
                            <td class="px-3 py-2 text-right border-t text-green-700 text-base">
                                +${{ number_format($totalVendorCredit, 2) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        @endif

        {{-- Bill Surcharges card (sales only, when surcharges exist) --}}
        @if (isset($billSurcharges) && $billSurcharges->isNotEmpty())
        <div class="bg-white shadow rounded-lg p-6 border-l-4 border-amber-500">
            <h2 class="text-base font-semibold text-gray-900 mb-1">Bill Surcharges</h2>
            <p class="text-sm text-gray-500 mb-4">Fuel, freight, or other charges recorded on vendor bills linked to this sale's purchase orders.</p>

            <div class="overflow-x-auto">
                <table class="min-w-full text-sm border border-gray-200">
                    <thead class="bg-amber-50">
                        <tr>
                            <th class="px-3 py-2 text-left border-b text-amber-800">Bill / PO</th>
                            <th class="px-3 py-2 text-left border-b text-amber-800">Charge</th>
                            <th class="px-3 py-2 text-left border-b text-amber-800">Type</th>
                            <th class="px-3 py-2 text-right border-b text-amber-800">Amount</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php $chargeLabels = ['fuel' => 'Fuel Surcharge', 'freight' => 'Freight / Delivery', 'other' => 'Other']; @endphp
                        @foreach ($billSurcharges as $surcharge)
                        <tr class="odd:bg-white even:bg-amber-50/40">
                            <td class="px-3 py-2 border-b">
                                <a href="{{ route('admin.bills.show', $surcharge->bill) }}"
                                   class="text-amber-700 hover:underline font-mono">
                                    #{{ $surcharge->bill->reference_number }}
                                </a>
                                @if ($surcharge->bill->purchaseOrder)
                                    <div class="text-xs text-gray-400">PO #{{ $surcharge->bill->purchaseOrder->po_number }}</div>
                                @endif
                            </td>
                            <td class="px-3 py-2 border-b text-gray-700">{{ $surcharge->item_name }}</td>
                            <td class="px-3 py-2 border-b">
                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-xs font-medium bg-amber-100 text-amber-800">
                                    {{ $chargeLabels[$surcharge->charge_type] ?? $surcharge->charge_type }}
                                </span>
                            </td>
                            <td class="px-3 py-2 border-b text-right font-semibold text-amber-700">
                                +${{ number_format((float) $surcharge->line_total, 2) }}
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot class="bg-amber-50 font-semibold">
                        <tr>
                            <td colspan="3" class="px-3 py-2 text-right border-t text-amber-800">Total Bill Surcharges</td>
                            <td class="px-3 py-2 text-right border-t text-amber-700 text-base">
                                +${{ number_format($totalBillSurcharges, 2) }}
                            </td>
                        </tr>
                    </tfoot>
                </table>
            </div>
        </div>
        @endif

	</form>

    </div>

</div>

	<script>
// Vendor credit amounts keyed by sale_item_id (from PHP)
const vendorCreditBySaleItem = @json($vendorCreditBySaleItem ?? []);

document.addEventListener('DOMContentLoaded', function () {
    function formatMoney(value) {
        return '$' + (parseFloat(value || 0).toFixed(2));
    }

    function formatPercent(value) {
        return (parseFloat(value || 0).toFixed(2)) + '%';
    }

    function setMarginColor(cell, margin) {
    cell.style.color = '';

    if (margin < 20) {
        cell.style.color = '#dc2626';
    } else if (margin <= 38) {
        cell.style.color = '#d97706';
    } else {
        cell.style.color = '#16a34a';
    }
}

    function setProfitColor(cell, margin) {
    cell.style.color = '';

    if (margin < 20) {
        cell.style.color = '#dc2626';
    } else if (margin <= 38) {
        cell.style.color = '#d97706';
    } else {
        cell.style.color = '#16a34a';
    }
}

    function recalculateRow(row) {
        const qtyCell = row.querySelector('[data-qty]');
        const lineTotalCell = row.querySelector('[data-line-total]');
        const costInput = row.querySelector('.profit-cost-input');
        const costTotalCell = row.querySelector('[data-cost-total]');
        const profitCell = row.querySelector('[data-profit]');
        const marginCell = row.querySelector('[data-margin]');

        if (!qtyCell || !lineTotalCell || !costInput || !costTotalCell || !profitCell || !marginCell) {
            return;
        }
		
	function recalculateRoom(roomCard) {
    let sellTotal = 0;
    let costTotal = 0;

    const rows = roomCard.querySelectorAll('[data-profit-row]');

    rows.forEach(row => {
        const lineTotalCell = row.querySelector('[data-line-total]');
        const costTotalCell = row.querySelector('[data-cost-total]');

        if (!lineTotalCell || !costTotalCell) return;

        const lineTotal = parseFloat(lineTotalCell.dataset.value || 0);
        const costTotalValue = parseFloat(costTotalCell.dataset.value || 0);

        sellTotal += lineTotal;
        costTotal += costTotalValue;
    });

    // Factor in vendor credit at room level — cost stays as raw, profit improves by credit
    const roomCredit = parseFloat(roomCard.dataset.roomVendorCredit || 0);
    const profit = sellTotal - costTotal + roomCredit;
    const margin = sellTotal > 0 ? (profit / sellTotal) * 100 : 0;

    // Update vendor credit display cell if present
    const creditDisplayCell = roomCard.querySelector('[data-room-vendor-credit-display]');
    if (creditDisplayCell && roomCredit > 0) {
        creditDisplayCell.textContent = '−$' + roomCredit.toFixed(2);
        creditDisplayCell.dataset.value = roomCredit;
    }

    const sellCell = roomCard.querySelector('[data-room-sell-total]');
    const costCell = roomCard.querySelector('[data-room-cost-total]');
    const profitCell = roomCard.querySelector('[data-room-profit]');
    const marginCell = roomCard.querySelector('[data-room-margin]');

    if (sellCell) {
    sellCell.textContent = formatMoney(sellTotal);
    sellCell.dataset.value = sellTotal;
}

if (costCell) {
    costCell.textContent = formatMoney(costTotal);
    costCell.dataset.value = costTotal;
}

if (profitCell) {
    profitCell.textContent = formatMoney(profit);
    profitCell.dataset.value = profit;
}

if (marginCell) {
    marginCell.textContent = formatPercent(margin);
    marginCell.dataset.value = margin;
}
}

        const qty = parseFloat(qtyCell.dataset.qty || 0);
        const lineTotal = parseFloat(lineTotalCell.dataset.value || 0);
        const costPrice = parseFloat(costInput.value || 0);

        const costTotal = qty * costPrice;
        const profit = lineTotal - costTotal;
        const margin = lineTotal > 0 ? (profit / lineTotal) * 100 : 0;

        costTotalCell.dataset.value = costTotal;
        costTotalCell.textContent = formatMoney(costTotal);

        profitCell.textContent = formatMoney(profit);
        marginCell.textContent = formatPercent(margin);

        setProfitColor(profitCell, margin);
        setMarginColor(marginCell, margin);
		
		const roomCard = row.closest('[data-room-card]');
if (roomCard) {
    recalculateRoom(roomCard);
    updateProfitSummaryHeader();
}
    }

    document.querySelectorAll('[data-profit-row]').forEach(function (row) {
        const input = row.querySelector('.profit-cost-input');

        if (input) {
            input.addEventListener('input', function () {
                recalculateRow(row);
            });

            recalculateRow(row);
        }
    });
});
		

function updateProfitSummaryHeader() {

    let totalSell = 0;
    let totalProfit = 0;
    let totalCost = 0;

    document.querySelectorAll('[data-room-card]').forEach(function(room){
        totalSell   += parseFloat(room.querySelector('[data-room-sell-total]')?.dataset.value || 0);
        totalCost   += parseFloat(room.querySelector('[data-room-cost-total]')?.dataset.value || 0);
        totalProfit += parseFloat(room.querySelector('[data-room-profit]')?.dataset.value || 0);
    });

    // Bill surcharges are a sale-level cost, subtracted from profit. The element's
    // attribute is data-total-bill-surcharges, so it's dataset.totalBillSurcharges;
    // this read dataset.value before, which is always empty, so surcharges were dropped.
    const totalBillSurcharges = parseFloat(document.querySelector('[data-total-bill-surcharges]')?.dataset.totalBillSurcharges || 0);
    totalProfit -= totalBillSurcharges;

    const margin = totalSell > 0
        ? (totalProfit / totalSell) * 100
        : 0;

    document.querySelector('[data-summary-sell]').textContent =
        '$' + totalSell.toFixed(2);

    // Cost net of vendor credits. Surcharges have their own card (when there are any),
    // so leave them out here: Sell − Cost − Surcharges = Profit.
    const adjustedCost = totalSell - totalProfit - totalBillSurcharges;
    document.querySelector('[data-summary-cost]').textContent =
        '$' + adjustedCost.toFixed(2);

    const profitCell = document.querySelector('[data-summary-profit]');
const marginCell = document.querySelector('[data-summary-margin]');

profitCell.textContent = '$' + totalProfit.toFixed(2);
marginCell.textContent = margin.toFixed(2) + '%';

profitCell.style.color = '';
marginCell.style.color = '';

if (margin < 20) {
    profitCell.style.color = '#dc2626';
    marginCell.style.color = '#dc2626';
} else if (margin <= 38) {
    profitCell.style.color = '#d97706';
    marginCell.style.color = '#d97706';
} else {
    profitCell.style.color = '#16a34a';
    marginCell.style.color = '#16a34a';
}
}


// run once when page loads
document.addEventListener('DOMContentLoaded', function () {
    updateProfitSummaryHeader();
});
		
</script>
	
</x-admin-layout>