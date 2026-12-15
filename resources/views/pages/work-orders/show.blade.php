{{-- resources/views/pages/work-orders/show.blade.php --}}
<x-app-layout>
    <div class="py-6">
        <div class="max-w-5xl mx-auto px-4 sm:px-6 lg:px-8">

            {{-- Header --}}
            <div class="mb-6 flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ $workOrder->wo_number }}</h1>
                    <div class="mt-2 flex flex-wrap items-center gap-2 text-sm text-gray-600 dark:text-gray-300">

                        @php
                            $statusColors = [
                                'created'     => 'bg-gray-100 text-gray-700 dark:bg-gray-700 dark:text-gray-300',
                                'scheduled'   => 'bg-blue-100 text-blue-800 dark:bg-blue-900 dark:text-blue-300',
                                'in_progress' => 'bg-amber-100 text-amber-800 dark:bg-amber-900 dark:text-amber-300',
                                'completed'   => 'bg-green-100 text-green-800 dark:bg-green-900 dark:text-green-300',
                                'cancelled'   => 'bg-red-100 text-red-800 dark:bg-red-900 dark:text-red-300',
                            ];
                        @endphp

                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium {{ $statusColors[$workOrder->status] ?? 'bg-gray-100 text-gray-700' }}">
                            {{ $workOrder->status_label }}
                        </span>

                        <span class="text-gray-400">•</span>
                        <span>Sale:
                            <a href="{{ route('pages.sales.show', $sale) }}"
                               class="font-semibold text-blue-600 hover:underline dark:text-blue-400">
                                {{ $sale->sale_number }}
                            </a>
                        </span>

                        @if($sale->customer_name)
                            <span class="text-gray-400">•</span>
                            <span>{{ $sale->customer_name }}</span>
                        @endif

                        @if($workOrder->calendar_synced)
                            <span class="text-gray-400">•</span>
                            <span class="inline-flex items-center gap-1 text-xs text-green-600 dark:text-green-400">
                                <span class="h-1.5 w-1.5 rounded-full bg-green-500 inline-block"></span>
                                On RM – Installations calendar
                            </span>
                        @endif

                        @if($workOrder->sent_at)
                            <span class="text-gray-400">•</span>
                            <button type="button"
                                    onclick="window.dispatchEvent(new Event('open-sent-email-modal'))"
                                    class="inline-flex items-center gap-1 text-green-600 hover:text-green-800 dark:text-green-400 dark:hover:text-green-300 underline decoration-dotted underline-offset-2 text-sm cursor-pointer">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                                          d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
                                </svg>
                                Sent {{ $workOrder->sent_at->format('M j, Y') }}
                            </button>
                        @endif
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('pages.sales.show', $sale) }}"
                       class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">
                        Back to Sale
                    </a>

                    @can('edit work orders')
                    <a href="{{ route('pages.sales.work-orders.edit', [$sale, $workOrder]) }}"
                       class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">
                        Edit
                    </a>
                    @endcan

                    <a href="{{ route('pages.sales.work-orders.pdf', [$sale, $workOrder]) }}" target="_blank"
                       class="inline-flex items-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">
                        Print PDF
                    </a>

                    @can('edit work orders')
                    <button type="button"
                            onclick="document.getElementById('send-email-modal').classList.remove('hidden')"
                            class="inline-flex items-center rounded-lg bg-blue-700 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800 focus:outline-none focus:ring-4 focus:ring-blue-300 dark:bg-blue-600 dark:hover:bg-blue-700 dark:focus:ring-blue-800">
                        Send to Installer
                    </button>
                    @endcan

                    @can('manage signing requests')
                    <button type="button"
                            onclick="document.getElementById('request-signature-modal').classList.remove('hidden')"
                            class="inline-flex items-center gap-1 rounded-lg bg-green-700 px-4 py-2 text-sm font-medium text-white hover:bg-green-800 focus:outline-none focus:ring-4 focus:ring-green-300 dark:bg-green-600 dark:hover:bg-green-700 dark:focus:ring-green-800">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M16.862 4.487l1.687-1.688a1.875 1.875 0 112.652 2.652L10.582 16.07a4.5 4.5 0 01-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 011.13-1.897l8.932-8.931zm0 0L19.5 7.125"/>
                        </svg>
                        Request Signature
                    </button>
                    @endcan

                    {{-- AP: Record Bill (stays available until every item is fully billed) --}}
                    @can('create bills')
                    @if ($hasRemainingToBill)
                        <a href="{{ route('admin.bills.create', ['work_order' => $workOrder->id]) }}"
                           class="inline-flex items-center gap-1.5 rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200 dark:hover:bg-gray-700">
                            <svg class="w-4 h-4" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
                                <path stroke="currentColor" stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.5v15m7.5-7.5h-15"/>
                            </svg>
                            Record Bill
                        </a>
                    @endif
                    @endcan

                    @can('delete work orders')
                    <form method="POST" action="{{ route('pages.sales.work-orders.destroy', [$sale, $workOrder]) }}"
                          onsubmit="return confirm('Delete this work order?')">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                                class="inline-flex items-center rounded-lg border border-red-300 bg-white px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50 dark:border-red-700 dark:bg-gray-800 dark:text-red-400 dark:hover:bg-gray-700">
                            Delete
                        </button>
                    </form>
                    @endcan
                </div>
            </div>

            {{-- Flash --}}
            @if (session('success'))
                <div class="mb-4 rounded-lg border border-green-200 bg-green-50 p-4 text-sm text-green-800 dark:border-green-900 dark:bg-gray-800 dark:text-green-400">
                    {{ session('success') }}
                </div>
            @endif
            @if (session('error'))
                <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900 dark:bg-gray-800 dark:text-red-400">
                    {{ session('error') }}
                </div>
            @endif
            @if (session('warning'))
                <div class="mb-4 rounded-lg border border-yellow-300 bg-yellow-50 p-4 text-sm text-yellow-800 dark:border-yellow-700 dark:bg-yellow-900/30 dark:text-yellow-200">
                    {{ session('warning') }}
                </div>
            @endif

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-2">

                {{-- Installer Details --}}
                <div class="rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                    <div class="border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Installer</h2>
                    </div>
                    <dl class="divide-y divide-gray-100 dark:divide-gray-700">
                        <div class="grid grid-cols-3 gap-4 px-6 py-3">
                            <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Company</dt>
                            <dd class="col-span-2 text-sm text-gray-900 dark:text-white">{{ $workOrder->installer?->company_name ?? '—' }}</dd>
                        </div>
                        <div class="grid grid-cols-3 gap-4 px-6 py-3">
                            <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Contact</dt>
                            <dd class="col-span-2 text-sm text-gray-900 dark:text-white">{{ $workOrder->installer?->contact_name ?? '—' }}</dd>
                        </div>
                        <div class="grid grid-cols-3 gap-4 px-6 py-3">
                            <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Phone</dt>
                            <dd class="col-span-2 text-sm text-gray-900 dark:text-white">{{ $workOrder->installer?->phone ?? $workOrder->installer?->mobile ?? '—' }}</dd>
                        </div>
                        <div class="grid grid-cols-3 gap-4 px-6 py-3">
                            <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Email</dt>
                            <dd class="col-span-2 text-sm text-gray-900 dark:text-white">
                                @if($workOrder->installer?->email)
                                    <a href="mailto:{{ $workOrder->installer->email }}" class="text-blue-600 hover:underline dark:text-blue-400">{{ $workOrder->installer->email }}</a>
                                @else
                                    —
                                @endif
                            </dd>
                        </div>
                    </dl>
                </div>

                {{-- WO Details --}}
                <div class="rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                    <div class="border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Work Order Details</h2>
                    </div>
                    <dl class="divide-y divide-gray-100 dark:divide-gray-700">
                        <div class="grid grid-cols-3 gap-4 px-6 py-3">
                            <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">WO Number</dt>
                            <dd class="col-span-2 text-sm font-medium text-gray-900 dark:text-white">{{ $workOrder->wo_number }}</dd>
                        </div>
                        <div class="grid grid-cols-3 gap-4 px-6 py-3">
                            <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Scheduled</dt>
                            <dd class="col-span-2 text-sm text-gray-900 dark:text-white">
                                @if($workOrder->scheduled_date)
                                    {{ $workOrder->scheduled_date->format('M j, Y') }}
                                    @if($workOrder->scheduled_time)
                                        at {{ \Carbon\Carbon::createFromFormat('H:i', $workOrder->scheduled_time)->format('g:i A') }}
                                    @endif
                                    @if($workOrder->scheduled_end_date || $workOrder->scheduled_end_time)
                                        &ndash;
                                        @if($workOrder->scheduled_end_date && $workOrder->scheduled_end_date->ne($workOrder->scheduled_date))
                                            {{ $workOrder->scheduled_end_date->format('M j, Y') }}
                                        @endif
                                        @if($workOrder->scheduled_end_time)
                                            {{ \Carbon\Carbon::createFromFormat('H:i', $workOrder->scheduled_end_time)->format('g:i A') }}
                                        @endif
                                    @endif
                                @else
                                    —
                                @endif
                            </dd>
                        </div>
                        <div class="grid grid-cols-3 gap-4 px-6 py-3">
                            <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Job Address</dt>
                            <dd class="col-span-2 text-sm text-gray-900 dark:text-white">{{ $sale->job_address ?? '—' }}</dd>
                        </div>
                        <div class="grid grid-cols-3 gap-4 px-6 py-3">
                            <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Calendar</dt>
                            <dd class="col-span-2 text-sm">
                                @if($workOrder->calendar_synced)
                                    <span class="inline-flex items-center gap-1 text-green-600 dark:text-green-400">
                                        <span class="h-1.5 w-1.5 rounded-full bg-green-500 inline-block"></span>
                                        On RM – Installations
                                    </span>
                                @else
                                    <span class="text-gray-400">Not synced</span>
                                @endif
                            </dd>
                        </div>
                        <div class="grid grid-cols-3 gap-4 px-6 py-3">
                            <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">Created By</dt>
                            <dd class="col-span-2 text-sm text-gray-900 dark:text-white">{{ $workOrder->creator?->name ?? '—' }}</dd>
                        </div>
                    </dl>
                </div>
            </div>

            {{-- Labour Items grouped by Room --}}
            @php
                $itemsByRoom = $workOrder->items->groupBy(fn($item) => $item->saleItem?->sale_room_id ?? 0);
            @endphp

            <div class="mt-6 space-y-4">
                <h2 class="text-base font-semibold text-gray-900 dark:text-white">Labour Items</h2>

                @foreach ($itemsByRoom as $roomId => $roomItems)
                    @php
                        $roomName = $roomItems->first()->saleItem?->room?->room_name ?? 'Uncategorized';
                    @endphp
                    <div class="rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                        {{-- Room header --}}
                        <div class="flex items-center gap-2 border-b border-gray-200 bg-gray-50 px-5 py-3 dark:border-gray-700 dark:bg-gray-700/40">
                            <svg class="h-4 w-4 flex-shrink-0 text-blue-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 12l2-2m0 0l7-7 7 7M5 10v10a1 1 0 001 1h3m10-11l2 2m-2-2v10a1 1 0 01-1 1h-3m-6 0a1 1 0 001-1v-4a1 1 0 011-1h2a1 1 0 011 1v4a1 1 0 001 1m-6 0h6"/>
                            </svg>
                            <h3 class="text-sm font-semibold text-gray-700 dark:text-gray-200">{{ $roomName }}</h3>
                        </div>
                        {{-- Items table --}}
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-200 dark:divide-gray-700">
                                <thead class="bg-gray-50 dark:bg-gray-700/30">
                                    <tr>
                                        <th class="px-6 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">Item</th>
                                        <th class="px-6 py-2 text-right text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">Qty</th>
                                        <th class="px-6 py-2 text-right text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">Unit Cost</th>
                                        <th class="px-6 py-2 text-right text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">Total</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-200 bg-white dark:divide-gray-700 dark:bg-gray-800">
                                    @foreach ($roomItems as $item)
                                        <tr>
                                            <td class="px-6 py-4 text-sm text-gray-900 dark:text-white">
                                                {{-- Linked materials --}}
                                                @if($item->relatedMaterials->isNotEmpty())
                                                    <div class="mb-2 space-y-0.5">
                                                        @foreach($item->relatedMaterials as $mat)
                                                            @php
                                                                $si = $mat->saleItem;
                                                                $matName = $si ? implode(' — ', array_filter([$si->product_type, $si->manufacturer, $si->style, $si->color_item_number])) : 'Material';
                                                            @endphp
                                                            <div class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                                                                <svg class="h-3 w-3 flex-shrink-0 text-gray-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                                                                <span>{{ $matName }}</span>
                                                                @if($si)
                                                                    <span class="text-gray-400">— {{ number_format($si->order_qty !== null ? (float) $si->order_qty : (float) $si->quantity, 2) }} {{ $si->unit }}</span>
                                                                @endif
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                @endif
                                                <div class="font-medium">{{ $item->item_name }}</div>
                                                @if($item->unit) <div class="text-xs text-gray-400">{{ $item->unit }}</div> @endif
                                                @if($item->wo_notes)
                                                    <div class="mt-1 text-xs text-gray-500 dark:text-gray-400 whitespace-pre-line">{{ $item->wo_notes }}</div>
                                                @endif
                                            </td>
                                            <td class="px-6 py-4 text-right text-sm text-gray-700 dark:text-gray-300">{{ number_format($item->quantity, 2) }}</td>
                                            <td class="px-6 py-4 text-right text-sm text-gray-700 dark:text-gray-300">${{ number_format($item->cost_price, 2) }}</td>
                                            <td class="px-6 py-4 text-right text-sm font-medium text-gray-900 dark:text-white">${{ number_format($item->cost_total, 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                @endforeach

                {{-- Grand Total --}}
                <div class="flex justify-end rounded-lg border border-gray-200 bg-white px-6 py-3 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                    <span class="text-sm font-semibold text-gray-700 dark:text-gray-300">Grand Total:&nbsp;</span>
                    <span class="text-sm font-bold text-gray-900 dark:text-white">${{ number_format($workOrder->grand_total, 2) }}</span>
                </div>
            </div>

            {{-- Bills --}}
            @can('view bills')
            <div class="mt-6 rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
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

            {{-- Notes --}}
            @if(trim(strip_tags($workOrder->notes ?? '')))
            <div class="mt-6 rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                <div class="border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                    <h2 class="text-base font-semibold text-gray-900 dark:text-white">Notes</h2>
                </div>
                <div class="px-6 py-4 text-sm text-gray-700 dark:text-gray-300 rich-text-content">
                    {!! $workOrder->notes !!}
                </div>
            </div>
            @endif

            {{-- ── Material Staging Pick Ticket ──────────────────────────── --}}
            <div class="mt-6 rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">

                <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                    <div>
                        <h2 class="text-base font-semibold text-gray-900 dark:text-white">Materials / Pick Ticket</h2>
                        <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">Request a pick to put this job's materials on the warehouse to-do list. The warehouse picks and stages them for pickup or delivery.</p>
                    </div>
                    @if ($canRequestPick)
                        @can('edit work orders')
                        <button type="button"
                                onclick="document.getElementById('stage-modal').classList.remove('hidden')"
                                class="inline-flex items-center gap-1.5 rounded-lg bg-orange-600 px-4 py-2 text-sm font-medium text-white hover:bg-orange-700 focus:outline-none focus:ring-4 focus:ring-orange-300 dark:bg-orange-500 dark:hover:bg-orange-600">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                            </svg>
                            Request Pick
                        </button>
                        @endcan
                    @endif
                </div>

                @if ($stagingPickTicket)
                    @php
                        $pt = $stagingPickTicket;
                    @endphp

                    {{-- PT header row --}}
                    <div class="flex flex-wrap items-center justify-between gap-3 px-6 py-3 border-b border-gray-100 dark:border-gray-700 bg-gray-50 dark:bg-gray-700/30">
                        <div class="flex items-center gap-3">
                            <span class="font-semibold text-sm text-gray-900 dark:text-white">PT #{{ $stagingPickTicket->pt_number }}</span>
                            <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium text-white" style="background-color: {{ $pt->status_color }}">
                                {{ $pt->status_label }}
                            </span>
                            @if ($pt->status === 'pending')
                                <span class="text-xs text-gray-500 dark:text-gray-400">Stock in, not requested yet</span>
                            @elseif ($pt->status === 'staged' && $pt->staging_location)
                                <span class="text-xs font-medium text-orange-700 dark:text-orange-400">Staged at {{ $pt->staging_location }}</span>
                            @endif
                        </div>
                        <div class="flex items-center gap-2">
                            @if (Route::has('pages.warehouse.pick-tickets.show'))
                                <a href="{{ route('pages.warehouse.pick-tickets.show', $stagingPickTicket) }}"
                                   class="text-xs font-medium text-indigo-600 hover:text-indigo-800 dark:text-indigo-400">
                                    View full ticket →
                                </a>
                            @endif
                            @can('edit work orders')
                                @if (in_array($pt->status, ['picked', 'staged', 'partially_delivered']))
                                    <a href="{{ route('pages.warehouse.pick-tickets.show', $pt) }}"
                                       class="inline-flex items-center gap-1 rounded-lg bg-green-600 px-3 py-1.5 text-xs font-medium text-white hover:bg-green-700 focus:outline-none focus:ring-4 focus:ring-green-300">
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                        </svg>
                                        Record {{ $pt->handoff_label }}
                                    </a>
                                @endif
                                @if (in_array($pt->status, \App\Models\PickTicket::REQUEST_OPEN_STATUSES))
                                    <button type="button"
                                            onclick="document.getElementById('wo-unstage-modal').classList.remove('hidden')"
                                            class="inline-flex items-center gap-1 rounded-lg border border-red-300 px-3 py-1.5 text-xs font-medium text-red-700 hover:bg-red-50 dark:border-red-700 dark:text-red-400 dark:hover:bg-red-900/20">
                                        Cancel Request
                                    </button>
                                @endif
                            @endcan
                        </div>
                    </div>

                    {{-- Job info grid --}}
                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-0 divide-x divide-y divide-gray-100 dark:divide-gray-700 border-b border-gray-100 dark:border-gray-700">
                        <div class="px-5 py-3">
                            <p class="text-xs text-gray-400 dark:text-gray-500 uppercase tracking-wide mb-0.5">Sale #</p>
                            <p class="text-sm font-medium text-gray-900 dark:text-white">{{ $sale->sale_number }}</p>
                        </div>
                        <div class="px-5 py-3">
                            <p class="text-xs text-gray-400 dark:text-gray-500 uppercase tracking-wide mb-0.5">Job</p>
                            <p class="text-sm font-medium text-gray-900 dark:text-white truncate" title="{{ $sale->job_name ?? $sale->customer_name }}">
                                {{ $sale->job_name ?? $sale->customer_name ?? '—' }}
                            </p>
                        </div>
                        <div class="px-5 py-3">
                            <p class="text-xs text-gray-400 dark:text-gray-500 uppercase tracking-wide mb-0.5">Installer</p>
                            <p class="text-sm font-medium text-gray-900 dark:text-white">{{ $workOrder->installer?->company_name ?? '—' }}</p>
                        </div>
                        <div class="px-5 py-3">
                            <p class="text-xs text-gray-400 dark:text-gray-500 uppercase tracking-wide mb-0.5">Install date</p>
                            <p class="text-sm font-medium text-gray-900 dark:text-white">
                                @if ($workOrder->scheduled_date)
                                    {{ $workOrder->scheduled_date->format('M j, Y') }}
                                    @if ($workOrder->scheduled_time)
                                        · {{ \Carbon\Carbon::createFromFormat('H:i', $workOrder->scheduled_time)->format('g:i A') }}
                                    @endif
                                    @if($workOrder->scheduled_end_date || $workOrder->scheduled_end_time)
                                        &ndash;
                                        @if($workOrder->scheduled_end_date && $workOrder->scheduled_end_date->ne($workOrder->scheduled_date))
                                            {{ $workOrder->scheduled_end_date->format('M j, Y') }}
                                        @endif
                                        @if($workOrder->scheduled_end_time)
                                            {{ \Carbon\Carbon::createFromFormat('H:i', $workOrder->scheduled_end_time)->format('g:i A') }}
                                        @endif
                                    @endif
                                @else
                                    <span class="text-gray-400">Not scheduled</span>
                                @endif
                            </p>
                        </div>
                        <div class="px-5 py-3">
                            <p class="text-xs text-gray-400 dark:text-gray-500 uppercase tracking-wide mb-0.5">
                                {{ $stagingPickTicket->fulfillment_type === 'pickup' ? 'Pickup date' : 'Delivery date' }}
                            </p>
                            <p class="text-sm font-medium text-gray-900 dark:text-white">
                                @if ($stagingPickTicket->delivery_date)
                                    {{ \Carbon\Carbon::parse($stagingPickTicket->delivery_date)->format('M j, Y') }}
                                    @if ($stagingPickTicket->delivery_time)
                                        <span class="text-gray-500 font-normal">· {{ \Carbon\Carbon::createFromFormat('H:i', $stagingPickTicket->delivery_time)->format('g:i A') }}</span>
                                    @endif
                                @else
                                    <span class="text-gray-400">—</span>
                                @endif
                            </p>
                        </div>
                    </div>

                    {{-- Staging meta bar --}}
                    <div class="flex flex-wrap items-start gap-x-6 gap-y-1 px-6 py-2.5 bg-orange-50 dark:bg-orange-900/10 border-b border-orange-100 dark:border-orange-900/30 text-xs text-gray-600 dark:text-gray-400">
                        @if ($pt->ready_at && $pt->status !== 'pending')
                            <span>
                                <span class="font-medium text-gray-700 dark:text-gray-300">Requested by:</span>
                                {{ $pt->requestedBy?->name ?? $pt->creator?->name ?? '—' }}
                                · {{ $pt->ready_at->format('M j, Y g:i a') }}
                            </span>
                        @else
                            <span>
                                <span class="font-medium text-gray-700 dark:text-gray-300">Stock received:</span>
                                {{ $pt->created_at->format('M j, Y') }}
                            </span>
                        @endif
                        @if ($pt->picked_at)
                            <span>
                                <span class="font-medium text-gray-700 dark:text-gray-300">Picked:</span>
                                {{ $pt->pickedBy?->name ?? '—' }} · {{ $pt->picked_at->format('M j g:i a') }}
                            </span>
                        @endif
                        @if ($pt->staged_at)
                            <span>
                                <span class="font-medium text-gray-700 dark:text-gray-300">Staged:</span>
                                {{ $pt->stagedBy?->name ?? '—' }} · {{ $pt->staged_at->format('M j g:i a') }}
                            </span>
                        @endif
                        @if ($pt->fulfillment_type && $pt->status !== 'pending')
                            <span>
                                <span class="font-medium text-gray-700 dark:text-gray-300">Type:</span>
                                {{ $stagingPickTicket->fulfillment_type === 'pickup' ? 'Installer Pickup' : 'Deliver on Site' }}
                            </span>
                        @endif
                        @if ($stagingPickTicket->staging_notes)
                            <span>
                                <span class="font-medium text-gray-700 dark:text-gray-300">Notes:</span>
                                {{ $stagingPickTicket->staging_notes }}
                            </span>
                        @endif
                    </div>

                    {{-- Materials table --}}
                    @if ($stagingPickTicket->items->isNotEmpty())
                        <div class="overflow-x-auto">
                            <table class="min-w-full divide-y divide-gray-100 dark:divide-gray-700 text-sm">
                                <thead class="bg-gray-50 dark:bg-gray-700/30">
                                    <tr>
                                        <th class="px-6 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">Material</th>
                                        <th class="px-6 py-2 text-right text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">Qty</th>
                                        <th class="px-6 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">Unit</th>
                                        <th class="px-6 py-2 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">Room</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-gray-100 dark:divide-gray-700 bg-white dark:bg-gray-800">
                                    @foreach ($stagingPickTicket->items as $ptItem)
                                        <tr>
                                            <td class="px-6 py-3 font-medium text-gray-900 dark:text-white">{{ $ptItem->item_name }}</td>
                                            <td class="px-6 py-3 text-right text-gray-700 dark:text-gray-300">
                                                {{ rtrim(rtrim(number_format((float)$ptItem->quantity, 2), '0'), '.') }}
                                            </td>
                                            <td class="px-6 py-3 text-gray-500 dark:text-gray-400">{{ $ptItem->unit ?: '—' }}</td>
                                            <td class="px-6 py-3 text-gray-500 dark:text-gray-400">{{ $ptItem->saleItem?->room?->room_name ?? '—' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="px-6 py-5 text-sm text-gray-400 dark:text-gray-500 text-center">
                            No materials linked to this work order.
                        </div>
                    @endif

                @else
                    <div class="px-6 py-8 text-center text-sm text-gray-400 dark:text-gray-500">
                        No pick ticket yet.
                        @can('edit work orders')
                            Click <strong>Request Pick</strong> above to send this job's materials to the warehouse.
                        @endcan
                    </div>
                @endif

            </div>

        </div>
    </div>

    {{-- Request Pick Modal --}}
    <div id="stage-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50 p-4">
        <div class="w-full max-w-md rounded-lg bg-white shadow-xl dark:bg-gray-800">
            <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">Request Pick</h3>
                <button type="button" onclick="document.getElementById('stage-modal').classList.add('hidden')"
                        class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <form method="POST" action="{{ route('pages.sales.work-orders.stage-pick-ticket', [$sale, $workOrder]) }}"
                  x-data="{ fulfillmentType: '{{ old('fulfillment_type', 'delivery') }}' }">
                @csrf
                <div class="space-y-4 px-6 py-4">
                    <p class="text-sm text-gray-500 dark:text-gray-400">
                        The materials linked to this work order go on the warehouse to-do list as <strong>Ready to Pick</strong>, and the warehouse gets a phone alert.
                        Optionally add notes for the warehouse team.
                    </p>

                    @if ($materialWarnings->isNotEmpty())
                        <div class="rounded-md border border-yellow-300 bg-yellow-50 px-4 py-3 dark:border-yellow-700 dark:bg-yellow-900/20">
                            <div class="flex items-start gap-2">
                                <svg class="mt-0.5 h-4 w-4 flex-shrink-0 text-yellow-600 dark:text-yellow-400" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z"/>
                                </svg>
                                <div>
                                    <p class="text-xs font-semibold text-yellow-800 dark:text-yellow-300">Stock not fully allocated for {{ $materialWarnings->count() }} item(s)</p>
                                    <ul class="mt-1.5 space-y-0.5">
                                        @foreach ($materialWarnings as $w)
                                            <li class="text-xs text-yellow-700 dark:text-yellow-400">
                                                <span class="font-medium">{{ $w['name'] }}</span>
                                                — need {{ rtrim(rtrim(number_format($w['needed'], 2), '0'), '.') }} {{ $w['unit'] }},
                                                allocated {{ rtrim(rtrim(number_format($w['allocated'], 2), '0'), '.') }}
                                            </li>
                                        @endforeach
                                    </ul>
                                    <p class="mt-1.5 text-xs text-yellow-600 dark:text-yellow-500">You can still stage, but make sure these materials are physically in the warehouse.</p>
                                </div>
                            </div>
                        </div>
                    @endif

                    {{-- Fulfillment Type --}}
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Type</label>
                        <div class="flex gap-4">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="radio" name="fulfillment_type" value="delivery"
                                       x-model="fulfillmentType"
                                       class="text-orange-600 focus:ring-orange-500">
                                <span class="text-sm text-gray-700 dark:text-gray-300">Deliver on Site</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="radio" name="fulfillment_type" value="pickup"
                                       x-model="fulfillmentType"
                                       class="text-orange-600 focus:ring-orange-500">
                                <span class="text-sm text-gray-700 dark:text-gray-300">Installer Pickup</span>
                            </label>
                        </div>
                    </div>

                    {{-- Scheduled Date & Time --}}
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                <span x-text="fulfillmentType === 'pickup' ? 'Pickup Date' : 'Delivery Date'">Delivery Date</span>
                                <span class="text-gray-400 font-normal">(optional)</span>
                            </label>
                            <input type="date" name="delivery_date" value="{{ old('delivery_date') }}"
                                   class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-orange-500 focus:ring-orange-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Time <span class="text-gray-400 font-normal">(optional)</span>
                            </label>
                            <input type="time" name="delivery_time" value="{{ old('delivery_time') }}"
                                   class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-orange-500 focus:ring-orange-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Warehouse Notes <span class="text-gray-400 font-normal">(optional)</span>
                        </label>
                        <textarea name="staging_notes" rows="3"
                                  placeholder="e.g. Deliver to the loading bay. Handle with care."
                                  class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-orange-500 focus:ring-orange-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white dark:placeholder-gray-400">{{ old('staging_notes') }}</textarea>
                    </div>

                    <p x-show="fulfillmentType === 'delivery'" class="text-xs text-gray-500 dark:text-gray-400">
                        Deliveries with a date go on the warehouse calendar.
                        @if ($workOrder->scheduled_date)
                            If you leave the date blank, the install date ({{ $workOrder->scheduled_date->format('M j, Y') }}) is used.
                        @endif
                    </p>

                    {{-- SMS Customer (delivery only, when phone available) — same as staging from the sale page --}}
                    @php $customerPhone = $sale->job_mobile ?: $sale->job_phone; @endphp
                    @if ($customerPhone)
                        <div x-show="fulfillmentType === 'delivery'" x-cloak>
                            <label class="flex items-start gap-3 cursor-pointer">
                                <input type="checkbox" name="sms_customer" value="1"
                                       class="mt-0.5 rounded text-orange-600 focus:ring-orange-500">
                                <div>
                                    <span class="text-sm font-medium text-gray-700 dark:text-gray-300">Notify customer by SMS</span>
                                    <p class="mt-0.5 text-xs text-gray-400">Will send to {{ $customerPhone }}{{ $sale->job_mobile ? ' (mobile)' : '' }}.</p>
                                </div>
                            </label>
                        </div>
                    @endif

                    <div class="rounded-md bg-orange-50 px-3 py-2 text-xs text-orange-700 dark:bg-orange-900/20 dark:text-orange-300">
                        Requested by: <strong>{{ auth()->user()->name }}</strong> · {{ now()->format('M j, Y') }}
                    </div>
                </div>
                <div class="flex justify-end gap-3 border-t border-gray-200 px-6 py-4 dark:border-gray-700">
                    <button type="button"
                            onclick="document.getElementById('stage-modal').classList.add('hidden')"
                            class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200">
                        Cancel
                    </button>
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-orange-600 px-4 py-2 text-sm font-medium text-white hover:bg-orange-700">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                        </svg>
                        Send to Warehouse
                    </button>
                </div>
            </form>
        </div>
    </div>

    {{-- Cancel Request Modal (from WO page) --}}
    @if ($stagingPickTicket && in_array($stagingPickTicket->status, \App\Models\PickTicket::REQUEST_OPEN_STATUSES))
    <div id="wo-unstage-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50 p-4">
        <div class="w-full max-w-md rounded-lg bg-white shadow-xl dark:bg-gray-800">
            <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">Cancel Request</h3>
                <button type="button" onclick="document.getElementById('wo-unstage-modal').classList.add('hidden')"
                        class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <form method="POST" action="{{ route('pages.warehouse.pick-tickets.unstage', $stagingPickTicket) }}">
                @csrf
                <div class="space-y-4 px-6 py-4">
                    <p class="text-sm text-gray-600 dark:text-gray-300">
                        PT #{{ $stagingPickTicket->pt_number }} ({{ $stagingPickTicket->status_label }}) comes off the warehouse to-do list.
                        Any received stock goes back to <strong>Stock In</strong>, still reserved for this job, and can be requested again.
                        @if (in_array($stagingPickTicket->status, ['picked', 'staged']))
                            <span class="block mt-1 text-orange-700 dark:text-orange-400">It has already been {{ $stagingPickTicket->status }}, so let the warehouse know to put it back.</span>
                        @endif
                    </p>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Reason <span class="text-gray-400 font-normal">(optional)</span>
                        </label>
                        <textarea name="unstage_reason" rows="3"
                                  placeholder="e.g. Install rescheduled."
                                  class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-red-500 focus:ring-red-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white dark:placeholder-gray-400"></textarea>
                    </div>
                </div>
                <div class="flex justify-end gap-3 border-t border-gray-200 px-6 py-4 dark:border-gray-700">
                    <button type="button"
                            onclick="document.getElementById('wo-unstage-modal').classList.add('hidden')"
                            class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200">
                        Keep Request
                    </button>
                    <button type="submit"
                            class="rounded-lg bg-red-600 px-4 py-2 text-sm font-medium text-white hover:bg-red-700">
                        Cancel Request
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    {{-- Send Email Modal --}}
    <div id="send-email-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50 p-4">
        <div class="w-full max-w-lg rounded-lg bg-white shadow-xl dark:bg-gray-800">
            <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">Send Work Order to Installer</h3>
                <button type="button" onclick="document.getElementById('send-email-modal').classList.add('hidden')"
                        class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <form method="POST" action="{{ route('pages.sales.work-orders.send-email', [$sale, $workOrder]) }}">
                @csrf
                <div class="space-y-4 px-6 py-4">
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">To</label>
                        <input type="email" name="to"
                               value="{{ old('to', $workOrder->installer?->email) }}"
                               class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white"
                               required>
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
                                   class="flex-1 rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                            <button type="button"
                                    @click="if(ccInput.trim() && !ccEmails.includes(ccInput.trim())) { ccEmails.push(ccInput.trim()); ccInput = ''; }"
                                    class="px-3 py-2 text-sm font-medium text-blue-700 bg-blue-50 border border-blue-200 rounded-lg hover:bg-blue-100 dark:bg-blue-900/30 dark:text-blue-400 dark:border-blue-700">
                                Add
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Subject</label>
                        <input type="text" name="subject"
                               value="{{ old('subject', $emailSubject) }}"
                               class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white"
                               required>
                    </div>
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Message</label>
                        <textarea name="body" rows="7"
                                  class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white"
                                  required>{{ old('body', $emailBody) }}</textarea>
                    </div>
                    {{-- Read receipt --}}
                    <div class="flex items-center gap-2 py-1">
                        <input type="checkbox" name="request_read_receipt" id="rr_wo" value="1"
                               class="w-4 h-4 text-blue-600 border-gray-300 rounded focus:ring-blue-500">
                        <label for="rr_wo" class="text-sm text-gray-600 dark:text-gray-400 cursor-pointer">
                            Request read receipt
                            <span class="text-xs text-gray-400">(tracking pixel + Outlook read request)</span>
                        </label>
                    </div>

                    <p class="text-xs text-gray-500 dark:text-gray-400">A PDF copy of {{ $workOrder->wo_number }} will be attached automatically.</p>
                </div>
                <div class="flex justify-end gap-3 border-t border-gray-200 px-6 py-4 dark:border-gray-700">
                    <button type="button"
                            onclick="document.getElementById('send-email-modal').classList.add('hidden')"
                            class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200">
                        Cancel
                    </button>
                    <button type="submit"
                            class="rounded-lg bg-blue-700 px-4 py-2 text-sm font-medium text-white hover:bg-blue-800 dark:bg-blue-600 dark:hover:bg-blue-700">
                        Send Email
                    </button>
                </div>
            </form>
        </div>
    </div>

<x-modals.sent-email-modal type="work_order" :related-id="$workOrder->id" />

@can('manage signing requests')
<x-signing.request-modal
    :action="route('pages.sales.work-orders.request-signature', [$sale, $workOrder])"
    document-name="Work Authorization"
    :client-name="$sale->homeowner_name ?? $sale->customer_name"
    :client-email="$sale->job_email"
    :preview="$signatureEmailPreview" />
@endcan
</x-app-layout>
