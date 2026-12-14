{{-- resources/views/pages/purchase-orders/show.blade.php --}}
<x-app-layout>
    <div class="py-6">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">

            {{-- Header --}}
            <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">
                        {{ $purchaseOrder->po_number }}
                    </h1>
                    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-gray-600 dark:text-gray-300">

                        @php
                            $statusColors = [
                                'pending'   => 'bg-yellow-100 text-yellow-800 dark:bg-yellow-900 dark:text-yellow-300',
                                'ordered'   => 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300',
                                'received'  => 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300',
                                'delivered' => 'bg-teal-700 text-white dark:bg-teal-800',
                                'cancelled' => 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300',
                            ];
                            $statusColor = $statusColors[$purchaseOrder->status] ?? 'bg-gray-100 text-gray-800';
                        @endphp

                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $statusColor }}">
                            {{ $purchaseOrder->status_label }}
                        </span>
                        @if ($purchaseOrder->isPartiallyReceived())
                        <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-medium text-amber-800 dark:bg-amber-900 dark:text-amber-300">
                            Partially received
                        </span>
                        @endif

                        @if($purchaseOrder->sale)
                        <span class="text-gray-400">•</span>
                        <span>Sale:
                            <a href="{{ route('pages.sales.show', $purchaseOrder->sale) }}"
                               class="font-semibold text-blue-600 hover:underline dark:text-blue-400">
                                {{ $purchaseOrder->sale->sale_number }}
                            </a>
                        </span>

                        @if($purchaseOrder->sale->customer_name)
                            <span class="text-gray-400">•</span>
                            <span>{{ $purchaseOrder->sale->customer_name }}</span>
                        @endif
                        @else
                        <span class="text-gray-400">•</span>
                        <span class="text-gray-500 dark:text-gray-400">Stock PO</span>
                        @endif

                        @if($purchaseOrder->sent_at)
                            <span class="text-gray-400">•</span>
                            <button type="button"
                                    onclick="window.dispatchEvent(new Event('open-sent-email-modal'))"
                                    class="inline-flex items-center gap-1 text-green-600 hover:text-green-800 dark:text-green-400 dark:hover:text-green-300 underline decoration-dotted underline-offset-2 text-sm cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                </svg>
                                Sent {{ $purchaseOrder->sent_at->format('M j, Y') }}
                            </button>
                        @endif
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    @if($purchaseOrder->sale)
                    <a href="{{ route('pages.sales.show', $purchaseOrder->sale) }}"
                       class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700 dark:focus:ring-gray-700">
                        Back to Sale
                    </a>
                    @else
                    <a href="{{ route('pages.purchase-orders.index') }}"
                       class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 focus:outline-none focus:ring-4 focus:ring-gray-200 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700 dark:focus:ring-gray-700">
                        Back to POs
                    </a>
                    @endif

                    @can('edit purchase orders')
                    <a href="{{ route('pages.purchase-orders.edit', $purchaseOrder) }}"
                       class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">
                        Edit
                    </a>
                    @endcan

                    @can('edit purchase orders')
                    @if ($purchaseOrder->canReceive())
                    <a href="{{ route('pages.purchase-orders.receive.form', $purchaseOrder) }}"
                       class="inline-flex items-center gap-1.5 rounded-lg bg-green-700 px-4 py-2 text-sm font-medium text-white hover:bg-green-800 focus:outline-none focus:ring-4 focus:ring-green-300 dark:bg-green-600 dark:hover:bg-green-700 dark:focus:ring-green-800">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        Receive items
                    </a>
                    @endif
                    @endcan

                    <a href="{{ route('pages.purchase-orders.pdf', $purchaseOrder) }}" target="_blank"
                       class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">
                        Print PDF
                    </a>

                    @if ($purchaseOrder->status === 'received')
                    <a href="{{ route('pages.purchase-orders.tags', $purchaseOrder) }}" target="_blank"
                       class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/>
                        </svg>
                        Print Tags
                    </a>
                    @endif

                    @can('edit purchase orders')
                    <button type="button"
                            onclick="document.getElementById('send-email-modal').classList.remove('hidden')"
                            class="inline-flex items-center rounded-lg bg-blue-700 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300 dark:bg-blue-600 dark:hover:bg-blue-700 dark:focus:ring-blue-800">
                        Send to Vendor
                    </button>
                    @endcan

                    {{-- AP: Record Bill (stays available until every item is fully billed) --}}
                    @can('create bills')
                    @if ($hasRemainingToBill)
                        <a href="{{ route('admin.bills.create', ['purchase_order' => $purchaseOrder->id]) }}"
                           class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">
                            <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.5v15m7.5-7.5h-15"/>
                            </svg>
                            Record Bill
                        </a>
                    @endif
                    @endcan

                    @can('delete purchase orders')
                    <form method="POST" action="{{ route('pages.purchase-orders.destroy', $purchaseOrder) }}"
                          onsubmit="return confirm('Delete this purchase order? It can be restored by an admin.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                                class="inline-flex items-center rounded-lg border border-red-300 bg-white px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50 focus:outline-none focus:ring-4 focus:ring-red-200 dark:border-red-700 dark:bg-gray-800 dark:text-red-400 dark:hover:bg-gray-700 dark:focus:ring-red-900">
                            Delete
                        </button>
                    </form>
                    @endcan

                    @role('admin')
                    <form method="POST" action="{{ route('pages.purchase-orders.force-destroy', $purchaseOrder) }}"
                          onsubmit="return confirm('PERMANENTLY delete {{ $purchaseOrder->po_number }}? This cannot be undone.')">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                                class="inline-flex items-center rounded-lg bg-red-700 px-4 py-2 text-sm font-medium text-white hover:bg-red-800 focus:outline-none focus:ring-4 focus:ring-red-300 dark:bg-red-800 dark:hover:bg-red-900 dark:focus:ring-red-900">
                            Permanently Delete
                        </button>
                    </form>
                    @endrole
                </div>
            </div>

            {{-- QR Code --}}
            @php
                $mobileUrl = route('mobile.purchase-orders.show', $purchaseOrder);
                $qrSvg = \SimpleSoftwareIO\QrCode\Facades\QrCode::size(96)->margin(1)->generate($mobileUrl);
            @endphp
            <div class="mb-4 flex items-center gap-3 rounded-lg border border-gray-200 bg-white px-4 py-3 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="shrink-0 rounded border border-gray-200 bg-white p-1 dark:border-gray-600">
                    {!! $qrSvg !!}
                </div>
                <div>
                    <p class="text-xs font-semibold text-gray-700 dark:text-gray-300">Mobile view</p>
                    <p class="text-xs text-gray-500 dark:text-gray-400">Scan to open on a mobile device</p>
                    <a href="{{ $mobileUrl }}" target="_blank"
                       class="mt-1 inline-block text-xs text-blue-600 hover:underline dark:text-blue-400">
                        Open mobile view →
                    </a>
                </div>
            </div>

            {{-- PO Navigation --}}
            <div class="mb-4 flex items-center justify-between rounded-lg border border-gray-200 bg-white px-3 py-2 shadow-sm dark:border-gray-700 dark:bg-gray-800">

                {{-- Prev --}}
                @if($prev)
                    <a href="{{ route('pages.purchase-orders.show', $prev) }}"
                       class="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-sm font-medium text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                        Prev
                    </a>
                @else
                    <span class="inline-flex items-center gap-1 px-3 py-1.5 text-sm font-medium text-gray-300 dark:text-gray-600 cursor-not-allowed select-none">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
                        Prev
                    </span>
                @endif

                {{-- Centre: position + jump --}}
                <div class="flex items-center gap-3">
                    <span class="text-xs text-gray-500 dark:text-gray-400 whitespace-nowrap">
                        @if($purchaseOrder->sale_id)
                            PO {{ $position }} of {{ $total }} &mdash; Sale #{{ $purchaseOrder->sale->sale_number }}
                        @else
                            Stock PO {{ $position }} of {{ $total }}
                        @endif
                    </span>
                    <form method="GET" action="{{ route('pages.purchase-orders.jump') }}" class="flex items-center gap-1.5">
                        <input type="text" name="q" placeholder="PO #" autocomplete="off"
                               class="w-20 rounded-lg border border-gray-300 bg-white px-2 py-1 text-xs text-gray-900 focus:border-blue-500 focus:ring-1 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                        <button type="submit"
                                class="rounded-lg border border-gray-300 bg-gray-50 px-2.5 py-1 text-xs font-medium text-gray-700 hover:bg-gray-100 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-300 dark:hover:bg-gray-600">
                            Go
                        </button>
                    </form>
                </div>

                {{-- Next --}}
                @if($next)
                    <a href="{{ route('pages.purchase-orders.show', $next) }}"
                       class="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-sm font-medium text-gray-600 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-gray-700 dark:hover:text-white">
                        Next
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    </a>
                @else
                    <span class="inline-flex items-center gap-1 px-3 py-1.5 text-sm font-medium text-gray-300 dark:text-gray-600 cursor-not-allowed select-none">
                        Next
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    </span>
                @endif

            </div>

            {{-- Flash --}}
            @if (session('success'))
                <div class="mb-6 flex items-center rounded-lg border border-green-200 bg-green-50 p-4 text-green-800 dark:border-green-900 dark:bg-gray-800 dark:text-green-400" role="alert">
                    <span class="text-sm font-medium">{{ session('success') }}</span>
                </div>
            @endif
            @if (session('error'))
                <div class="mb-6 flex items-center rounded-lg border border-red-200 bg-red-50 p-4 text-red-800 dark:border-red-900 dark:bg-gray-800 dark:text-red-400" role="alert">
                    <span class="text-sm font-medium">{{ session('error') }}</span>
                </div>
            @endif
            @if (session('warning'))
                <div class="mb-6 flex items-center rounded-lg border border-yellow-300 bg-yellow-50 p-4 text-yellow-800 dark:border-yellow-700 dark:bg-yellow-900/30 dark:text-yellow-200" role="alert">
                    <span class="text-sm font-medium">{{ session('warning') }}</span>
                </div>
            @endif

            {{-- Lines no longer on the sale (product changed there after ordering) --}}
            @php $detachedLines = $purchaseOrder->sale_id ? $purchaseOrder->items->each(fn ($i) => $i->setRelation('purchaseOrder', $purchaseOrder))->filter(fn ($i) => $i->isDetachedFromSale() && $i->remainingQty() > 0) : collect(); @endphp
            @if ($detachedLines->isNotEmpty())
                <div class="mb-6 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200">
                    <span class="font-semibold">{{ $detachedLines->pluck('item_name')->implode(', ') }}</span>
                    {{ $detachedLines->count() === 1 ? 'is' : 'are' }} no longer on the sale, usually because the product was changed there.
                    Receiving {{ $detachedLines->count() === 1 ? 'it' : 'them' }} won't reserve stock for the job or make a pick ticket.
                    Edit the PO to add the new product from the sale and delete the old line.
                </div>
            @endif

            {{-- Receiving progress (based on inventory receipts, not the status) --}}
            @if ($purchaseOrder->hasReceipts() && in_array($purchaseOrder->status, ['pending', 'ordered']))
                <div class="mb-6 rounded-lg border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-700 dark:bg-amber-900/30 dark:text-amber-200">
                    @if ($purchaseOrder->isFullyReceived())
                        <span class="font-semibold">Already fully received</span> on {{ $purchaseOrder->receivedSummary() }}.
                        Nothing on this PO is left to receive, so it won't show as needing receiving.
                    @else
                        <span class="font-semibold">Partially received</span> &mdash; received so far on {{ $purchaseOrder->receivedSummary() }}.
                        <ul class="mt-2 space-y-0.5">
                            @foreach ($purchaseOrder->items as $line)
                                @if ($line->remainingQty() > 0)
                                    <li>{{ $line->item_name }}: <strong>{{ $line->remainingQty() }} {{ $line->unit }}</strong> still to receive (ordered {{ $line->quantity }}, received {{ $line->receivedQty() }})</li>
                                @endif
                            @endforeach
                        </ul>
                    @endif
                </div>
            @endif

            {{-- Details Card --}}
            <div class="mb-6 rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Purchase Order Details</h2>
                </div>
                <div class="grid grid-cols-1 gap-6 p-6 sm:grid-cols-2 lg:grid-cols-3">

                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Vendor</p>
                        <p class="mt-1 text-sm font-semibold text-gray-900 dark:text-white">{{ $purchaseOrder->vendor->company_name }}</p>
                        @if($purchaseOrder->vendor->email)
                            <p class="text-sm text-gray-600 dark:text-gray-300">{{ $purchaseOrder->vendor->email }}</p>
                        @endif
                        @if($purchaseOrder->vendor->phone)
                            <p class="text-sm text-gray-500 dark:text-gray-400">{{ $purchaseOrder->vendor->phone }}</p>
                        @endif
                    </div>

                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">PO Number</p>
                        <p class="mt-1 text-sm font-semibold text-gray-900 dark:text-white">{{ $purchaseOrder->po_number }}</p>
                        @if($purchaseOrder->vendor_order_number)
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Vendor Order #: <span class="font-medium text-gray-700 dark:text-gray-300">{{ $purchaseOrder->vendor_order_number }}</span></p>
                        @endif
                    </div>

                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Status</p>
                        <p class="mt-1">
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $statusColor }}">
                                {{ $purchaseOrder->status_label }}
                            </span>
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Expected Delivery</p>
                        <p class="mt-1 text-sm text-gray-900 dark:text-white">
                            {{ $purchaseOrder->expected_delivery_date?->format('M j, Y') ?? '—' }}
                        </p>
                    </div>

                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Fulfillment</p>
                        <p class="mt-1 text-sm text-gray-900 dark:text-white">{{ $purchaseOrder->fulfillment_label }}</p>
                        @if($purchaseOrder->delivery_address)
                            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400 whitespace-pre-line">{{ $purchaseOrder->delivery_address }}</p>
                        @endif
                        @if($purchaseOrder->pickup_at)
                            <p class="mt-1 text-xs text-gray-700 dark:text-gray-300">
                                Pickup: <span class="font-medium">{{ $purchaseOrder->pickup_at->format('M j, Y g:i A') }}</span>
                                @if($purchaseOrder->calendar_event_id)
                                    <span class="ml-1 inline-flex items-center rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-700 dark:bg-green-900/30 dark:text-green-400">Synced</span>
                                @endif
                            </p>
                        @endif
                    </div>

                    <div>
                        <p class="text-xs font-medium uppercase tracking-wide text-gray-500 dark:text-gray-400">Ordered By</p>
                        <p class="mt-1 text-sm text-gray-900 dark:text-white">{{ $purchaseOrder->orderedBy->name ?? '—' }}</p>
                        <p class="text-xs text-gray-500 dark:text-gray-400">{{ $purchaseOrder->created_at->format('M j, Y') }}</p>
                    </div>

                </div>
            </div>

            {{-- Items Table --}}
            <div class="mb-6 rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Items</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm text-gray-700 dark:text-gray-300">
                        <thead class="border-b border-gray-200 bg-gray-50 text-xs uppercase text-gray-500 dark:border-gray-700 dark:bg-gray-700/40 dark:text-gray-400">
                            <tr>
                                <th class="px-6 py-3">Item</th>
                                <th class="px-6 py-3 text-right">Qty</th>
                                <th class="px-6 py-3">Unit</th>
                                <th class="px-6 py-3 text-right">Unit Cost</th>
                                <th class="px-6 py-3 text-right">Total</th>
                                <th class="px-6 py-3 text-right">Billed</th>
                                <th class="px-6 py-3 text-right">Remaining</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                            @foreach($purchaseOrder->vendorLines() as $line)
                                @if($line->is_combined)
                                    {{-- Same material for several rooms: one line on the vendor's PO --}}
                                    <tr class="bg-indigo-50/50 dark:bg-indigo-900/10">
                                        <td class="px-6 py-4">
                                            <div class="font-medium text-gray-900 dark:text-white">{{ $line->item_name }}</div>
                                            @foreach ($line->members as $member)
                                                <x-po.detached-badge :item="$member" :po="$purchaseOrder" />
                                            @endforeach
                                            <div class="mt-1 flex flex-wrap items-center gap-2">
                                                <span class="inline-flex items-center rounded-full bg-indigo-100 px-2 py-0.5 text-xs font-medium text-indigo-700 dark:bg-indigo-900/40 dark:text-indigo-300">
                                                    Combined for vendor · {{ $line->members->count() }} rooms
                                                </span>
                                                @can('edit purchase orders')
                                                    <form method="POST" action="{{ route('pages.purchase-orders.split-vendor-group', [$purchaseOrder, $line->vendor_group]) }}"
                                                          onsubmit="return confirm('Split this combined line back into one line per room on the vendor\'s PO?')">
                                                        @csrf
                                                        <button class="text-xs font-medium text-indigo-700 hover:underline dark:text-indigo-300">Split back out</button>
                                                    </form>
                                                @endcan
                                            </div>
                                            @if($line->po_notes)
                                                <div class="mt-1 text-xs text-gray-500 dark:text-gray-400 whitespace-pre-line">{{ $line->po_notes }}</div>
                                            @endif
                                        </td>
                                        <td class="px-6 py-4 text-right font-semibold">{{ $line->quantity }}</td>
                                        <td class="px-6 py-4 text-gray-500 dark:text-gray-400">{{ $line->unit }}</td>
                                        <td class="px-6 py-4 text-right">${{ number_format($line->cost_price, 2) }}</td>
                                        <td class="px-6 py-4 text-right font-semibold">${{ number_format($line->cost_total, 2) }}</td>
                                        <td colspan="2"></td>
                                    </tr>
                                    @foreach($line->members as $item)
                                        @php $billableRow = $billableQty[$item->id] ?? null; @endphp
                                        <tr class="text-xs text-gray-600 dark:text-gray-400">
                                            <td class="py-2 pl-12 pr-6">↳ {{ $item->saleItem?->room?->room_name ?: 'Unnamed Room' }}</td>
                                            <td class="px-6 py-2 text-right">{{ $item->quantity }}</td>
                                            <td class="px-6 py-2">{{ $item->unit }}</td>
                                            <td class="px-6 py-2"></td>
                                            <td class="px-6 py-2 text-right">${{ number_format($item->cost_total, 2) }}</td>
                                            <td class="px-6 py-2 text-right">
                                                {{ $billableRow ? rtrim(rtrim(number_format($billableRow['billed'], 2), '0'), '.') : '—' }}
                                            </td>
                                            <td class="px-6 py-2 text-right {{ $billableRow && $billableRow['remaining'] > 0 ? 'text-amber-600 dark:text-amber-400 font-medium' : 'text-gray-400' }}">
                                                {{ $billableRow ? rtrim(rtrim(number_format($billableRow['remaining'], 2), '0'), '.') : '—' }}
                                            </td>
                                        </tr>
                                    @endforeach
                                @else
                                    @php $item = $line->members->first(); @endphp
                                @php $billableRow = $billableQty[$item->id] ?? null; @endphp
                                <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                                    <td class="px-6 py-4">
                                        <div class="font-medium text-gray-900 dark:text-white">{{ $item->item_name }}</div>
                                        <x-po.detached-badge :item="$item" :po="$purchaseOrder" />
                                        @if($item->po_notes)
                                            <div class="mt-1 text-xs text-gray-500 dark:text-gray-400 whitespace-pre-line">{{ $item->po_notes }}</div>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 text-right">{{ $item->quantity }}</td>
                                    <td class="px-6 py-4 text-gray-500 dark:text-gray-400">{{ $item->unit }}</td>
                                    <td class="px-6 py-4 text-right">${{ number_format($item->cost_price, 2) }}</td>
                                    <td class="px-6 py-4 text-right font-semibold">${{ number_format($item->cost_total, 2) }}</td>
                                    <td class="px-6 py-4 text-right text-gray-500 dark:text-gray-400">
                                        {{ $billableRow ? rtrim(rtrim(number_format($billableRow['billed'], 2), '0'), '.') : '—' }}
                                    </td>
                                    <td class="px-6 py-4 text-right {{ $billableRow && $billableRow['remaining'] > 0 ? 'text-amber-600 dark:text-amber-400 font-medium' : 'text-gray-400' }}">
                                        {{ $billableRow ? rtrim(rtrim(number_format($billableRow['remaining'], 2), '0'), '.') : '—' }}
                                    </td>
                                </tr>
                                @endif
                            @endforeach
                        </tbody>
                        <tfoot class="border-t-2 border-gray-300 bg-gray-50 dark:border-gray-600 dark:bg-gray-700/40">
                            <tr>
                                <td colspan="4" class="px-6 py-4 text-right text-sm font-bold text-gray-900 dark:text-white">Grand Total</td>
                                <td class="px-6 py-4 text-right text-sm font-bold text-gray-900 dark:text-white">
                                    ${{ number_format($purchaseOrder->items->sum('cost_total'), 2) }}
                                </td>
                                <td colspan="2"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>

            {{-- Bills --}}
            @can('view bills')
            <div class="mb-6 rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">
                        Bills
                        @if ($bills->isNotEmpty())
                            <span class="ml-1.5 text-xs font-normal text-gray-400">({{ $bills->count() }})</span>
                        @endif
                    </h2>
                </div>
                @if ($bills->isEmpty())
                    <div class="px-6 py-8 text-center text-sm text-gray-400">No bills recorded yet.</div>
                @else
                    @php
                        $billStatusColors = [
                            'draft'    => 'bg-gray-100 text-gray-800 dark:bg-gray-700 dark:text-gray-300',
                            'pending'  => 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300',
                            'approved' => 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300',
                            'paid'     => 'bg-purple-100 text-purple-800 dark:bg-purple-900 dark:text-purple-300',
                            'overdue'  => 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300',
                            'voided'   => 'bg-gray-100 text-gray-500 dark:bg-gray-700 dark:text-gray-400',
                        ];
                    @endphp
                    <div class="overflow-x-auto">
                        <table class="w-full text-left text-sm text-gray-700 dark:text-gray-300">
                            <thead class="border-b border-gray-200 bg-gray-50 text-xs uppercase text-gray-500 dark:border-gray-700 dark:bg-gray-700/40 dark:text-gray-400">
                                <tr>
                                    <th class="px-6 py-3">Reference #</th>
                                    <th class="px-6 py-3">Date</th>
                                    <th class="px-6 py-3">Status</th>
                                    <th class="px-6 py-3 text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                @foreach ($bills as $bill)
                                    <tr class="hover:bg-gray-50 dark:hover:bg-gray-700/30">
                                        <td class="px-6 py-4">
                                            <a href="{{ route('admin.bills.show', $bill) }}"
                                               class="font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-400">
                                                {{ $bill->reference_number }}
                                            </a>
                                        </td>
                                        <td class="px-6 py-4 text-gray-500 dark:text-gray-400">{{ $bill->bill_date?->format('M j, Y') }}</td>
                                        <td class="px-6 py-4">
                                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $billStatusColors[$bill->status] ?? 'bg-gray-100 text-gray-800' }}">
                                                {{ $bill->status_label }}
                                            </span>
                                        </td>
                                        <td class="px-6 py-4 text-right font-semibold">${{ number_format($bill->grand_total, 2) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
            @endcan

            {{-- Special Instructions --}}
            @if(trim(strip_tags($purchaseOrder->special_instructions ?? '')))
                <div class="mb-6 rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                    <div class="border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Special Instructions</h2>
                    </div>
                    <div class="p-6 text-sm text-gray-700 dark:text-gray-300 rich-text-content">
                        {!! $purchaseOrder->special_instructions !!}
                    </div>
                </div>
            @endif

            {{-- Order Confirmations --}}
            <div class="mb-6">
                @include('pages.purchase-orders._documents', ['purchaseOrder' => $purchaseOrder])
            </div>

        </div>
    </div>

    {{-- Send Email Modal --}}
    @can('edit purchase orders')
    <div id="send-email-modal"
         class="fixed inset-0 z-50 hidden flex items-center justify-center bg-black/50 p-4"
         onclick="if(event.target===this) this.classList.add('hidden')">
        <div class="w-full max-w-lg rounded-xl bg-white shadow-xl dark:bg-gray-800"
             onclick="event.stopPropagation()">

            <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">Send PO to Vendor</h3>
                <button type="button"
                        onclick="document.getElementById('send-email-modal').classList.add('hidden')"
                        class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                    <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>

            <form method="POST" action="{{ route('pages.purchase-orders.send-email', $purchaseOrder) }}">
                @csrf
                <div class="space-y-4 p-6">

                    <div>
                        <label for="email-to" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">To</label>
                        <input type="email" id="email-to" name="to" required
                               value="{{ $purchaseOrder->vendor->email }}"
                               class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                    </div>

                    {{-- CC Addresses --}}
                    <div x-data="{ ccEmails: [], ccInput: '' }">
                        <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">CC <span class="text-xs text-gray-400 font-normal">(optional)</span></label>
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
                                   class="flex-1 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                            <button type="button"
                                    @click="if(ccInput.trim() && !ccEmails.includes(ccInput.trim())) { ccEmails.push(ccInput.trim()); ccInput = ''; }"
                                    class="px-3 py-2 text-sm font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100 dark:bg-blue-900/30 dark:text-blue-400 dark:border-blue-700">
                                Add
                            </button>
                        </div>
                    </div>

                    <div>
                        <label for="email-subject" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Subject</label>
                        <input type="text" id="email-subject" name="subject" required
                               value="Purchase Order {{ $purchaseOrder->po_number }} — RM Flooring"
                               class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                    </div>

                    @php
                        $emailBody = 'Please find attached Purchase Order ' . $purchaseOrder->po_number . ' from RM Flooring.' . "\n\n";
                        if ($purchaseOrder->expected_delivery_date) {
                            $emailBody .= 'Expected Delivery: ' . $purchaseOrder->expected_delivery_date->format('F j, Y') . "\n";
                        }
                        if ($purchaseOrder->fulfillment_method !== 'pickup' && $purchaseOrder->delivery_address) {
                            $emailBody .= 'Delivery Address: ' . $purchaseOrder->delivery_address . "\n";
                        } elseif ($purchaseOrder->fulfillment_method === 'pickup') {
                            $emailBody .= 'Fulfillment: Pickup — we will pick up from your location.' . "\n";
                        }
                        if ($purchaseOrder->special_instructions) {
                            $emailBody .= "\nSpecial Instructions: " . strip_tags($purchaseOrder->special_instructions) . "\n";
                        }
                        $emailBody .= "\nPlease confirm receipt of this order.\n\nThank you,\nRM Flooring";
                    @endphp
                    <div>
                        <label for="email-body" class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Message</label>
                        <textarea id="email-body" name="body" rows="6" required
                                  class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">{{ $emailBody }}</textarea>
                    </div>

                    {{-- Read receipt --}}
                    <div class="flex items-center gap-2 py-1">
                        <input type="checkbox" name="request_read_receipt" id="rr_po" value="1"
                               class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                        <label for="rr_po" class="text-sm text-gray-600 dark:text-gray-400 cursor-pointer">
                            Request read receipt
                            <span class="text-xs text-gray-400">(tracking pixel + Outlook read request)</span>
                        </label>
                    </div>

                    <p class="text-xs text-gray-500 dark:text-gray-400">
                        The PO PDF will be attached automatically.
                        @if($purchaseOrder->sent_at)
                            <span class="text-amber-600 dark:text-amber-400">Previously sent {{ $purchaseOrder->sent_at->format('M j, Y') }}.</span>
                        @endif
                    </p>

                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 px-6 py-4 dark:border-gray-700">
                    <button type="button"
                            onclick="document.getElementById('send-email-modal').classList.add('hidden')"
                            class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-700 dark:text-gray-200 dark:hover:bg-gray-600">
                        Cancel
                    </button>
                    <button type="submit"
                            class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300 dark:bg-blue-600 dark:hover:bg-blue-700 dark:focus:ring-blue-800">
                        Send Email
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endcan


<x-modals.sent-email-modal type="purchase_order" :related-id="$purchaseOrder->id" />
</x-app-layout>
