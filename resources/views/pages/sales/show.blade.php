<x-admin-layout>
    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            @can('view purchase orders')
                @include('pages.sales.partials.detached-po-lines')
            @endcan

            {{-- Header --}}
            <div class="flex flex-col gap-4 sm:flex-row sm:items-center sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">
                        Sale {{ $sale->sale_number ?? ('#' . $sale->id) }}
                    </h1>
                    <p class="text-sm text-gray-600 mt-1">
                        Read-only view of the sale record.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    @if($sale->opportunity_id)
                    <a href="{{ route('pages.opportunities.show', $sale->opportunity_id) }}"
                       title="Back to Opportunity"
                       class="inline-flex items-center gap-1.5 px-3 py-2 text-sm font-medium text-indigo-700 bg-indigo-50 border border-indigo-200 rounded-lg hover:bg-indigo-100 focus:outline-none focus:ring-4 focus:ring-indigo-200">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18"/>
                        </svg>
                        Opportunity
                    </a>
                    @endif
                    <a href="{{ route('pages.sales.index') }}"
                       class="inline-flex items-center justify-center px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-4 focus:ring-gray-200">
                        Back
                    </a>

                    @can('view sale status')
                    <a href="{{ route('pages.sales.status', $sale) }}"
                       class="inline-flex items-center justify-center px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50 focus:outline-none focus:ring-4 focus:ring-gray-200">
                        Status
                    </a>
                    @endcan

                    <a href="{{ route('pages.sales.edit', $sale) }}"
                       class="inline-flex items-center justify-center px-4 py-2 text-sm font-medium text-white bg-gray-900 rounded-lg hover:bg-gray-800 focus:outline-none focus:ring-4 focus:ring-gray-300">
                        Edit
                    </a>
                    <a href="{{ route('pages.messages.index', ['new' => 1, 'threadable_type' => 'sale', 'threadable_id' => $sale->id]) }}"
                       class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium text-indigo-700 bg-indigo-50 border border-indigo-200 rounded-lg hover:bg-indigo-100 focus:outline-none focus:ring-4 focus:ring-indigo-200">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 12.76c0 1.6 1.123 2.994 2.707 3.227 1.068.157 2.148.279 3.238.364.466.037.893.281 1.153.671L12 21l2.652-3.978c.26-.39.687-.634 1.153-.671 1.09-.085 2.17-.207 3.238-.364 1.584-.233 2.707-1.626 2.707-3.228V6.741c0-1.602-1.123-2.995-2.707-3.228A48.394 48.394 0 0 0 12 3c-2.392 0-4.744.175-7.043.513C3.373 3.746 2.25 5.14 2.25 6.741v6.018Z"/>
                        </svg>
                        New Thread
                    </a>
                    <button type="button"
                            onclick="window.dispatchEvent(new CustomEvent('open-send-email-modal'))"
                            class="inline-flex items-center justify-center px-4 py-2 text-sm font-medium text-white bg-purple-700 rounded-lg hover:bg-purple-800 focus:outline-none focus:ring-4 focus:ring-purple-300">
                        Send Email
                    </button>
                    <div class="relative" x-data="{ pdfOpen: false }">
                        <button type="button" @click="pdfOpen = !pdfOpen" @click.outside="pdfOpen = false"
                                class="inline-flex items-center gap-1.5 px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6.72 13.829c-.24.03-.48.062-.72.096m.72-.096a42.415 42.415 0 0 1 10.56 0m-10.56 0L6.34 18m10.94-4.171c.24.03.48.062.72.096m-.72-.096L17.66 18m0 0 .229 2.523a1.125 1.125 0 0 1-1.12 1.227H7.231c-.662 0-1.18-.568-1.12-1.227L6.34 18m11.318 0h1.091A2.25 2.25 0 0 0 21 15.75V9.456c0-1.081-.768-2.015-1.837-2.175a48.055 48.055 0 0 0-1.913-.247M6.34 18H5.25A2.25 2.25 0 0 1 3 15.75V9.456c0-1.081.768-2.015 1.837-2.175a48.041 48.041 0 0 1 1.913-.247m10.5 0a48.536 48.536 0 0 0-10.5 0m10.5 0V3.375c0-.621-.504-1.125-1.125-1.125h-8.25c-.621 0-1.125.504-1.125 1.125v3.659M18 10.5h.008v.008H18V10.5Zm-3 0h.008v.008H15V10.5Z"/>
                            </svg>
                            Print PDF
                            <svg class="w-3 h-3" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7"/>
                            </svg>
                        </button>
                        <div x-show="pdfOpen" x-cloak
                             class="absolute left-0 mt-1 w-52 bg-white border border-gray-200 rounded-lg shadow-lg z-50 py-1">
                            <a href="{{ route('pages.sales.pdf', $sale) }}" target="_blank"
                               class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                Detailed — full pricing
                            </a>
                            <a href="{{ route('pages.sales.pdf', $sale) }}?format=simple" target="_blank"
                               class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                Simple — descriptions only
                            </a>
                            <a href="{{ route('pages.sales.pdf', $sale) }}?format=room_totals" target="_blank"
                               class="block px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">
                                Room Totals — totals per room
                            </a>
                        </div>
                    </div>

                    @can('create purchase orders')
                    @if($sale->status === 'approved')
                    <a href="{{ route('pages.sales.purchase-orders.create', $sale) }}"
                       class="inline-flex items-center justify-center px-4 py-2 text-sm font-medium text-white bg-green-700 rounded-lg hover:bg-green-800 focus:outline-none focus:ring-4 focus:ring-green-300">
                        + Create PO
                    </a>
                    @else
                    <span title="Sale must be approved before creating a PO"
                          class="inline-flex items-center justify-center px-4 py-2 text-sm font-medium text-gray-400 bg-gray-100 rounded-lg cursor-not-allowed border border-gray-200">
                        + Create PO
                    </span>
                    @endif
                    @endcan
                </div>
            </div>

            {{-- Change order banner --}}
            @php
                $openChangeOrder = $sale->changeOrders->whereIn('status', ['draft', 'sent'])->first();
                $latestApprovedChangeOrder = $openChangeOrder ? null : $sale->changeOrders->firstWhere('status', 'approved');
            @endphp
            @if ($openChangeOrder)
                <div class="flex items-start gap-3 p-4 text-amber-800 bg-amber-50 border border-amber-200 rounded-lg dark:bg-amber-900/20 dark:border-amber-800 dark:text-amber-300">
                    <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/>
                    </svg>
                    <p class="text-sm">
                        <strong>Change Order {{ $openChangeOrder->co_number }} is currently in progress</strong> on this sale — totals may change once it's approved.
                        <a href="#change-orders" class="underline font-medium">View change order</a>
                    </p>
                </div>
            @elseif ($latestApprovedChangeOrder)
                <div class="flex items-start gap-3 p-4 text-blue-800 bg-blue-50 border border-blue-200 rounded-lg dark:bg-blue-900/20 dark:border-blue-800 dark:text-blue-300">
                    <svg class="w-5 h-5 flex-shrink-0 mt-0.5" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25l.041-.02a.75.75 0 0 1 1.063.852l-.708 2.836a.75.75 0 0 0 1.063.853l.041-.021M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z"/>
                    </svg>
                    <p class="text-sm">
                        This sale includes <strong>approved Change Order {{ $latestApprovedChangeOrder->co_number }}</strong> — the totals shown reflect that change.
                        <a href="#change-orders" class="underline font-medium">View change order</a>
                    </p>
                </div>
            @endif

            {{-- Slim status strip --}}
            @can('view sale status')
            @php
                $stripPoCount       = $sale->purchaseOrders->where('status', '<>', 'cancelled')->count();
                $stripReceivedCount = $sale->purchaseOrders->where('status', 'received')->count();
                $stripWoCount       = $sale->workOrders->count();
            @endphp
            <div class="text-sm text-gray-400">
                {{ $stripPoCount }} {{ Str::plural('PO', $stripPoCount) }}
                &nbsp;·&nbsp;
                {{ $stripReceivedCount }} received
                &nbsp;·&nbsp;
                {{ $stripWoCount }} {{ Str::plural('work order', $stripWoCount) }}
                &nbsp;·&nbsp;
                <a href="{{ route('pages.sales.status', $sale) }}"
                   class="text-blue-500 hover:underline font-medium">
                    View status →
                </a>
            </div>
            @endcan

            {{-- Summary cards --}}
            @php
                $revisedContract = (float) ($sale->revised_contract_total ?? 0);
                $lockedGrand     = (float) ($sale->locked_grand_total ?? 0);
                $grandTotal      = (float) ($sale->grand_total ?? 0);

                // Treat 0.00 as "not set" (common when column has a default), so we can fall back.
                $revisedContractDisplay = $revisedContract != 0.0
                    ? $revisedContract
                    : ($lockedGrand != 0.0 ? $lockedGrand : $grandTotal);

                // Positive when items were reduced after the sale was approved/locked
                $lockedShortfall = ($lockedGrand > 0 && $lockedGrand > $grandTotal)
                    ? round($lockedGrand - $grandTotal, 2)
                    : 0.0;
            @endphp

            <div class="grid grid-cols-1 md:grid-cols-4 gap-4">
                <div class="bg-white border border-gray-200 rounded-lg p-4 shadow-sm">
                    <div class="text-xs text-gray-500">Status</div>
                    <div class="mt-1 font-semibold text-gray-900">
                        @if($sale->status === 'sent')
                            <button type="button"
                                    onclick="window.dispatchEvent(new Event('open-sent-email-modal'))"
                                    class="inline-flex items-center gap-1 text-sky-700 underline decoration-dotted underline-offset-2 cursor-pointer hover:text-sky-900">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                </svg>
                                Sent
                            </button>
                        @else
                            {{ $sale->status ?? '—' }}
                        @endif
                    </div>
                </div>

                <div class="bg-white border border-gray-200 rounded-lg p-4 shadow-sm">
                    <div class="text-xs text-gray-500">Locked</div>
                    <div class="mt-1 font-semibold text-gray-900">
                        {{ $sale->locked_at ? 'Yes' : 'No' }}
                    </div>
                </div>

                <div class="bg-white border border-gray-200 rounded-lg p-4 shadow-sm">
                    <div class="text-xs text-gray-500">Revised Contract Total</div>
                    <div class="mt-1 font-semibold text-gray-900">
                        {{ number_format($revisedContractDisplay, 2) }}
                    </div>
                </div>

                <div class="bg-white border border-gray-200 rounded-lg p-4 shadow-sm">
                    <div class="text-xs text-gray-500">Invoiced Total</div>
                    <div class="mt-1 font-semibold text-gray-900">
                        {{ number_format((float) ($sale->invoiced_total ?? 0), 2) }}
                    </div>
                </div>
            </div>

            {{-- Locked shortfall warning --}}
            @if($lockedShortfall > 0)
            <div class="rounded-lg border border-amber-300 bg-amber-50 p-4 flex items-start gap-3">
                <svg class="mt-0.5 h-5 w-5 flex-shrink-0 text-amber-500" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.73 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126ZM12 15.75h.007v.008H12v-.008Z"/>
                </svg>
                <div>
                    <p class="font-semibold text-amber-800">Approved amount exceeds current sale total</p>
                    <p class="mt-1 text-sm text-amber-700">
                        This sale was approved/locked at <strong>${{ number_format($lockedGrand, 2) }}</strong>
                        but the current sale total is <strong>${{ number_format($grandTotal, 2) }}</strong>.
                        The <strong>${{ number_format($lockedShortfall, 2) }}</strong> difference may require
                        a credit note or written explanation.
                    </p>
                </div>
            </div>
            @endif

            {{-- Details --}}
            <div class="bg-white border border-gray-200 rounded-lg p-6 shadow-sm space-y-4">
                <h2 class="text-lg font-semibold text-gray-900">Details</h2>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 text-sm">

                    {{-- Left: job identifiers --}}
                    <div class="space-y-3">
                        <div>
                            <div class="text-xs font-medium uppercase tracking-wide text-gray-400">Customer</div>
                            <div class="mt-0.5 font-medium text-gray-900">{{ $sale->customer_name ?? '—' }}</div>
                        </div>
                        <div>
                            <div class="text-xs font-medium uppercase tracking-wide text-gray-400">PM</div>
                            <div class="mt-0.5 font-medium text-gray-900">{{ $sale->pm_name ?? '—' }}</div>
                        </div>
                        <div>
                            <div class="text-xs font-medium uppercase tracking-wide text-gray-400">Job Name</div>
                            <div class="mt-0.5 font-medium text-gray-900">{{ $sale->job_name ?? '—' }}</div>
                        </div>
                        <div>
                            <div class="text-xs font-medium uppercase tracking-wide text-gray-400">Job #</div>
                            <div class="mt-0.5 text-base font-bold text-gray-900">{{ $sale->job_no ?? '—' }}</div>
                        </div>
                    </div>

                    {{-- Right: job site contact & address --}}
                    <div>
                        <div class="text-xs font-medium uppercase tracking-wide text-gray-400 mb-1">Job Site</div>
                        @if ($sale->homeowner_name || $sale->job_address || $sale->job_phone || $sale->job_email)
                            <div class="space-y-0.5 text-sm">
                                @if ($sale->homeowner_name)
                                    <div class="font-medium text-gray-900">{{ $sale->homeowner_name }}</div>
                                @endif
                                @if ($sale->job_address)
                                    <div class="text-gray-700 whitespace-pre-line leading-relaxed">{{ $sale->job_address }}</div>
                                @endif
                                @if ($sale->job_phone)
                                    <div class="text-gray-700">{{ $sale->job_phone }}</div>
                                @endif
                                @if ($sale->job_email)
                                    <div>
                                        <a href="mailto:{{ $sale->job_email }}"
                                           class="text-blue-600 hover:underline">{{ $sale->job_email }}</a>
                                    </div>
                                @endif
                            </div>
                        @else
                            <div class="text-gray-400">—</div>
                        @endif
                    </div>

                </div>

                {{-- Secondary row: source estimate + notes --}}
                <div class="grid grid-cols-1 md:grid-cols-2 gap-6 text-sm pt-4 border-t border-gray-100">
                    <div>
                        <div class="text-xs font-medium uppercase tracking-wide text-gray-400">Source Estimate #</div>
                        <div class="mt-0.5 font-medium text-gray-900">{{ $sale->source_estimate_number ?? '—' }}</div>
                    </div>
                    <div>
                        <div class="text-xs font-medium uppercase tracking-wide text-gray-400">Notes</div>
                        <div class="mt-0.5 font-medium text-gray-900 whitespace-pre-line">{{ $sale->notes ?? '—' }}</div>
                    </div>
                </div>

            </div>

            {{-- Rooms --}}
            @if ($sale->rooms->isNotEmpty())
                <div class="space-y-4">
                    <h2 class="text-lg font-semibold text-gray-900">Rooms &amp; Items</h2>

                    @foreach ($sale->rooms as $room)
                        @php
                            $materials = $room->items->where('item_type', 'material');
                            $labour    = $room->items->where('item_type', 'labour');
                            $freight   = $room->items->where('item_type', 'freight');
                            $roomTotal = $room->items->sum('line_total');
                        @endphp

                        <div class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
                            {{-- Room header --}}
                            <div class="flex items-center justify-between px-5 py-2.5 bg-blue-700 text-white text-sm font-semibold">
                                <div class="flex items-center gap-2">
                                    <svg class="h-4 w-4 flex-shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 9.5L12 4l9 5.5V20H3V9.5z"/>
                                    </svg>
                                    {{ $room->room_name ?: 'Unnamed Room' }}
                                </div>
                                <span class="font-normal text-blue-100">${{ number_format($roomTotal, 2) }}</span>
                            </div>

                            <div class="divide-y divide-gray-100">

                                {{-- Materials --}}
                                @if ($materials->isNotEmpty())
                                    <div class="px-5 py-3">
                                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2">Materials</p>
                                        <div class="overflow-x-auto">
                                            <table class="w-full text-sm text-left text-gray-700">
                                                <thead class="text-xs text-gray-500 border-b border-gray-100">
                                                    <tr>
                                                        <th class="pb-1 pr-4 font-medium">Product Type</th>
                                                        <th class="pb-1 pr-4 font-medium">Manufacturer</th>
                                                        <th class="pb-1 pr-4 font-medium">Style</th>
                                                        <th class="pb-1 pr-4 font-medium">Colour / Item #</th>
                                                        <th class="pb-1 pr-4 font-medium text-right">Qty</th>
                                                        <th class="pb-1 pr-4 font-medium">Unit</th>
                                                        <th class="pb-1 pr-4 font-medium text-right">Sell Price</th>
                                                        <th class="pb-1 font-medium text-right">Total</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-gray-50">
                                                    @foreach ($materials as $item)
                                                        @php
                                                            $poStatus = $itemPoStatusMap[$item->id] ?? null;
                                                            $qtyStyle = match($poStatus) {
                                                                'delivered' => 'background-color:#0f766e; color:#ffffff;',
                                                                'received'  => 'background-color:#bbf7d0; color:#166534;',
                                                                'ordered'   => 'background-color:#fef9c3; color:#854d0e;',
                                                                'pending'   => 'background-color:#ffedd5; color:#9a3412;',
                                                                default     => '',
                                                            };
                                                        @endphp
                                                        <tr>
                                                            <td class="py-1.5 pr-4">{{ $item->product_type ?: '—' }}</td>
                                                            <td class="py-1.5 pr-4">{{ $item->manufacturer ?: '—' }}</td>
                                                            <td class="py-1.5 pr-4">{{ $item->style ?: '—' }}</td>
                                                            <td class="py-1.5 pr-4">{{ $item->color_item_number ?: '—' }}</td>
                                                            <td class="py-1.5 pr-4 text-right rounded font-medium"
                                                                @if($qtyStyle) style="{{ $qtyStyle }}" @endif>{{ $item->quantity }}</td>
                                                            <td class="py-1.5 pr-4">{{ $item->unit ?: '—' }}</td>
                                                            <td class="py-1.5 pr-4 text-right">${{ number_format($item->sell_price, 2) }}</td>
                                                            <td class="py-1.5 text-right font-medium">${{ number_format($item->line_total, 2) }}</td>
                                                        </tr>
                                                        @if ($item->notes)
                                                            <tr>
                                                                <td colspan="8" class="pb-1.5 pr-4 text-xs text-gray-400 italic">{{ $item->notes }}</td>
                                                            </tr>
                                                        @endif
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                @endif

                                {{-- Labour --}}
                                @if ($labour->isNotEmpty())
                                    <div class="px-5 py-3">
                                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2">Labour</p>
                                        <div class="overflow-x-auto">
                                            <table class="w-full text-sm text-left text-gray-700">
                                                <thead class="text-xs text-gray-500 border-b border-gray-100">
                                                    <tr>
                                                        <th class="pb-1 pr-4 font-medium">Type</th>
                                                        <th class="pb-1 pr-4 font-medium">Description</th>
                                                        <th class="pb-1 pr-4 font-medium text-right">Qty</th>
                                                        <th class="pb-1 pr-4 font-medium">Unit</th>
                                                        <th class="pb-1 pr-4 font-medium text-right">Sell Price</th>
                                                        <th class="pb-1 font-medium text-right">Total</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-gray-50">
                                                    @foreach ($labour as $item)
                                                        @php
                                                            $woStatus = $itemWoStatusMap[$item->id] ?? null;
                                                            $woQtyBg = match($woStatus) {
                                                                'completed' => '#dcfce7',
                                                                'scheduled' => '#fef9c3',
                                                                'created'   => '#ffedd5',
                                                                default     => '',
                                                            };
                                                        @endphp
                                                        <tr>
                                                            <td class="py-1.5 pr-4">{{ $item->labour_type ?: '—' }}</td>
                                                            <td class="py-1.5 pr-4">{{ $item->description ?: '—' }}</td>
                                                            <td class="py-1.5 pr-4 text-right rounded"
                                                                @if($woQtyBg) style="background-color:{{ $woQtyBg }}" @endif>{{ $item->quantity }}</td>
                                                            <td class="py-1.5 pr-4">{{ $item->unit ?: '—' }}</td>
                                                            <td class="py-1.5 pr-4 text-right">${{ number_format($item->sell_price, 2) }}</td>
                                                            <td class="py-1.5 text-right font-medium">${{ number_format($item->line_total, 2) }}</td>
                                                        </tr>
                                                        @if ($item->notes)
                                                            <tr>
                                                                <td colspan="6" class="pb-1.5 pr-4 text-xs text-gray-400 italic">{{ $item->notes }}</td>
                                                            </tr>
                                                        @endif
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                @endif

                                {{-- Freight --}}
                                @if ($freight->isNotEmpty())
                                    <div class="px-5 py-3">
                                        <p class="text-xs font-semibold text-gray-400 uppercase tracking-wide mb-2">Freight</p>
                                        <div class="overflow-x-auto">
                                            <table class="w-full text-sm text-left text-gray-700">
                                                <thead class="text-xs text-gray-500 border-b border-gray-100">
                                                    <tr>
                                                        <th class="pb-1 pr-4 font-medium">Description</th>
                                                        <th class="pb-1 pr-4 font-medium text-right">Qty</th>
                                                        <th class="pb-1 pr-4 font-medium">Unit</th>
                                                        <th class="pb-1 pr-4 font-medium text-right">Sell Price</th>
                                                        <th class="pb-1 font-medium text-right">Total</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-gray-50">
                                                    @foreach ($freight as $item)
                                                        <tr>
                                                            <td class="py-1.5 pr-4">{{ $item->freight_description ?: '—' }}</td>
                                                            <td class="py-1.5 pr-4 text-right">{{ $item->quantity }}</td>
                                                            <td class="py-1.5 pr-4">{{ $item->unit ?: '—' }}</td>
                                                            <td class="py-1.5 pr-4 text-right">${{ number_format($item->sell_price, 2) }}</td>
                                                            <td class="py-1.5 text-right font-medium">${{ number_format($item->line_total, 2) }}</td>
                                                        </tr>
                                                        @if ($item->notes)
                                                            <tr>
                                                                <td colspan="5" class="pb-1.5 pr-4 text-xs text-gray-400 italic">{{ $item->notes }}</td>
                                                            </tr>
                                                        @endif
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    </div>
                                @endif

                            </div>
                        </div>
                    @endforeach
                </div>

                {{-- Sale Summary --}}
                @php
                    $showInvoicePaymentsTotal = $sale->invoices
                        ->whereNotIn('status', ['voided'])
                        ->flatMap->payments
                        ->sum('amount');
                    $showAppliedDepositIds = $sale->invoices
                        ->whereNotIn('status', ['voided'])
                        ->flatMap->payments
                        ->whereNotNull('sale_payment_id')
                        ->pluck('sale_payment_id')
                        ->all();
                    $showUnappliedDepositTotal = $sale->deposits->whereNotIn('id', $showAppliedDepositIds)->sum('amount');
                    $showTotalReceived         = $showInvoicePaymentsTotal + $showUnappliedDepositTotal;
                    $showDepositTotal          = $sale->deposits->sum('amount');
                @endphp
                <div class="bg-white border border-gray-200 rounded-lg shadow-sm p-6">
                    <h2 class="text-lg font-semibold text-gray-900 mb-4">Sale Summary</h2>
                    <div class="space-y-2">
                        <div class="flex items-center justify-between border-b pb-2">
                            <span class="text-sm text-gray-700">Subtotal (Materials)</span>
                            <span class="text-sm font-semibold text-gray-900">${{ number_format($sale->subtotal_materials, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between border-b pb-2">
                            <span class="text-sm text-gray-700">Subtotal (Labour)</span>
                            <span class="text-sm font-semibold text-gray-900">${{ number_format($sale->subtotal_labour, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between border-b pb-2">
                            <span class="text-sm text-gray-700">Total Freight / Trip</span>
                            <span class="text-sm font-semibold text-gray-900">${{ number_format($sale->subtotal_freight, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between border-b pb-2">
                            <span class="text-sm text-gray-700">Pre-tax Total</span>
                            <span class="text-sm font-semibold text-gray-900">${{ number_format($sale->pretax_total, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between border-b pb-2">
                            <span class="text-sm text-gray-700">Tax ({{ number_format((float)($sale->tax_rate_percent ?? 0), 2) }}%)</span>
                            <span class="text-sm font-semibold text-gray-900">${{ number_format($sale->tax_amount, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between pt-2">
                            <span class="text-base font-semibold text-gray-900">Grand Total</span>
                            <span class="text-base font-bold text-gray-900">${{ number_format($sale->grand_total, 2) }}</span>
                        </div>
                        @if($showDepositTotal > 0)
                        <div class="flex items-center justify-between pt-2 border-t border-dashed border-gray-200 mt-2">
                            <span class="text-sm text-gray-500">Deposits Received</span>
                            <span class="text-sm font-semibold text-green-700">−${{ number_format($showDepositTotal, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between pt-1">
                            <span class="text-sm font-semibold text-gray-700">Balance Owing</span>
                            @if($sale->is_overpaid)
                                <span class="text-sm font-bold px-2 py-0.5 rounded-full bg-red-100 text-red-700">
                                    Overpaid by ${{ number_format(abs($sale->balance_due), 2) }}
                                </span>
                            @else
                                <span class="text-sm font-bold text-gray-900">${{ number_format(max(0, $sale->grand_total - $showDepositTotal), 2) }}</span>
                            @endif
                        </div>
                        @endif
                        @if($showTotalReceived > 0)
                        <div class="flex items-center justify-between pt-2 border-t border-dashed border-gray-200 mt-2">
                            <span class="text-sm text-gray-500">Payments Received</span>
                            <span class="text-sm font-semibold text-green-700">−${{ number_format($showTotalReceived, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between pt-1">
                            <span class="text-sm font-semibold text-gray-700">Balance Remaining</span>
                            <span class="text-sm font-bold {{ max(0, $sale->grand_total - $showTotalReceived) <= 0 ? 'text-green-700' : 'text-gray-900' }}">
                                ${{ number_format(max(0, $sale->grand_total - $showTotalReceived), 2) }}
                            </span>
                        </div>
                        @endif
                    </div>
                </div>
            @else
                <div class="bg-white border border-gray-200 rounded-lg p-6 shadow-sm text-sm text-gray-500">
                    No rooms or items on this sale.
                </div>
            @endif

            {{-- Purchase Orders --}}
            @can('view purchase orders')
            <div class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
                <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200">
                    <div>
                        <h2 class="text-base font-semibold text-gray-900">Purchase Orders</h2>
                        <p class="text-xs text-gray-500 mt-0.5">POs raised against this sale.</p>
                    </div>
                    @can('create purchase orders')
                    @if($sale->status === 'approved')
                    <a href="{{ route('pages.sales.purchase-orders.create', $sale) }}"
                       class="inline-flex items-center px-3 py-1.5 text-sm font-medium text-white bg-green-700 rounded-lg hover:bg-green-800">
                        + Create PO
                    </a>
                    @else
                    <span title="Sale must be approved before creating a PO"
                          class="inline-flex items-center px-3 py-1.5 text-sm font-medium text-gray-400 bg-gray-100 rounded-lg cursor-not-allowed border border-gray-200">
                        + Create PO
                    </span>
                    @endif
                    @endcan
                </div>

                @if($sale->purchaseOrders->isEmpty())
                    <div class="px-5 py-6 text-sm text-gray-400">No purchase orders yet.</div>
                @else
                    @php
                        $poStatusColors = [
                            'pending'   => 'bg-yellow-100 text-yellow-800',
                            'ordered'   => 'bg-blue-100 text-blue-800',
                            'received'  => 'bg-green-100 text-green-800',
                            'delivered' => 'bg-teal-700 text-white',
                            'cancelled' => 'bg-red-100 text-red-800',
                        ];
                    @endphp
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-gray-700">
                            <thead class="text-xs text-gray-500 bg-gray-50 border-b border-gray-100 uppercase">
                                <tr>
                                    <th class="px-5 py-3">PO Number</th>
                                    <th class="px-5 py-3">Vendor</th>
                                    <th class="px-5 py-3">Status</th>
                                    <th class="px-5 py-3">Fulfillment</th>
                                    <th class="px-5 py-3">Expected</th>
                                    <th class="px-5 py-3">Total Cost</th>
                                    <th class="px-5 py-3"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach($sale->purchaseOrders as $po)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-5 py-3 font-medium text-gray-900">{{ $po->po_number }}</td>
                                        <td class="px-5 py-3">{{ $po->vendor->company_name }}</td>
                                        <td class="px-5 py-3">
                                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $poStatusColors[$po->status] ?? 'bg-gray-100 text-gray-800' }}">
                                                {{ $po->status_label }}
                                            </span>
                                        </td>
                                        <td class="px-5 py-3 text-gray-500">{{ $po->fulfillment_label }}</td>
                                        <td class="px-5 py-3 text-gray-500">
                                            {{ $po->expected_delivery_date?->format('M j, Y') ?? '—' }}
                                        </td>
                                        <td class="px-5 py-3 font-medium">${{ number_format($po->items->sum('cost_total'), 2) }}</td>
                                        <td class="px-5 py-3">
                                            <a href="{{ route('pages.purchase-orders.show', $po) }}"
                                               class="text-sm font-medium text-blue-600 hover:underline">View</a>
                                            @can('edit purchase orders')
                                            &nbsp;·&nbsp;
                                            <a href="{{ route('pages.purchase-orders.edit', $po) }}"
                                               class="text-sm font-medium text-blue-600 hover:underline">Edit</a>
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
            @endcan

            {{-- Work Orders --}}
            @can('view work orders')
            <div class="bg-white border border-gray-200 rounded-lg shadow-sm overflow-hidden">
                <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200">
                    <div>
                        <h2 class="text-base font-semibold text-gray-900">Work Orders</h2>
                        <p class="text-xs text-gray-500 mt-0.5">Installation and labour tasks for this sale.</p>
                        @if($unscheduledLabourCount > 0)
                            <span class="mt-1.5 inline-flex items-center gap-1 rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800">
                                <svg class="h-3.5 w-3.5" fill="currentColor" viewBox="0 0 20 20">
                                    <path fill-rule="evenodd" d="M8.485 2.495c.673-1.167 2.357-1.167 3.03 0l6.28 10.875c.673 1.167-.17 2.625-1.516 2.625H3.72c-1.347 0-2.189-1.458-1.515-2.625L8.485 2.495zM10 5a.75.75 0 01.75.75v3.5a.75.75 0 01-1.5 0v-3.5A.75.75 0 0110 5zm0 9a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd"/>
                                </svg>
                                {{ $unscheduledLabourCount }} labour {{ Str::plural('item', $unscheduledLabourCount) }} not fully scheduled
                            </span>
                        @endif
                    </div>
                    @can('create work orders')
                    <a href="{{ route('pages.sales.work-orders.create', $sale) }}"
                       class="inline-flex items-center px-3 py-1.5 text-sm font-medium text-white bg-gray-900 rounded-lg hover:bg-gray-800">
                        + Create Work Order
                    </a>
                    @endcan
                </div>

                @if ($sale->workOrders->isEmpty())
                    <div class="px-5 py-6 text-sm text-gray-400">No work orders yet.</div>
                @else
                    @php
                        $woStatusColors = [
                            'created'     => 'bg-gray-100 text-gray-700',
                            'scheduled'   => 'bg-blue-100 text-blue-800',
                            'in_progress' => 'bg-amber-100 text-amber-800',
                            'completed'   => 'bg-green-100 text-green-800',
                            'cancelled'   => 'bg-red-100 text-red-800',
                        ];
                    @endphp
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-gray-700">
                            <thead class="text-xs text-gray-500 bg-gray-50 border-b border-gray-100 uppercase">
                                <tr>
                                    <th class="px-5 py-3 font-medium">WO Number</th>
                                    <th class="px-5 py-3 font-medium">Installer</th>
                                    <th class="px-5 py-3 font-medium">Items</th>
                                    <th class="px-5 py-3 font-medium">Scheduled</th>
                                    <th class="px-5 py-3 font-medium">Status</th>
                                    <th class="px-5 py-3 font-medium">Calendar</th>
                                    <th class="px-5 py-3"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100">
                                @foreach ($sale->workOrders as $wo)
                                    <tr class="hover:bg-gray-50">
                                        <td class="px-5 py-3 font-medium text-gray-900">
                                            <a href="{{ route('pages.sales.work-orders.show', [$sale, $wo]) }}"
                                               class="text-blue-600 hover:underline">
                                                {{ $wo->wo_number }}
                                            </a>
                                        </td>
                                        <td class="px-5 py-3 text-gray-500">{{ $wo->installer?->company_name ?? '—' }}</td>
                                        <td class="px-5 py-3 text-gray-500">{{ $wo->items->count() }} {{ Str::plural('item', $wo->items->count()) }}</td>
                                        <td class="px-5 py-3 text-gray-500">
                                            @if ($wo->scheduled_date)
                                                {{ $wo->scheduled_date->format('M j, Y') }}
                                                @if ($wo->scheduled_time)
                                                    · {{ \Carbon\Carbon::createFromFormat('H:i', $wo->scheduled_time)->format('g:i A') }}
                                                @endif
                                            @else
                                                —
                                            @endif
                                        </td>
                                        <td class="px-5 py-3">
                                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $woStatusColors[$wo->status] ?? 'bg-gray-100 text-gray-700' }}">
                                                {{ $wo->status_label }}
                                            </span>
                                        </td>
                                        <td class="px-5 py-3">
                                            @if ($wo->calendar_synced)
                                                <span class="inline-flex items-center gap-1 text-xs text-green-700">
                                                    <span class="w-1.5 h-1.5 rounded-full bg-green-500 inline-block"></span>
                                                    On calendar
                                                </span>
                                            @else
                                                <span class="text-xs text-gray-400">Not synced</span>
                                            @endif
                                        </td>
                                        <td class="px-5 py-3">
                                            <a href="{{ route('pages.sales.work-orders.show', [$sale, $wo]) }}"
                                               class="text-sm font-medium text-blue-600 hover:underline">View</a>
                                            @can('edit work orders')
                                            @if($unscheduledLabourCount > 0 && !in_array($wo->status, ['cancelled', 'completed']))
                                            &nbsp;·&nbsp;
                                            <a href="{{ route('pages.sales.work-orders.edit', [$sale, $wo]) }}#add-items"
                                               class="text-sm font-medium text-amber-600 hover:underline">Add Items</a>
                                            @endif
                                            @endcan
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
            @endcan

            {{-- Stage for Delivery / Pickup --}}
            @can('edit work orders')
            @if ($materialSaleItems->isNotEmpty())
            @php
                $woInstallDate = $sale->workOrders
                    ->where('status', '<>', 'cancelled')
                    ->filter(fn ($wo) => $wo->scheduled_date)
                    ->sortBy('scheduled_date')
                    ->first()?->scheduled_date?->format('Y-m-d') ?? '';
            @endphp
            <div x-data="{ showStageModal: false, fulfillmentType: 'delivery', deliveryDate: '{{ $woInstallDate }}', pickupDate: '{{ $woInstallDate }}', pickupTime: '09:00' }" class="rounded-lg border border-gray-200 bg-white shadow-sm">

                {{-- Header --}}
                <div class="flex items-center justify-between px-5 py-4 border-b border-gray-200">
                    <div>
                        <h3 class="font-semibold text-gray-900">Delivery / Pickup</h3>
                        <p class="text-xs text-gray-500 mt-0.5">Stage material items for warehouse fulfilment.</p>
                    </div>
                    @if ($stageableMaterialItems->isNotEmpty())
                        <button @click="showStageModal = true"
                                class="inline-flex items-center px-3 py-1.5 text-sm font-medium text-white rounded-lg"
                                style="background:#ea580c">
                            Stage for Delivery / Pickup
                        </button>
                    @endif
                </div>

                {{-- All pick tickets for this sale --}}
                @if ($salePickTickets->isNotEmpty())
                    @php
                        $ptColors = [
                            'staged'              => '#ea580c',
                            'pending'             => '#6b7280',
                            'ready'               => '#2563eb',
                            'picked'              => '#7c3aed',
                            'partially_delivered' => '#ca8a04',
                            'delivered'           => '#16a34a',
                            'returned'            => '#0891b2',
                            'cancelled'           => '#9ca3af',
                        ];
                    @endphp
                    <table class="min-w-full divide-y divide-gray-100">
                        <thead class="bg-gray-50">
                            <tr>
                                <th class="px-5 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">PT #</th>
                                <th class="px-5 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Type</th>
                                <th class="px-5 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Linked To</th>
                                <th class="px-5 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Status</th>
                                <th class="px-5 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Notes</th>
                                <th class="px-5 py-2 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">Created</th>
                                <th class="px-5 py-2"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($salePickTickets as $pt)
                                @php
                                    $ptColor     = $ptColors[$pt->status] ?? '#6b7280';
                                    $isTerminal  = in_array($pt->status, ['delivered', 'returned', 'cancelled']);
                                @endphp
                                <tr class="{{ $isTerminal ? 'opacity-60' : '' }} hover:bg-gray-50">
                                    <td class="px-5 py-3 text-sm font-semibold text-gray-900">
                                        {{ $pt->pt_number }}
                                    </td>
                                    <td class="px-5 py-3 text-sm text-gray-600">
                                        {{ $pt->fulfillment_type_label ?? ($pt->work_order_id ? 'WO Stage' : '—') }}
                                    </td>
                                    <td class="px-5 py-3 text-sm text-gray-600">
                                        @if ($pt->workOrder)
                                            <a href="{{ route('pages.sales.work-orders.show', [$sale, $pt->workOrder]) }}"
                                               class="text-blue-600 hover:underline">
                                                WO #{{ $pt->workOrder->wo_number }}
                                            </a>
                                        @else
                                            <span class="text-gray-400">Direct</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3">
                                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold text-white"
                                              style="background:{{ $ptColor }}">
                                            {{ $pt->status_label }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3 text-sm text-gray-400 italic">
                                        {{ $pt->staging_notes ?? '—' }}
                                    </td>
                                    <td class="px-5 py-3 text-sm text-gray-500">
                                        {{ $pt->created_at->format('M j, Y') }}
                                    </td>
                                    <td class="px-5 py-3 text-right">
                                        <div class="flex items-center justify-end gap-2">
                                            <a href="{{ route('pages.warehouse.pick-tickets.show', $pt) }}"
                                               class="text-sm font-medium text-indigo-600 hover:text-indigo-800">
                                                View →
                                            </a>
                                            @if (!$isTerminal && is_null($pt->work_order_id))
                                                @if ($pt->status === 'staged')
                                                    <form method="POST"
                                                          action="{{ route('pages.warehouse.pick-tickets.unstage', $pt) }}"
                                                          onsubmit="return confirm('Unstage {{ $pt->pt_number }}?')">
                                                        @csrf
                                                        <button type="submit"
                                                                class="text-sm font-medium text-red-600 hover:text-red-800">
                                                            Unstage
                                                        </button>
                                                    </form>
                                                @elseif (in_array($pt->status, ['pending', 'ready', 'picked']))
                                                    <form method="POST"
                                                          action="{{ route('pages.warehouse.pick-tickets.update-status', $pt) }}"
                                                          onsubmit="return confirm('Cancel {{ $pt->pt_number }}?')">
                                                        @csrf
                                                        @method('PATCH')
                                                        <input type="hidden" name="action" value="cancel">
                                                        <button type="submit"
                                                                class="text-sm font-medium text-red-600 hover:text-red-800">
                                                            Cancel
                                                        </button>
                                                    </form>
                                                @endif
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @else
                    <div class="px-5 py-4 text-sm text-gray-400">No pick tickets yet. Use the button above to stage items.</div>
                @endif

                {{-- Stage Modal --}}
                <div x-show="showStageModal" x-cloak
                     class="fixed inset-0 z-50 flex items-center justify-center"
                     style="background:rgba(0,0,0,0.5)">
                    <div @click.outside="showStageModal = false"
                         class="bg-white rounded-xl shadow-2xl w-full max-w-lg mx-4 overflow-hidden">

                        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-200">
                            <h3 class="text-base font-semibold text-gray-900">Stage for Delivery / Pickup</h3>
                            <button @click="showStageModal = false" class="text-gray-400 hover:text-gray-600">
                                <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                </svg>
                            </button>
                        </div>

                        <form method="POST" action="{{ route('pages.sales.stage-pick-ticket', $sale) }}">
                            @csrf
                            <div class="px-6 py-5 space-y-5">

                                {{-- Fulfillment Type --}}
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Fulfillment Type</label>
                                    <div class="flex gap-4">
                                        <label class="flex items-center gap-2 cursor-pointer">
                                            <input type="radio" name="fulfillment_type" value="delivery"
                                                   x-model="fulfillmentType"
                                                   class="text-orange-600 focus:ring-orange-500">
                                            <span class="text-sm text-gray-700">Delivery</span>
                                        </label>
                                        <label class="flex items-center gap-2 cursor-pointer">
                                            <input type="radio" name="fulfillment_type" value="pickup"
                                                   x-model="fulfillmentType"
                                                   class="text-orange-600 focus:ring-orange-500">
                                            <span class="text-sm text-gray-700">Pickup</span>
                                        </label>
                                    </div>
                                </div>

                                {{-- Delivery Date/Time (delivery only) --}}
                                <div x-show="fulfillmentType === 'delivery'" x-cloak>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Scheduled Delivery</label>
                                    @if ($woInstallDate)
                                        <p class="mb-2 text-xs text-amber-600">Pre-filled from scheduled install date. Adjust if delivery is on a different day.</p>
                                    @endif
                                    <div class="flex gap-3">
                                        <div class="flex-1">
                                            <input type="date" name="delivery_date"
                                                   x-model="deliveryDate"
                                                   :disabled="fulfillmentType !== 'delivery'"
                                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500">
                                        </div>
                                        <div class="w-32">
                                            <input type="time" name="delivery_time" value="09:00"
                                                   :disabled="fulfillmentType !== 'delivery'"
                                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500">
                                        </div>
                                    </div>
                                    <p class="mt-1 text-xs text-gray-400">Syncs to the RM Warehouse calendar.</p>
                                </div>

                                {{-- Pickup Date/Time (pickup only) --}}
                                <div x-show="fulfillmentType === 'pickup'" x-cloak>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Pickup Date & Time</label>
                                    @if ($woInstallDate)
                                        <p class="mb-2 text-xs text-amber-600">Pre-filled from scheduled install date. Adjust if pickup is on a different day.</p>
                                    @endif
                                    <div class="flex gap-3">
                                        <div class="flex-1">
                                            <input type="date" name="delivery_date"
                                                   x-model="pickupDate"
                                                   :disabled="fulfillmentType !== 'pickup'"
                                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500">
                                        </div>
                                        <div class="w-32">
                                            <input type="time" name="delivery_time"
                                                   x-model="pickupTime"
                                                   :disabled="fulfillmentType !== 'pickup'"
                                                   class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500">
                                        </div>
                                    </div>
                                    <p class="mt-1 text-xs text-gray-400">Visible to warehouse staff on the pick ticket.</p>
                                </div>

                                {{-- SMS Customer (delivery only, when phone available) --}}
                                @php $customerPhone = $sale->job_mobile ?: $sale->job_phone; @endphp
                                @if ($customerPhone)
                                <div x-show="fulfillmentType === 'delivery'" x-cloak>
                                    <label class="flex items-start gap-3 cursor-pointer">
                                        <input type="checkbox" name="sms_customer" value="1"
                                               class="mt-0.5 text-orange-600 focus:ring-orange-500 rounded">
                                        <div>
                                            <span class="text-sm font-medium text-gray-700">Notify customer by SMS</span>
                                            <p class="text-xs text-gray-400 mt-0.5">Will send to {{ $customerPhone }}{{ $sale->job_mobile ? ' (mobile)' : '' }}.</p>
                                        </div>
                                    </label>
                                </div>
                                @endif

                                {{-- Item Selection --}}
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-2">Items to Stage</label>
                                    <div class="border border-gray-200 rounded-lg divide-y divide-gray-100 max-h-60 overflow-y-auto">
                                        @foreach ($stageableMaterialItems as $item)
                                            @php
                                                $itemLabel = implode(' — ', array_filter([
                                                    $item->product_type,
                                                    $item->manufacturer,
                                                    $item->style,
                                                    $item->color_item_number,
                                                ])) ?: 'Material';
                                                $roomName = $item->room?->name ?? '—';
                                            @endphp
                                            <label class="flex items-start gap-3 px-4 py-3 hover:bg-gray-50 cursor-pointer">
                                                <input type="checkbox" name="sale_item_ids[]" value="{{ $item->id }}" checked
                                                       class="mt-0.5 text-orange-600 focus:ring-orange-500 rounded">
                                                <div class="min-w-0">
                                                    <div class="text-sm font-medium text-gray-800">{{ $itemLabel }}</div>
                                                    <div class="text-xs text-gray-500">{{ $roomName }} · {{ $item->quantity }} {{ $item->unit }}</div>
                                                </div>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>

                                {{-- Staging Notes --}}
                                <div>
                                    <label class="block text-sm font-medium text-gray-700 mb-1">
                                        Warehouse Notes <span class="text-gray-400 font-normal">(optional)</span>
                                    </label>
                                    <textarea name="staging_notes" rows="2"
                                              class="w-full border border-gray-300 rounded-lg px-3 py-2 text-sm focus:outline-none focus:ring-2 focus:ring-orange-500"
                                              placeholder="e.g. Call customer before delivery, handle with care…"></textarea>
                                </div>
                            </div>

                            <div class="flex justify-end gap-3 px-6 py-4 border-t border-gray-200 bg-gray-50">
                                <button type="button" @click="showStageModal = false"
                                        class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                                    Cancel
                                </button>
                                <button type="submit"
                                        class="px-4 py-2 text-sm font-medium text-white rounded-lg"
                                        style="background:#ea580c">
                                    Stage Items
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

            </div>
            @endif
            @endcan

            {{-- Change Orders Section --}}
            @can('edit estimates')
            <div id="change-orders" class="rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">

            <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4 dark:border-gray-700">
                <h3 class="font-semibold text-gray-900 dark:text-white">Change Orders</h3>
                <div class="flex items-center gap-2">
                    @if($sale->status === 'approved')
                        @php
                            $hasActiveCo = $sale->changeOrders->whereIn('status', ['draft', 'sent'])->isNotEmpty();
                            $hasOrderedPo = $sale->purchaseOrders->whereNotIn('status', ['cancelled', 'pending'])->isNotEmpty();
                        @endphp
                        @if($hasActiveCo)
                            <span class="text-xs text-amber-700 dark:text-amber-400">CO in progress</span>
                        @elseif($hasOrderedPo)
                            <span class="text-xs text-gray-400 dark:text-gray-500">Blocked — POs exist</span>
                        @else
                            <a href="{{ route('pages.sales.change-orders.create', $sale) }}"
                               class="inline-flex items-center gap-1 rounded-md bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                </svg>
                                New Change Order
                            </a>
                        @endif
                    @elseif($sale->status === 'change_in_progress')
                        <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900 dark:text-amber-300">
                            Change In Progress
                        </span>
                    @endif
                </div>
            </div>

            @if($sale->changeOrders->isEmpty())
                <div class="px-5 py-6 text-sm text-gray-400">No change orders yet.</div>
            @else
                @php
                    $coStatusColors = [
                        'draft'     => 'bg-gray-100 text-gray-700',
                        'sent'      => 'bg-sky-100 text-sky-800',
                        'approved'  => 'bg-green-100 text-green-800',
                        'rejected'  => 'bg-red-100 text-red-800',
                        'cancelled' => 'bg-gray-100 text-gray-500',
                    ];
                @endphp
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-100 dark:border-gray-700 text-xs text-gray-500 dark:text-gray-400">
                            <th class="px-5 py-3 text-left">CO #</th>
                            <th class="px-4 py-3 text-left">Title</th>
                            <th class="px-4 py-3 text-left">Status</th>
                            <th class="px-4 py-3 text-right">Original</th>
                            <th class="px-4 py-3 text-right">Delta</th>
                            <th class="px-4 py-3 text-right">Revised Total</th>
                            <th class="px-4 py-3 text-left">Date</th>
                            <th class="px-4 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                        @foreach($sale->changeOrders as $co)
                            @php
                                $coDelta = $co->original_grand_total > 0
                                    ? ($sale->grand_total - $co->original_grand_total)
                                    : null;
                            @endphp
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                                <td class="px-5 py-3 font-medium text-gray-900 dark:text-white">
                                    <a href="{{ route('pages.sales.change-orders.show', [$sale, $co]) }}"
                                       class="text-blue-600 hover:underline dark:text-blue-400">
                                        {{ $co->co_number }}
                                    </a>
                                </td>
                                <td class="px-4 py-3 text-gray-600 dark:text-gray-300">{{ $co->title ?: '—' }}</td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center rounded-full px-2 py-0.5 text-xs font-medium {{ $coStatusColors[$co->status] ?? '' }}">
                                        {{ ucfirst($co->status) }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 text-right text-gray-600 dark:text-gray-300">
                                    ${{ number_format($co->original_grand_total, 2) }}
                                </td>
                                <td class="px-4 py-3 text-right font-semibold">
                                    @if($co->status === 'approved' && $coDelta !== null)
                                        <span class="{{ $coDelta >= 0 ? 'text-green-700' : 'text-red-600' }}">
                                            {{ $coDelta >= 0 ? '+' : '' }}${{ number_format($coDelta, 2) }}
                                        </span>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right text-gray-700 dark:text-gray-200">
                                    @if($co->status === 'approved')
                                        ${{ number_format($co->locked_grand_total, 2) }}
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-gray-500 dark:text-gray-400">
                                    {{ $co->created_at->format('M j, Y') }}
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('pages.sales.change-orders.show', [$sale, $co]) }}"
                                       class="text-sm font-medium text-blue-600 hover:underline dark:text-blue-400">View</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif

            </div>
            @endcan

            {{-- Invoices Section --}}
            @can('view invoices')
            <div class="rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">

                <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4 dark:border-gray-700">
                    <div class="flex items-center gap-3">
                        <h3 class="font-semibold text-gray-900 dark:text-white">Invoices</h3>
                        @php
                            $invoiceableStatuses = ['approved','scheduled','in_progress','completed','partially_invoiced','invoiced','change_in_progress'];
                        @endphp
                        @if($sale->is_fully_invoiced)
                            <span class="inline-flex items-center rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-medium text-green-800 dark:bg-green-900 dark:text-green-300">Fully Invoiced</span>
                        @elseif($sale->invoiced_total > 0)
                            <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900 dark:text-amber-300">Partially Invoiced</span>
                        @endif
                    </div>
                    @can('create invoices')
                        @if(in_array($sale->status, $invoiceableStatuses))
                            <a href="{{ route('pages.sales.invoices.create', $sale) }}"
                               class="inline-flex items-center gap-1 rounded-md bg-blue-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-blue-700">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15" />
                                </svg>
                                New Invoice
                            </a>
                        @else
                            <span class="text-xs text-gray-400 dark:text-gray-500">Sale must be approved to invoice</span>
                        @endif
                    @endcan
                </div>

                @if($sale->invoices->isEmpty())
                    <div class="px-5 py-6 text-sm text-gray-400">No invoices yet.</div>
                @else
                    @php
                        $invStatusColors = [
                            'draft'          => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
                            'sent'           => 'bg-sky-100 text-sky-800 dark:bg-sky-900 dark:text-sky-300',
                            'paid'           => 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300',
                            'overdue'        => 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300',
                            'partially_paid' => 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-300',
                            'voided'         => 'bg-red-100 text-red-600 dark:bg-red-900 dark:text-red-400',
                        ];
                    @endphp
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="border-b border-gray-100 dark:border-gray-700 text-xs text-gray-500 dark:text-gray-400">
                                <th class="px-5 py-3 text-left">Invoice #</th>
                                <th class="px-4 py-3 text-left">Status</th>
                                <th class="px-4 py-3 text-left">Due Date</th>
                                <th class="px-4 py-3 text-right">Total</th>
                                <th class="px-4 py-3 text-right">Paid</th>
                                <th class="px-4 py-3 text-right">Balance</th>
                                <th class="px-4 py-3 text-left">Date</th>
                                <th class="px-4 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                            @foreach($sale->invoices as $inv)
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700 {{ $inv->status === 'voided' ? 'opacity-50' : '' }}">
                                    <td class="px-5 py-3 font-medium">
                                        <a href="{{ route('pages.sales.invoices.show', [$sale, $inv]) }}"
                                           class="text-blue-600 hover:underline dark:text-blue-400">{{ $inv->invoice_number }}</a>
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="text-xs font-semibold px-2 py-0.5 rounded {{ $invStatusColors[$inv->status] ?? '' }}">
                                            {{ match($inv->status) {
                                                'draft'          => 'Draft',
                                                'sent'           => 'Sent',
                                                'paid'           => 'Paid',
                                                'overdue'        => 'Overdue',
                                                'partially_paid' => 'Partially Paid',
                                                'voided'         => 'Voided',
                                                default          => ucfirst($inv->status),
                                            } }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-3 text-gray-600 dark:text-gray-400">
                                        @if($inv->due_date)
                                            <span class="{{ $inv->due_date->isPast() && !in_array($inv->status, ['paid','voided']) ? 'text-red-600 dark:text-red-400 font-semibold' : '' }}">
                                                {{ $inv->due_date->format('M j, Y') }}
                                            </span>
                                        @else
                                            <span class="text-gray-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3 text-right text-gray-700 dark:text-gray-300">${{ number_format((float)$inv->grand_total, 2) }}</td>
                                    <td class="px-4 py-3 text-right text-green-700 dark:text-green-400">${{ number_format((float)$inv->amount_paid, 2) }}</td>
                                    <td class="px-4 py-3 text-right {{ $inv->balance_due > 0 && !in_array($inv->status, ['voided']) ? 'text-red-600 dark:text-red-400 font-semibold' : 'text-gray-400' }}">
                                        ${{ number_format(max(0, $inv->balance_due), 2) }}
                                    </td>
                                    <td class="px-4 py-3 text-gray-500 dark:text-gray-400">{{ $inv->created_at->format('M j, Y') }}</td>
                                    <td class="px-4 py-3 text-right">
                                        <a href="{{ route('pages.sales.invoices.show', [$sale, $inv]) }}"
                                           class="text-sm font-medium text-blue-600 hover:underline dark:text-blue-400">View</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="bg-gray-50 dark:bg-gray-700 text-sm font-semibold">
                                <td colspan="3" class="px-5 py-3 text-right text-gray-600 dark:text-gray-300">Total Invoiced (excl. voided)</td>
                                <td class="px-4 py-3 text-right text-gray-900 dark:text-white">${{ number_format((float)$sale->invoiced_total, 2) }}</td>
                                <td class="px-4 py-3 text-right text-green-700 dark:text-green-400">${{ number_format((float)$sale->invoices->whereNotIn('status',['voided'])->sum('amount_paid'), 2) }}</td>
                                <td colspan="3"></td>
                            </tr>
                        </tfoot>
                    </table>
                @endif

            </div>
            @endcan

            {{-- Payments Received Section --}}
            @can('view invoices')
            @php
                $allInvoicePayments = $sale->invoices
                    ->whereNotIn('status', ['voided'])
                    ->flatMap(fn($inv) => $inv->payments->map(fn($p) => ['payment' => $p, 'invoice' => $inv]))
                    ->sortBy(fn($row) => $row['payment']->payment_date);
            @endphp
            @if($allInvoicePayments->isNotEmpty())
            <div class="rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="flex items-center justify-between border-b border-gray-200 px-5 py-4 dark:border-gray-700">
                    <div class="flex items-center gap-3">
                        <h3 class="font-semibold text-gray-900 dark:text-white">Payments Received</h3>
                        <span class="inline-flex items-center rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-medium text-green-800 dark:bg-green-900 dark:text-green-300">
                            ${{ number_format($allInvoicePayments->sum(fn($r) => $r['payment']->amount), 2) }} total
                        </span>
                    </div>
                </div>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-100 dark:border-gray-700 text-xs text-gray-500 dark:text-gray-400">
                            <th class="px-5 py-3 text-left">Date</th>
                            <th class="px-4 py-3 text-left">Invoice</th>
                            <th class="px-4 py-3 text-left">Method</th>
                            <th class="px-4 py-3 text-left">Reference #</th>
                            <th class="px-4 py-3 text-left">Notes</th>
                            <th class="px-4 py-3 text-right">Amount</th>
                            @role('admin')
                                <th class="px-4 py-3 w-16"></th>
                            @endrole
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-50 dark:divide-gray-700">
                        @foreach($allInvoicePayments as $row)
                        @php $p = $row['payment']; $inv = $row['invoice']; @endphp
                        <tr class="hover:bg-gray-50 dark:hover:bg-gray-700">
                            <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $p->payment_date->format('M j, Y') }}</td>
                            <td class="px-4 py-3">
                                <a href="{{ route('pages.sales.invoices.show', [$sale, $inv]) }}"
                                   class="text-blue-600 hover:underline dark:text-blue-400">{{ $inv->invoice_number }}</a>
                            </td>
                            <td class="px-4 py-3 text-gray-600 dark:text-gray-400">{{ $p->method_label }}</td>
                            <td class="px-4 py-3 text-gray-500 dark:text-gray-400">{{ $p->reference_number ?: '—' }}</td>
                            <td class="px-4 py-3 text-gray-500 dark:text-gray-400">{{ $p->notes ?: '—' }}</td>
                            <td class="px-4 py-3 text-right font-semibold text-green-700 dark:text-green-400">${{ number_format((float)$p->amount, 2) }}</td>
                            @role('admin')
                                <td class="px-4 py-3 text-right">
                                    <a href="{{ route('admin.payments.show', $p) }}"
                                       class="text-xs text-blue-600 hover:underline">View</a>
                                </td>
                            @endrole
                        </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-gray-50 dark:bg-gray-700 text-sm font-semibold">
                            <td colspan="5" class="px-5 py-3 text-right text-gray-600 dark:text-gray-300">Total Payments</td>
                            <td class="px-4 py-3 text-right text-green-700 dark:text-green-400">${{ number_format($allInvoicePayments->sum(fn($r) => $r['payment']->amount), 2) }}</td>
                            @role('admin')
                                <td></td>
                            @endrole
                        </tr>
                    </tfoot>
                </table>
            </div>
            @endif
            @endcan

            {{-- Deposits Section --}}
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm dark:bg-gray-800 dark:border-gray-700">
                <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <h3 class="font-semibold text-gray-900 dark:text-white">Deposits</h3>
                        @php $totalDeposits = $sale->deposits->sum('amount'); @endphp
                        @if($totalDeposits > 0)
                            <span class="text-xs font-medium px-2 py-0.5 rounded-full bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300">
                                ${{ number_format($totalDeposits, 2) }} received
                            </span>
                        @endif
                    </div>
                    @can('edit estimates')
                        <button type="button" onclick="document.getElementById('add-deposit-modal').classList.remove('hidden')"
                            class="text-sm font-medium text-blue-600 hover:underline dark:text-blue-400">+ Add Deposit</button>
                    @endcan
                </div>

                @if($sale->deposits->isEmpty())
                    <div class="px-6 py-6 text-sm text-gray-400 dark:text-gray-500">No deposits recorded yet.</div>
                @else
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-xs uppercase text-gray-500 bg-gray-50 dark:bg-gray-700 dark:text-gray-400">
                                <th class="px-5 py-2 text-left">Date</th>
                                <th class="px-5 py-2 text-left">Payer</th>
                                <th class="px-5 py-2 text-left">Method</th>
                                <th class="px-5 py-2 text-left">Reference</th>
                                <th class="px-5 py-2 text-left">Notes</th>
                                <th class="px-5 py-2 text-left">Status</th>
                                <th class="px-5 py-2 text-right">Amount</th>
                                <th class="px-5 py-2 w-16"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @foreach($sale->deposits as $deposit)
                                @php $appliedInvoice = $deposit->applied_invoice; @endphp
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                    <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $deposit->payment_date->format('M j, Y') }}</td>
                                    <td class="px-5 py-3 text-gray-700 dark:text-gray-300">
                                        {{ $deposit->payerCustomer?->company_name ?: $deposit->payerCustomer?->name ?: '—' }}
                                        @if($deposit->payer_type)
                                            <span class="ml-1 text-xs text-gray-400">({{ $deposit->payer_label }})</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $deposit->method_label }}</td>
                                    <td class="px-5 py-3 text-gray-500 dark:text-gray-400">{{ $deposit->reference_number ?: '—' }}</td>
                                    <td class="px-5 py-3 text-gray-500 dark:text-gray-400">{{ $deposit->notes ?: '—' }}</td>
                                    <td class="px-5 py-3">
                                        @if($appliedInvoice)
                                            <span class="inline-flex items-center gap-1 text-xs font-medium px-2 py-0.5 rounded-full bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300">
                                                Applied to
                                                <a href="{{ route('pages.sales.invoices.show', [$sale, $appliedInvoice]) }}"
                                                   class="underline">{{ $appliedInvoice->invoice_number }}</a>
                                            </span>
                                        @else
                                            <span class="inline-flex items-center text-xs font-medium px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-300">
                                                Pending
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-right font-semibold text-green-700 dark:text-green-400">${{ number_format((float)$deposit->amount, 2) }}</td>
                                    <td class="px-5 py-3 text-right">
                                        <div class="flex items-center justify-end gap-3">
                                            @role('admin')
                                                <a href="{{ route('admin.payments.deposits.show', $deposit) }}"
                                                   class="text-xs text-blue-600 hover:underline">View</a>
                                            @endrole
                                            @if(! $appliedInvoice)
                                                @can('edit estimates')
                                                    <form action="{{ route('pages.sales.deposits.destroy', [$sale, $deposit]) }}" method="POST"
                                                        onsubmit="return confirm('Remove this deposit?')">
                                                        @csrf @method('DELETE')
                                                        <button type="submit" class="text-xs text-red-500 hover:underline">Remove</button>
                                                    </form>
                                                @endcan
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="bg-gray-50 dark:bg-gray-700 text-sm font-semibold">
                                <td colspan="6" class="px-5 py-3 text-right text-gray-700 dark:text-gray-300">Total Deposits</td>
                                <td class="px-5 py-3 text-right text-green-700 dark:text-green-400">${{ number_format($totalDeposits, 2) }}</td>
                                <td></td>
                            </tr>
                        </tfoot>
                    </table>
                @endif
            </div>

            {{-- Store Credit --}}
            @if($availableCredits->isNotEmpty())
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm dark:bg-gray-800 dark:border-gray-700">
                <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
                    <div class="flex items-center gap-3">
                        <h3 class="font-semibold text-gray-900 dark:text-white">Store Credit Available</h3>
                        <span class="text-xs font-medium px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 dark:bg-emerald-900 dark:text-emerald-300">
                            ${{ number_format($availableCredits->sum('remaining_balance'), 2) }} available
                        </span>
                    </div>
                    @can('apply customer credits')
                        <button type="button" onclick="document.getElementById('apply-credit-modal').classList.remove('hidden')"
                            class="text-sm font-medium text-blue-600 hover:underline dark:text-blue-400">Apply Credit</button>
                    @endcan
                </div>
                @if($sale->creditApplications->isNotEmpty())
                    <div class="px-6 py-3 text-sm text-gray-500 dark:text-gray-400">
                        ${{ number_format($sale->creditApplications->sum('amount'), 2) }} already applied to this sale.
                    </div>
                @endif
            </div>
            @endif

            {{-- Returns Section --}}
            @if($sale->quickReturns->isNotEmpty())
            <div class="bg-white border border-gray-200 rounded-xl shadow-sm dark:bg-gray-800 dark:border-gray-700">
                <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center gap-3">
                    <h3 class="font-semibold text-gray-900 dark:text-white">Returns</h3>
                    <span class="text-xs font-medium px-2 py-0.5 rounded-full bg-rose-100 text-rose-800 dark:bg-rose-900 dark:text-rose-300">
                        ${{ number_format($sale->quickReturns->sum('grand_total'), 2) }} refunded
                    </span>
                </div>
                <table class="w-full text-sm">
                    <thead>
                        <tr class="text-xs uppercase text-gray-500 bg-gray-50 dark:bg-gray-700 dark:text-gray-400">
                            <th class="px-5 py-2 text-left">Return #</th>
                            <th class="px-5 py-2 text-left">Date</th>
                            <th class="px-5 py-2 text-left">Refund Method</th>
                            <th class="px-5 py-2 text-left">QBO</th>
                            <th class="px-5 py-2 text-right">Amount</th>
                            <th class="px-5 py-2 w-16"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                        @foreach($sale->quickReturns as $qr)
                            <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/50">
                                <td class="px-5 py-3 font-medium">
                                    <a href="{{ route('pages.quick-returns.show', $qr) }}"
                                       class="text-blue-600 hover:underline dark:text-blue-400">{{ $qr->return_number }}</a>
                                </td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ $qr->created_at->format('M j, Y') }}</td>
                                <td class="px-5 py-3 text-gray-700 dark:text-gray-300">{{ \App\Models\InvoicePayment::PAYMENT_METHODS[$qr->refund_method] ?? ucfirst(str_replace('_', ' ', $qr->refund_method)) }}</td>
                                <td class="px-5 py-3">
                                    @if($qr->qbo_id)
                                        <span class="text-xs text-green-600 dark:text-green-400">Synced</span>
                                    @else
                                        <span class="text-xs text-gray-400">Not synced</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3 text-right font-semibold text-rose-700 dark:text-rose-400">−${{ number_format((float)$qr->grand_total, 2) }}</td>
                                <td class="px-5 py-3 text-right">
                                    <a href="{{ route('pages.quick-returns.show', $qr) }}"
                                       class="text-xs text-blue-600 hover:underline">View</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr class="bg-gray-50 dark:bg-gray-700 text-sm font-semibold">
                            <td colspan="4" class="px-5 py-3 text-right text-gray-700 dark:text-gray-300">Total Refunded</td>
                            <td class="px-5 py-3 text-right text-rose-700 dark:text-rose-400">−${{ number_format($sale->quickReturns->sum('grand_total'), 2) }}</td>
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            @endif

            {{-- Archived Records (admin only) --}}
            @role('admin')
            @if ($trashedWorkOrders->isNotEmpty() || $trashedPurchaseOrders->isNotEmpty() || $draftRfcs->isNotEmpty())
            <div class="bg-white border border-orange-200 rounded-xl shadow-sm mt-6">
                <div class="px-6 py-4 border-b border-orange-100 flex items-center gap-2">
                    <svg class="w-4 h-4 text-orange-500 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                    <h2 class="text-sm font-semibold text-orange-700 uppercase tracking-wide">Archived Records</h2>
                    <span class="text-xs text-orange-500 ml-1">These records are blocking sale deletion. Resolve or remove them to clear the way.</span>
                </div>

                {{-- Archived Work Orders --}}
                @if ($trashedWorkOrders->isNotEmpty())
                <div class="px-6 py-4 {{ $draftRfcs->isNotEmpty() || $trashedPurchaseOrders->isNotEmpty() ? 'border-b border-orange-100' : '' }}">
                    <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">Work Orders</h3>
                    <table class="w-full text-sm text-left">
                        <thead class="text-xs text-gray-500 uppercase border-b">
                            <tr>
                                <th class="pb-2 pr-4">WO #</th>
                                <th class="pb-2 pr-4">Installer</th>
                                <th class="pb-2 pr-4">Status at deletion</th>
                                <th class="pb-2 pr-4">Deleted</th>
                                <th class="pb-2 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($trashedWorkOrders as $two)
                                @php
                                    $woBlocked = \App\Models\PickTicket::where('work_order_id', $two->id)
                                        ->whereNotIn('status', ['staged', 'cancelled'])
                                        ->exists();
                                @endphp
                                <tr>
                                    <td class="py-2 pr-4 font-medium text-gray-900">{{ $two->wo_number }}</td>
                                    <td class="py-2 pr-4 text-gray-600">{{ $two->installer?->name ?? '—' }}</td>
                                    <td class="py-2 pr-4 text-gray-600">{{ ucfirst(str_replace('_', ' ', $two->status)) }}</td>
                                    <td class="py-2 pr-4 text-gray-500">{{ $two->deleted_at->format('M j, Y') }}</td>
                                    <td class="py-2 text-right">
                                        <div class="flex items-center justify-end gap-3">
                                            <form method="POST" action="{{ route('pages.sales.work-orders.restore', [$sale, $two]) }}"
                                                  onsubmit="return confirm('Restore WO {{ $two->wo_number }}?')">
                                                @csrf
                                                <button type="submit" class="text-sm font-medium text-green-600 hover:underline">
                                                    Restore
                                                </button>
                                            </form>
                                            @if ($woBlocked)
                                                <span class="text-xs text-gray-400 italic" title="Has processed pick tickets">Cannot delete</span>
                                            @else
                                                <form method="POST" action="{{ route('pages.sales.work-orders.force-destroy', [$sale, $two]) }}"
                                                      onsubmit="return confirm('Permanently delete WO {{ $two->wo_number }}? This cannot be undone.')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="text-sm font-medium text-red-600 hover:underline">
                                                        Permanently Delete
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif

                {{-- Archived Purchase Orders --}}
                @if ($draftRfcs->isNotEmpty())
                <div class="px-6 py-4 {{ $trashedPurchaseOrders->isNotEmpty() ? 'border-b border-orange-100' : '' }}">
                    <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">Customer Returns (RFCs)</h3>
                    <p class="text-xs text-gray-500 mb-3">These draft RFCs must be received, cancelled, or deleted before this sale can be deleted.</p>
                    <table class="w-full text-sm text-left">
                        <thead class="text-xs text-gray-500 uppercase border-b">
                            <tr>
                                <th class="pb-2 pr-4">RFC #</th>
                                <th class="pb-2 pr-4">Created</th>
                                <th class="pb-2 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($draftRfcs as $rfc)
                                <tr>
                                    <td class="py-2 pr-4 font-medium text-gray-900">
                                        {{ $rfc->rfc_number }}
                                        @if ($rfc->trashed())
                                            <span class="ml-1 text-xs text-orange-500">(archived)</span>
                                        @endif
                                    </td>
                                    <td class="py-2 pr-4 text-gray-500">{{ $rfc->created_at->format('M j, Y') }}</td>
                                    <td class="py-2 text-right">
                                        @if ($rfc->trashed())
                                            <a href="{{ route('pages.inventory.rfc.index') }}"
                                               class="text-sm font-medium text-orange-600 hover:underline"
                                               title="This RFC is archived — restore or permanently delete it from the RFC archive">
                                                Go to RFC Archive
                                            </a>
                                        @else
                                            <a href="{{ route('pages.inventory.rfc.show', $rfc) }}"
                                               class="text-sm font-medium text-blue-600 hover:underline">
                                                View / Manage
                                            </a>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif

                @if ($trashedPurchaseOrders->isNotEmpty())
                <div class="px-6 py-4">
                    <h3 class="text-xs font-semibold text-gray-500 uppercase tracking-wide mb-3">Purchase Orders</h3>
                    <table class="w-full text-sm text-left">
                        <thead class="text-xs text-gray-500 uppercase border-b">
                            <tr>
                                <th class="pb-2 pr-4">PO #</th>
                                <th class="pb-2 pr-4">Vendor</th>
                                <th class="pb-2 pr-4">Status at deletion</th>
                                <th class="pb-2 pr-4">Deleted</th>
                                <th class="pb-2 text-right">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100">
                            @foreach ($trashedPurchaseOrders as $tpo)
                                @php
                                    $poBlocked = \DB::table('inventory_receipts')
                                        ->where('purchase_order_id', $tpo->id)
                                        ->exists();
                                @endphp
                                <tr>
                                    <td class="py-2 pr-4 font-medium text-gray-900">{{ $tpo->po_number }}</td>
                                    <td class="py-2 pr-4 text-gray-600">{{ $tpo->vendor?->company_name ?? '—' }}</td>
                                    <td class="py-2 pr-4 text-gray-600">{{ ucfirst($tpo->status) }}</td>
                                    <td class="py-2 pr-4 text-gray-500">{{ $tpo->deleted_at->format('M j, Y') }}</td>
                                    <td class="py-2 text-right">
                                        <div class="flex items-center justify-end gap-3">
                                            <form method="POST" action="{{ route('pages.purchase-orders.restore', $tpo) }}"
                                                  onsubmit="return confirm('Restore PO {{ $tpo->po_number }}?')">
                                                @csrf
                                                <button type="submit" class="text-sm font-medium text-green-600 hover:underline">
                                                    Restore
                                                </button>
                                            </form>
                                            @if ($poBlocked)
                                                <span class="text-xs text-gray-400 italic" title="Inventory has been received against this PO">Cannot delete</span>
                                            @else
                                                <form method="POST" action="{{ route('pages.purchase-orders.force-destroy', $tpo) }}"
                                                      onsubmit="return confirm('Permanently delete PO {{ $tpo->po_number }}? This cannot be undone.')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="text-sm font-medium text-red-600 hover:underline">
                                                        Permanently Delete
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif

            </div>
            @endif
            @endrole

        </div>
    </div>

{{-- Send Email Modal --}}
@php
    $homeownerEmail = $sale->job_email ?: ($sale->sourceEstimate?->homeowner_email ?? '');
@endphp
<div x-data="{
        open: false,
        toEmail: '{{ $homeownerEmail }}',
        customTo: '',
        selected: '{{ $homeownerEmail ? 'jobsite' : 'custom' }}',
        pdfFormat: 'detailed',
        get finalTo() { return this.selected === 'custom' ? this.customTo : this.toEmail; },
        select(val, email) { this.selected = val; this.toEmail = email; }
     }"
     @open-send-email-modal.window="open = true"
     x-show="open"
     x-cloak
     class="fixed inset-0 z-50 flex items-center justify-center p-4"
     style="background: rgba(0,0,0,0.5)">
    <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl" @click.outside="open = false">
        <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
            <h5 class="text-base font-semibold text-gray-800">Send Sale Email</h5>
            <button type="button" @click="open = false" class="text-gray-400 hover:text-gray-600 text-xl leading-none">&times;</button>
        </div>
        <form method="POST" action="{{ route('pages.sales.send-email', $sale) }}" enctype="multipart/form-data">
            @csrf
            <div class="px-6 py-5 space-y-4 max-h-[70vh] overflow-y-auto">

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">To</label>

                    {{-- Recipient quick-select buttons --}}
                    <div class="flex flex-wrap gap-2 mb-2">
                        @if ($homeownerEmail)
                            <button type="button"
                                    @click="select('jobsite', '{{ $homeownerEmail }}')"
                                    :class="selected === 'jobsite' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium border rounded-lg transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/></svg>
                                Job Site — {{ $homeownerEmail }}
                            </button>
                        @endif

                        @if (!empty($pmEmail))
                            <button type="button"
                                    @click="select('pm', '{{ $pmEmail }}')"
                                    :class="selected === 'pm' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                                    class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium border rounded-lg transition-colors">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                                PM — {{ $pmEmail }}
                            </button>
                        @endif

                        <button type="button"
                                @click="select('custom', ''); $nextTick(() => $refs.customToInput.focus())"
                                :class="selected === 'custom' ? 'bg-blue-600 text-white border-blue-600' : 'bg-white text-gray-700 border-gray-300 hover:bg-gray-50'"
                                class="inline-flex items-center gap-1.5 px-3 py-1.5 text-xs font-medium border rounded-lg transition-colors">
                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                            Custom
                        </button>
                    </div>

                    {{-- Display selected email or custom input --}}
                    <template x-if="selected !== 'custom'">
                        <div class="w-full bg-gray-100 border border-gray-200 rounded-lg p-2.5 text-sm text-gray-700" x-text="toEmail"></div>
                    </template>
                    <template x-if="selected === 'custom'">
                        <input type="email" x-ref="customToInput" x-model="customTo"
                               placeholder="Enter email address"
                               class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2.5 text-sm">
                    </template>

                    {{-- Hidden input that always submits the final value --}}
                    <input type="hidden" name="to" :value="finalTo">

                    @if (! $homeownerEmail && empty($pmEmail))
                        <p class="mt-1.5 text-xs text-yellow-700">No job site or PM email on this sale. Use Custom to enter a recipient.</p>
                    @endif
                </div>

                {{-- CC Addresses --}}
                <div x-data="{ ccEmails: [], ccInput: '' }">
                    <label class="block text-sm font-medium text-gray-700 mb-1">CC <span class="text-xs text-gray-400 font-normal">(optional)</span></label>
                    @if($customerContacts->isNotEmpty())
                    <div class="mb-2">
                        <p class="text-xs text-gray-500 mb-1.5">Quick-add from contacts:</p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach($customerContacts->filter(fn($c) => $c->email) as $contact)
                            <button type="button"
                                    @click="if(!ccEmails.includes('{{ $contact->email }}')) { ccEmails.push('{{ $contact->email }}') }"
                                    class="inline-flex items-center gap-1 px-2.5 py-1 bg-gray-100 text-gray-700 text-xs font-medium rounded-full border border-gray-300 hover:bg-indigo-50 hover:border-indigo-300 hover:text-indigo-700 transition-colors">
                                {{ $contact->name }}@if($contact->title) <span class="text-gray-400">&middot; {{ $contact->title }}</span>@endif
                            </button>
                            @endforeach
                        </div>
                    </div>
                    @endif
                    <div class="flex flex-wrap gap-1.5 mb-2" x-show="ccEmails.length > 0">
                        <template x-for="(email, i) in ccEmails" :key="i">
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-blue-50 text-blue-700 text-xs font-medium rounded-full border border-blue-200">
                                <span x-text="email"></span>
                                <input type="hidden" name="cc[]" :value="email">
                                <button type="button" @click="ccEmails.splice(i, 1)" class="text-blue-400 hover:text-blue-600 leading-none ml-1">&times;</button>
                            </span>
                        </template>
                    </div>
                    <div class="flex gap-2">
                        <input type="email" x-model="ccInput"
                               @keydown.enter.prevent="if(ccInput.trim() && !ccEmails.includes(ccInput.trim())) { ccEmails.push(ccInput.trim()); ccInput = ''; }"
                               placeholder="cc@example.com"
                               class="flex-1 bg-gray-50 border border-gray-300 rounded-lg p-2.5 text-sm">
                        <button type="button"
                                @click="if(ccInput.trim() && !ccEmails.includes(ccInput.trim())) { ccEmails.push(ccInput.trim()); ccInput = ''; }"
                                class="px-3 py-2 text-sm font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100">
                            Add
                        </button>
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Subject</label>
                    <input type="text" name="subject" value="{{ $emailSubject }}"
                           class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2.5 text-sm">
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Message</label>
                    <textarea name="body" rows="10"
                              class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2.5 text-sm font-mono">{{ $emailBody }}</textarea>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">PDF Format</label>
                    <select name="pdf_format" x-model="pdfFormat"
                            class="w-full bg-gray-50 border border-gray-300 rounded-lg p-2.5 text-sm">
                        <option value="detailed">Detailed — full line-by-line pricing</option>
                        <option value="simple">Simple — descriptions only, grand total</option>
                        <option value="room_totals">Room Totals — descriptions with room subtotals</option>
                    </select>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Attachment</label>
                    <a :href="'{{ route('pages.sales.pdf', $sale) }}' + (pdfFormat !== 'detailed' ? '?format=' + pdfFormat : '')"
                       target="_blank"
                       class="inline-flex items-center gap-2 px-3 py-2 bg-gray-50 border border-gray-200 rounded-lg text-sm text-gray-700 hover:bg-gray-100 hover:border-gray-300 transition-colors">
                        <svg class="w-4 h-4 text-red-500 flex-shrink-0" fill="currentColor" viewBox="0 0 20 20">
                            <path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 6a1 1 0 011-1h6a1 1 0 110 2H7a1 1 0 01-1-1zm1 3a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd"/>
                        </svg>
                        <span>Sale-{{ $sale->sale_number ?? $sale->id }}.pdf</span>
                        <span class="text-xs text-gray-400 ml-1">— click to preview</span>
                    </a>
                </div>

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Extra Attachment <span class="text-xs text-gray-400 font-normal">(optional)</span></label>
                    <input type="file" name="extra_attachment"
                           class="w-full text-sm text-gray-600 bg-gray-50 border border-gray-300 rounded-lg p-2 file:mr-3 file:py-1 file:px-3 file:text-xs file:font-medium file:border-0 file:bg-blue-50 file:text-blue-700 file:rounded hover:file:bg-blue-100">
                    <p class="mt-1 text-xs text-gray-400">Max 10 MB. Any file type.</p>
                </div>

                {{-- Read receipt --}}
                <div class="flex items-center gap-2 py-1">
                    <input type="checkbox" name="request_read_receipt" id="rr_sale_show" value="1"
                           class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                    <label for="rr_sale_show" class="text-sm text-gray-600 dark:text-gray-400 cursor-pointer">
                        Request read receipt
                        <span class="text-xs text-gray-400">(tracking pixel + Outlook read request)</span>
                    </label>
                </div>

                <p class="text-xs text-gray-400">
                    @if (auth()->user()->microsoftAccount?->mail_connected)
                        Sending from <strong>{{ auth()->user()->microsoftAccount->email }}</strong> via your personal MS365 account (Track 2).
                    @else
                        Sending from the shared mailbox via Track 1.
                    @endif
                </p>
            </div>
            <div class="flex items-center justify-between px-6 py-4 border-t border-gray-100">
                <button type="button" @click="open = false"
                        class="px-4 py-2 text-sm font-medium text-gray-700 bg-white border border-gray-300 rounded-lg hover:bg-gray-50">
                    Cancel
                </button>
                <button type="submit"
                        class="px-5 py-2.5 text-sm font-medium text-white bg-purple-700 rounded-lg hover:bg-purple-800">
                    Send Sale Email
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Add Deposit Modal --}}
<div id="add-deposit-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-lg">
        <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
            <h2 class="text-base font-semibold text-gray-900 dark:text-white">Record Deposit</h2>
            <button type="button" onclick="document.getElementById('add-deposit-modal').classList.add('hidden')"
                class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <form action="{{ route('pages.sales.deposits.store', $sale) }}" method="POST">
            @csrf
            <div class="px-6 py-5 space-y-4">

                {{-- Payer --}}
                @if($depositPayerOptions->isNotEmpty())
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Paid by</label>
                        <select name="payer_type" class="w-full text-sm border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                            onchange="updatePayerCustomer(this)">
                            <option value="">— Select payer —</option>
                            @foreach($depositPayerOptions as $opt)
                                <option value="{{ $opt['type'] }}" data-customer-id="{{ $opt['customer']->id }}">
                                    {{ $opt['customer']->company_name ?: $opt['customer']->name ?: '(unnamed)' }}
                                    @if(count($depositPayerOptions) > 1)
                                        — {{ $opt['type'] === 'parent' ? 'Parent' : 'Job Site' }}
                                    @endif
                                </option>
                            @endforeach
                        </select>
                        <input type="hidden" name="payer_customer_id" id="payer_customer_id_input">
                    </div>
                @endif

                {{-- Amount + Date --}}
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Amount <span class="text-red-500">*</span></label>
                        <div class="relative">
                            <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-500">$</span>
                            <input type="text" inputmode="decimal" name="amount" required
                                class="w-full text-sm border border-gray-300 dark:border-gray-600 rounded-lg pl-7 pr-3 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                                placeholder="0.00"
                                onblur="if(this.value!==''&&!isNaN(parseFloat(this.value)))this.value=parseFloat(this.value).toFixed(2)">
                        </div>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Date <span class="text-red-500">*</span></label>
                        <input type="date" name="payment_date" required value="{{ date('Y-m-d') }}"
                            class="w-full text-sm border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                    </div>
                </div>

                {{-- Method + Reference --}}
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Method <span class="text-red-500">*</span></label>
                        <select name="payment_method" required
                            class="w-full text-sm border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                            @foreach($depositPaymentMethods as $key => $label)
                                <option value="{{ $key }}" {{ $key === 'e-transfer' ? 'selected' : '' }}>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Reference #</label>
                        <input type="text" name="reference_number" maxlength="100"
                            class="w-full text-sm border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                            placeholder="Cheque #, transaction ID…">
                    </div>
                </div>

                {{-- Notes --}}
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Notes</label>
                    <input type="text" name="notes" maxlength="500"
                        class="w-full text-sm border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                        placeholder="Optional note…">
                </div>

                <p class="text-xs text-blue-600 dark:text-blue-400 bg-blue-50 dark:bg-blue-900/30 rounded-lg px-3 py-2">
                    This deposit will automatically be applied as a payment when the next invoice is created for this sale.
                </p>
            </div>

            <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700 flex justify-between">
                <button type="button" onclick="document.getElementById('add-deposit-modal').classList.add('hidden')"
                    class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-600">
                    Cancel
                </button>
                <button type="submit"
                    class="px-5 py-2 text-sm font-medium text-white bg-green-600 hover:bg-green-700 rounded-lg">
                    Record Deposit
                </button>
            </div>
        </form>
    </div>
</div>

{{-- Apply Credit Modal --}}
@if($availableCredits->isNotEmpty())
<div id="apply-credit-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black/50 p-4">
    <div class="bg-white dark:bg-gray-800 rounded-xl shadow-2xl w-full max-w-lg">
        <div class="px-6 py-4 border-b border-gray-200 dark:border-gray-700 flex items-center justify-between">
            <h2 class="text-base font-semibold text-gray-900 dark:text-white">Apply Store Credit</h2>
            <button type="button" onclick="document.getElementById('apply-credit-modal').classList.add('hidden')"
                class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                </svg>
            </button>
        </div>

        <form action="{{ route('pages.sales.apply-credit', $sale) }}" method="POST">
            @csrf
            <div class="px-6 py-5 space-y-4">
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Credit <span class="text-red-500">*</span></label>
                    <select name="customer_credit_id" required
                        class="w-full text-sm border border-gray-300 dark:border-gray-600 rounded-lg px-3 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-white">
                        @foreach($availableCredits as $credit)
                            <option value="{{ $credit->id }}">
                                {{ $credit->credit_number }} — ${{ number_format($credit->remaining_balance, 2) }} remaining
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">Amount to apply <span class="text-red-500">*</span></label>
                    <div class="relative">
                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-gray-500">$</span>
                        <input type="text" inputmode="decimal" name="amount" required
                            class="w-full text-sm border border-gray-300 dark:border-gray-600 rounded-lg pl-7 pr-3 py-2 bg-white dark:bg-gray-700 text-gray-900 dark:text-white"
                            placeholder="0.00"
                            onblur="if(this.value!==''&&!isNaN(parseFloat(this.value)))this.value=parseFloat(this.value).toFixed(2)">
                    </div>
                </div>
            </div>
            <div class="px-6 py-4 border-t border-gray-200 dark:border-gray-700 flex justify-between">
                <button type="button" onclick="document.getElementById('apply-credit-modal').classList.add('hidden')"
                    class="px-4 py-2 text-sm font-medium text-gray-700 dark:text-gray-300 bg-white dark:bg-gray-700 border border-gray-300 dark:border-gray-600 rounded-lg hover:bg-gray-50 dark:hover:bg-gray-600">
                    Cancel
                </button>
                <button type="submit"
                    class="px-5 py-2 text-sm font-medium text-white bg-emerald-600 hover:bg-emerald-700 rounded-lg">
                    Apply Credit
                </button>
            </div>
        </form>
    </div>
</div>
@endif

<script>
function updatePayerCustomer(select) {
    const opt = select.options[select.selectedIndex];
    document.getElementById('payer_customer_id_input').value = opt.dataset.customerId || '';
}
</script>


<x-modals.sent-email-modal type="sale" :related-id="$sale->id" />
</x-admin-layout>
