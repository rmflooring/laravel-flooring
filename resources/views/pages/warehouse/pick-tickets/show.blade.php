{{-- resources/views/pages/warehouse/pick-tickets/show.blade.php --}}
<x-app-layout>
    <div class="py-6">
        <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 space-y-6">

            {{-- Breadcrumb --}}
            <nav class="flex items-center gap-2 text-sm text-gray-500 dark:text-gray-400">
                <a href="{{ route('pages.warehouse.pick-tickets.index') }}"
                   class="hover:text-gray-700 dark:hover:text-gray-200">Pick Tickets</a>
                <span>/</span>
                @if ($pickTicket->sale)
                    <a href="{{ route('pages.sales.status', $pickTicket->sale) }}"
                       class="hover:text-gray-700 dark:hover:text-gray-200">
                        Sale #{{ $pickTicket->sale->sale_number }}
                    </a>
                    <span>/</span>
                @endif
                <span class="font-medium text-gray-900 dark:text-white">{{ $pickTicket->pt_number }}</span>
            </nav>

            {{-- Flash --}}
            @if (session('success'))
                <div class="rounded-md bg-green-50 border border-green-200 px-4 py-3 text-sm text-green-800">
                    {{ session('success') }}
                </div>
            @endif

            <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">

                {{-- Main card --}}
                <div class="lg:col-span-2 space-y-4">

                    {{-- Header card --}}
                    <div class="rounded-lg border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
                        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                            <div class="flex items-center gap-3">
                                <span class="text-lg font-bold text-gray-900 dark:text-white">PT #{{ $pickTicket->pt_number }}</span>
                                @include('pages.warehouse.pick-tickets._status-badge', ['status' => $pickTicket->status, 'fulfillment' => $pickTicket->fulfillment_type])
                            </div>

                            {{-- Action buttons --}}
                            @php
                                $revertLabel = match($pickTicket->status) {
                                    'picked'              => 'Undo Picked',
                                    'staged'              => 'Undo Staged',
                                    'partially_delivered', 'delivered', 'returned'
                                                          => 'Undo ' . $pickTicket->handoff_label,
                                    default               => null,
                                };
                                $handoff = $pickTicket->handoff_label; // Pickup | Delivery
                            @endphp
                            <div class="flex flex-wrap gap-2">
                                <a href="{{ route('pages.warehouse.pick-tickets.pdf', $pickTicket) }}"
                                   target="_blank"
                                   class="inline-flex items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                                    Print PDF
                                </a>
                                @if (in_array($pickTicket->status, ['pending', 'ready']))
                                    <button type="button"
                                            onclick="document.getElementById('pt-edit-modal').classList.remove('hidden')"
                                            class="inline-flex items-center rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                                        <svg class="mr-1.5 h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/>
                                        </svg>
                                        Edit
                                    </button>
                                @endif

                                @if ($pickTicket->status === 'pending')
                                    {{-- Stock In: nothing for the warehouse to do until an admin requests it --}}
                                    <span class="inline-flex items-center rounded-md bg-gray-100 px-3 py-1.5 text-sm text-gray-600 dark:bg-gray-700 dark:text-gray-300">
                                        Stock in, not requested yet. Request it from the sale or work order.
                                    </span>
                                    <form method="POST" action="{{ route('pages.warehouse.pick-tickets.update-status', $pickTicket) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="action" value="cancel">
                                        <button type="submit"
                                                onclick="return confirm('Cancel this pick ticket? Its reserved stock goes back into general inventory.')"
                                                class="inline-flex items-center rounded-md border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50">
                                            Cancel
                                        </button>
                                    </form>
                                @elseif ($pickTicket->status === 'ready')
                                    <form method="POST" action="{{ route('pages.warehouse.pick-tickets.update-status', $pickTicket) }}">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="action" value="mark_picked">
                                        <button type="submit"
                                                class="inline-flex items-center rounded-md bg-purple-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-purple-700">
                                            Mark Picked
                                        </button>
                                    </form>
                                    <button type="button"
                                            onclick="document.getElementById('pt-stage-modal').classList.remove('hidden')"
                                            class="inline-flex items-center rounded-md border border-orange-400 px-3 py-1.5 text-sm font-medium text-orange-700 hover:bg-orange-50 dark:text-orange-400 dark:hover:bg-orange-900/20">
                                        Picked &amp; Staged
                                    </button>
                                @elseif ($pickTicket->status === 'picked')
                                    <button type="button"
                                            onclick="document.getElementById('pt-stage-modal').classList.remove('hidden')"
                                            class="inline-flex items-center rounded-md bg-orange-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-orange-700">
                                        Mark Staged
                                    </button>
                                    <button type="button"
                                            onclick="document.getElementById('pt-deliver-modal').classList.remove('hidden')"
                                            class="inline-flex items-center rounded-md border border-green-500 px-3 py-1.5 text-sm font-medium text-green-700 hover:bg-green-50 dark:text-green-400 dark:hover:bg-green-900/20">
                                        Record {{ $handoff }}
                                    </button>
                                @elseif ($pickTicket->status === 'staged')
                                    <button type="button"
                                            onclick="document.getElementById('pt-deliver-modal').classList.remove('hidden')"
                                            class="inline-flex items-center rounded-md bg-green-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-green-700">
                                        Record {{ $handoff }}
                                    </button>
                                @elseif (in_array($pickTicket->status, ['delivered', 'partially_delivered']))
                                    @if ($pickTicket->status === 'partially_delivered')
                                        <button type="button"
                                                onclick="document.getElementById('pt-deliver-modal').classList.remove('hidden')"
                                                class="inline-flex items-center rounded-md bg-green-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-green-700">
                                            Record {{ $handoff }}
                                        </button>
                                    @endif
                                    <a href="{{ route('pages.inventory.rfc.create', ['pt_id' => $pickTicket->id]) }}"
                                       class="inline-flex items-center rounded-md border border-amber-400 px-3 py-1.5 text-sm font-medium text-amber-700 hover:bg-amber-50 dark:border-amber-600 dark:text-amber-400 dark:hover:bg-amber-900/20">
                                        Create RFC
                                    </a>

                                    {{-- Packing Lists: one per delivery (partial or full) --}}
                                    @php
                                        $plIcon = '<svg class="mr-1.5 h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" /></svg>';
                                    @endphp
                                    @forelse($packingLists as $pl)
                                        <a href="{{ route('pages.warehouse.packing-lists.show', $pl) }}"
                                           title="{{ $pl->delivered_at ? 'Delivery of ' . $pl->delivered_at->format('M j, Y g:i A') : 'Packing list' }}"
                                           class="inline-flex items-center rounded-md border border-indigo-400 px-3 py-1.5 text-sm font-medium text-indigo-700 hover:bg-indigo-50 dark:border-indigo-600 dark:text-indigo-400 dark:hover:bg-indigo-900/20">
                                            {!! $plIcon !!}
                                            {{ $pl->pl_number }}
                                            @if($pl->delivered_at)
                                                <span class="ml-1 text-xs font-normal text-indigo-500 dark:text-indigo-300">· {{ $pl->delivered_at->format('M j') }}</span>
                                            @endif
                                        </a>
                                    @empty
                                        {{-- Delivered before packing lists were created per delivery --}}
                                        <form method="POST" action="{{ route('pages.warehouse.packing-lists.store', $pickTicket) }}">
                                            @csrf
                                            <button type="submit"
                                                    class="inline-flex items-center rounded-md border border-indigo-400 px-3 py-1.5 text-sm font-medium text-indigo-700 hover:bg-indigo-50 dark:border-indigo-600 dark:text-indigo-400 dark:hover:bg-indigo-900/20">
                                                {!! $plIcon !!}
                                                Create Packing List
                                            </button>
                                        </form>
                                    @endforelse
                                @endif

                                {{-- Admin: cancel the request (before anything has left the building) --}}
                                @if (in_array($pickTicket->status, \App\Models\PickTicket::REQUEST_OPEN_STATUSES))
                                    <button type="button"
                                            onclick="document.getElementById('pt-unstage-modal').classList.remove('hidden')"
                                            class="inline-flex items-center rounded-md border border-red-300 px-3 py-1.5 text-sm font-medium text-red-700 hover:bg-red-50 dark:border-red-700 dark:text-red-400 dark:hover:bg-red-900/20">
                                        Cancel Request
                                    </button>
                                @endif

                                {{-- Revert status --}}
                                @if ($revertLabel)
                                    <form method="POST" action="{{ route('pages.warehouse.pick-tickets.update-status', $pickTicket) }}"
                                          onsubmit="return confirm('{{ $revertLabel }}? This steps the ticket back one stage and resets that stage\'s data.')">
                                        @csrf @method('PATCH')
                                        <input type="hidden" name="action" value="revert_status">
                                        <button type="submit"
                                                class="inline-flex items-center gap-1.5 rounded-md border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-600 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-400 dark:hover:bg-gray-700">
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a8 8 0 018 8v2M3 10l6 6m-6-6l6-6"/>
                                            </svg>
                                            {{ $revertLabel }}
                                        </button>
                                    </form>
                                @endif
                            </div>
                        </div>

                        {{-- Items table --}}
                        @php
                            $hasReturns = $pickTicket->items->sum(fn($i) => (float) $i->returned_qty) > 0;
                            $itemsEditable = in_array($pickTicket->status, ['pending', 'ready']);
                        @endphp
                        <table class="min-w-full divide-y divide-gray-100 dark:divide-gray-700">
                            <thead>
                                <tr class="bg-gray-50 dark:bg-gray-700/50">
                                    <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Item</th>
                                    <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Room</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Ordered</th>
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Delivered</th>
                                    @if ($hasReturns)
                                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Returned</th>
                                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">At Site</th>
                                    @endif
                                    <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Remaining</th>
                                    @if ($itemsEditable)
                                        <th class="px-4 py-3 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Actions</th>
                                    @endif
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-gray-700">
                                @forelse ($pickTicket->items as $ptItem)
                                    @php
                                        $ordered   = (float) $ptItem->quantity;
                                        $delivered = (float) $ptItem->delivered_qty;
                                        $returned  = (float) $ptItem->returned_qty;
                                        $atSite    = max(0, $delivered - $returned);
                                        $remaining = max(0, $ordered - $atSite);
                                        $fullyDone = $remaining <= 0;
                                    @endphp
                                    <tr class="{{ $fullyDone ? 'opacity-60' : '' }}">
                                        <td class="px-6 py-3 text-sm text-gray-900 dark:text-white">
                                            {{ $ptItem->item_name }}
                                            @if ($ptItem->unit)
                                                <span class="text-gray-400 text-xs ml-1">({{ $ptItem->unit }})</span>
                                            @endif
                                            @if ($ptItem->notes)
                                                <div class="mt-1 rounded bg-amber-50 px-2 py-1 text-xs text-amber-900 whitespace-pre-line dark:bg-amber-900/30 dark:text-amber-200">
                                                    <span class="font-semibold">Note:</span> {{ $ptItem->notes }}
                                                </div>
                                            @endif
                                        </td>
                                        <td class="px-6 py-3 text-sm text-gray-500 dark:text-gray-400">
                                            {{ $ptItem->saleItem?->room?->room_name ?? '—' }}
                                        </td>
                                        <td class="px-4 py-3 text-right text-sm text-gray-700 dark:text-gray-300">
                                            @if ($itemsEditable)
                                                <form method="POST"
                                                      action="{{ route('pages.warehouse.pick-tickets.items.update', [$pickTicket, $ptItem]) }}"
                                                      class="flex items-center justify-end gap-1">
                                                    @csrf @method('PATCH')
                                                    <input type="number" name="quantity" value="{{ rtrim(rtrim(number_format($ordered, 2), '0'), '.') }}"
                                                           step="0.01" min="0.01"
                                                           class="w-20 rounded-md border border-gray-300 bg-white px-2 py-1 text-right text-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                                                    <button type="submit" title="Save quantity"
                                                            class="rounded-md border border-gray-300 p-1 text-gray-500 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-400 dark:hover:bg-gray-700">
                                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                                                        </svg>
                                                    </button>
                                                </form>
                                            @else
                                                {{ rtrim(rtrim(number_format($ordered, 2), '0'), '.') }}
                                            @endif
                                        </td>
                                        <td class="px-4 py-3 text-right text-sm font-medium {{ $delivered > 0 ? 'text-green-600 dark:text-green-400' : 'text-gray-400' }}">
                                            {{ $delivered > 0 ? rtrim(rtrim(number_format($delivered, 2), '0'), '.') : '—' }}
                                        </td>
                                        @if ($hasReturns)
                                            <td class="px-4 py-3 text-right text-sm font-medium {{ $returned > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-gray-400' }}">
                                                {{ $returned > 0 ? rtrim(rtrim(number_format($returned, 2), '0'), '.') : '—' }}
                                            </td>
                                            <td class="px-4 py-3 text-right text-sm font-medium {{ $atSite > 0 ? 'text-blue-600 dark:text-blue-400' : 'text-gray-400' }}">
                                                {{ $atSite > 0 ? rtrim(rtrim(number_format($atSite, 2), '0'), '.') : '—' }}
                                            </td>
                                        @endif
                                        <td class="px-4 py-3 text-right text-sm font-medium {{ $fullyDone ? 'text-green-600 dark:text-green-400' : 'text-orange-600 dark:text-orange-400' }}">
                                            {{ $fullyDone ? '✓' : rtrim(rtrim(number_format($remaining, 2), '0'), '.') }}
                                        </td>
                                        @if ($itemsEditable)
                                            <td class="px-4 py-3 text-right text-sm">
                                                <form method="POST"
                                                      action="{{ route('pages.warehouse.pick-tickets.items.remove', [$pickTicket, $ptItem]) }}"
                                                      onsubmit="return confirm('Remove {{ addslashes($ptItem->item_name) }} from this pick ticket?')">
                                                    @csrf @method('DELETE')
                                                    <button type="submit" title="Remove item"
                                                            class="rounded-md border border-red-300 p-1 text-red-600 hover:bg-red-50 dark:border-red-700 dark:text-red-400 dark:hover:bg-red-900/20">
                                                        <svg class="h-3.5 w-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/>
                                                        </svg>
                                                    </button>
                                                </form>
                                            </td>
                                        @endif
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="{{ $hasReturns ? ($itemsEditable ? 8 : 7) : ($itemsEditable ? 6 : 5) }}" class="px-6 py-6 text-center text-sm text-gray-400">No items.</td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>

                        @if ($pickTicket->notes)
                            <div class="border-t border-gray-100 px-6 py-3 text-sm text-gray-500 dark:border-gray-700 dark:text-gray-400">
                                <span class="font-medium">Notes:</span>
                                <div class="mt-0.5 whitespace-pre-line text-gray-700 dark:text-gray-300">{{ $pickTicket->notes }}</div>
                            </div>
                        @endif
                    </div>

                    {{-- Add Items section --}}
                    @if (in_array($pickTicket->status, ['pending', 'ready']) && $availableSaleItems->isNotEmpty())
                    <div class="rounded-lg border border-blue-200 bg-white shadow-sm dark:border-blue-800 dark:bg-gray-800" id="add-items">
                        <div class="border-b border-blue-100 px-6 py-4 dark:border-blue-900/50">
                            <h3 class="text-sm font-semibold text-gray-900 dark:text-white">Add More Items</h3>
                            <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">
                                Select additional material items from this sale to include in the pick ticket.
                            </p>
                        </div>
                        <form method="POST" action="{{ route('pages.warehouse.pick-tickets.add-items', $pickTicket) }}">
                            @csrf
                            <div class="divide-y divide-gray-100 dark:divide-gray-700">
                                @foreach ($availableSaleItems as $saleItem)
                                    @php
                                        $itemLabel = implode(' — ', array_filter([
                                            $saleItem->product_type,
                                            $saleItem->manufacturer,
                                            $saleItem->style,
                                            $saleItem->color_item_number,
                                        ])) ?: 'Material';
                                    @endphp
                                    <label class="flex items-center gap-4 px-6 py-3 cursor-pointer hover:bg-blue-50/50 dark:hover:bg-blue-900/10">
                                        <input type="checkbox"
                                               name="sale_item_ids[]"
                                               value="{{ $saleItem->id }}"
                                               class="h-4 w-4 rounded border-gray-300 text-blue-600 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700">
                                        <div class="min-w-0 flex-1">
                                            <span class="text-sm font-medium text-gray-900 dark:text-white">{{ $itemLabel }}</span>
                                            @if ($saleItem->room)
                                                <span class="ml-2 text-xs text-gray-400">{{ $saleItem->room->room_name }}</span>
                                            @endif
                                        </div>
                                        <span class="shrink-0 text-sm text-gray-500 dark:text-gray-400">
                                            {{ rtrim(rtrim(number_format((float)$saleItem->quantity, 2), '0'), '.') }}
                                            {{ $saleItem->unit }}
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                            <div class="border-t border-blue-100 px-6 py-4 dark:border-blue-900/50">
                                <label for="add-items-notes" class="block text-sm font-medium text-gray-700 dark:text-gray-300 mb-1">
                                    Notes for the warehouse <span class="font-normal text-gray-400">(optional)</span>
                                </label>
                                <textarea id="add-items-notes" name="notes" rows="2" maxlength="1000"
                                          placeholder="e.g. Not in inventory, but there's a leftover box on shelf B3"
                                          class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm text-gray-900 focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">{{ old('notes') }}</textarea>
                                <p class="mt-1 text-xs text-gray-400">Shown under the added item(s) on the pick ticket, the mobile warehouse view and the printed ticket. Removing the item removes its note.</p>
                            </div>
                            <div class="flex justify-end border-t border-blue-100 px-6 py-4 dark:border-blue-900/50">
                                <button type="submit"
                                        class="inline-flex items-center gap-1.5 rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/>
                                    </svg>
                                    Add Selected Items
                                </button>
                            </div>
                        </form>
                    </div>
                    @endif

                </div>

                {{-- Sidebar --}}
                <div class="space-y-4">

                    {{-- Links --}}
                    <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                        <h3 class="mb-3 text-sm font-semibold text-gray-700 dark:text-gray-300">Linked to</h3>
                        <dl class="space-y-2 text-sm">
                            <div class="flex justify-between">
                                <dt class="text-gray-500">Sale</dt>
                                <dd>
                                    @if ($pickTicket->sale)
                                        <a href="{{ route('pages.sales.status', $pickTicket->sale) }}"
                                           class="text-indigo-600 hover:text-indigo-800 dark:text-indigo-400">
                                            Sale #{{ $pickTicket->sale->sale_number }}
                                        </a>
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </dd>
                            </div>
                            <div class="flex justify-between">
                                <dt class="text-gray-500">Work order</dt>
                                <dd class="text-gray-700 dark:text-gray-300">
                                    @if ($pickTicket->workOrder && $pickTicket->sale)
                                        <a href="{{ route('pages.sales.work-orders.show', [$pickTicket->sale, $pickTicket->workOrder]) }}"
                                           class="text-indigo-600 hover:text-indigo-800 dark:text-indigo-400">
                                            WO #{{ $pickTicket->workOrder->wo_number }}
                                        </a>
                                    @elseif ($pickTicket->workOrder)
                                        WO #{{ $pickTicket->workOrder->wo_number }}
                                    @else
                                        <span class="text-gray-400">—</span>
                                    @endif
                                </dd>
                            </div>
                            @if ($pickTicket->workOrder?->installer)
                                <div class="flex justify-between">
                                    <dt class="text-gray-500">Installer</dt>
                                    <dd class="text-gray-700 dark:text-gray-300 text-right">
                                        {{ $pickTicket->workOrder->installer->company_name }}
                                    </dd>
                                </div>
                            @endif
                            @if ($pickTicket->workOrder?->scheduled_date)
                                <div class="flex justify-between">
                                    <dt class="text-gray-500">Install date</dt>
                                    <dd class="text-gray-700 dark:text-gray-300">
                                        {{ $pickTicket->workOrder->scheduled_date->format('M j, Y') }}
                                        @if ($pickTicket->workOrder->scheduled_time)
                                            · {{ \Carbon\Carbon::createFromFormat('H:i', $pickTicket->workOrder->scheduled_time)->format('g:i A') }}
                                        @endif
                                    </dd>
                                </div>
                            @endif
                            @if ($pickTicket->fulfillment_type)
                                <div class="flex justify-between">
                                    <dt class="text-gray-500">Fulfillment</dt>
                                    <dd class="text-gray-700 dark:text-gray-300">
                                        {{ $pickTicket->fulfillment_type_label }}
                                    </dd>
                                </div>
                            @endif
                            @if ($pickTicket->staging_location)
                                <div class="flex justify-between">
                                    <dt class="text-gray-500">Staged at</dt>
                                    <dd class="font-medium text-orange-700 dark:text-orange-400 text-right">{{ $pickTicket->staging_location }}</dd>
                                </div>
                            @endif
                            @if ($pickTicket->delivery_date)
                                <div class="flex justify-between">
                                    <dt class="text-gray-500">{{ $pickTicket->fulfillment_type === 'pickup' ? 'Pickup date' : 'Delivery date' }}</dt>
                                    <dd class="text-gray-700 dark:text-gray-300">
                                        {{ $pickTicket->delivery_date->format('M j, Y') }}
                                        @if ($pickTicket->delivery_time)
                                            · {{ \Carbon\Carbon::createFromFormat('H:i', $pickTicket->delivery_time)->format('g:i A') }}
                                        @endif
                                    </dd>
                                </div>
                            @endif
                            @if ($pickTicket->sale?->job_name)
                                <div class="flex justify-between">
                                    <dt class="text-gray-500">Job</dt>
                                    <dd class="text-gray-700 dark:text-gray-300 text-right max-w-[160px] truncate"
                                        title="{{ $pickTicket->sale->job_name }}">
                                        {{ $pickTicket->sale->job_name }}
                                    </dd>
                                </div>
                            @endif
                        </dl>
                    </div>

                    {{-- Timeline --}}
                    <div class="rounded-lg border border-gray-200 bg-white p-4 shadow-sm dark:border-gray-700 dark:bg-gray-800">
                        <h3 class="mb-3 text-sm font-semibold text-gray-700 dark:text-gray-300">Timeline</h3>
                        <ul class="space-y-2 text-sm">
                            <li class="flex justify-between gap-2">
                                <span class="text-gray-500 shrink-0">Created</span>
                                <span class="text-gray-700 dark:text-gray-300 text-right">
                                    {{ $pickTicket->created_at->format('M j, Y g:ia') }}
                                    @if ($pickTicket->creator)
                                        <span class="block text-xs text-gray-400">by {{ $pickTicket->creator->name }}</span>
                                    @endif
                                </span>
                            </li>
                            @if ($pickTicket->ready_at)
                                <li class="flex justify-between gap-2">
                                    <span class="text-gray-500 shrink-0">Requested</span>
                                    <span class="text-gray-700 dark:text-gray-300 text-right">
                                        {{ $pickTicket->ready_at->format('M j, Y g:ia') }}
                                        @if ($pickTicket->requestedBy)
                                            <span class="block text-xs text-gray-400">by {{ $pickTicket->requestedBy->name }}</span>
                                        @endif
                                    </span>
                                </li>
                            @endif
                            @if ($pickTicket->picked_at)
                                <li class="flex justify-between gap-2">
                                    <span class="text-gray-500 shrink-0">Picked</span>
                                    <span class="text-gray-700 dark:text-gray-300 text-right">
                                        {{ $pickTicket->picked_at->format('M j, Y g:ia') }}
                                        @if ($pickTicket->pickedBy)
                                            <span class="block text-xs text-gray-400">by {{ $pickTicket->pickedBy->name }}</span>
                                        @endif
                                    </span>
                                </li>
                            @endif
                            @if ($pickTicket->staged_at)
                                <li class="flex justify-between gap-2">
                                    <span class="text-gray-500 shrink-0">Staged</span>
                                    <span class="text-gray-700 dark:text-gray-300 text-right">
                                        {{ $pickTicket->staged_at->format('M j, Y g:ia') }}
                                        @if ($pickTicket->stagedBy)
                                            <span class="block text-xs text-gray-400">by {{ $pickTicket->stagedBy->name }}</span>
                                        @endif
                                        @if ($pickTicket->staging_location)
                                            <span class="block text-xs font-medium text-orange-700 dark:text-orange-400">at {{ $pickTicket->staging_location }}</span>
                                        @endif
                                    </span>
                                </li>
                            @endif
                            @if ($pickTicket->delivered_at)
                                <li class="flex justify-between gap-2">
                                    <span class="text-gray-500 shrink-0">{{ $pickTicket->fulfillment_type === 'pickup' ? 'Picked up' : 'Delivered' }}</span>
                                    <span class="text-gray-700 dark:text-gray-300 text-right">{{ $pickTicket->delivered_at->format('M j, Y g:ia') }}</span>
                                </li>
                            @endif
                            @if ($pickTicket->returned_at)
                                <li class="flex justify-between gap-2">
                                    <span class="text-gray-500 shrink-0">Returned</span>
                                    <span class="text-gray-700 dark:text-gray-300 text-right">{{ $pickTicket->returned_at->format('M j, Y g:ia') }}</span>
                                </li>
                            @endif
                            @if ($pickTicket->unstaged_at)
                                <li class="flex justify-between gap-2">
                                    <span class="text-red-500 shrink-0">Request cancelled</span>
                                    <span class="text-gray-700 dark:text-gray-300 text-right">
                                        {{ $pickTicket->unstaged_at->format('M j, Y g:ia') }}
                                        @if ($pickTicket->unstagedBy)
                                            <span class="block text-xs text-gray-400">by {{ $pickTicket->unstagedBy->name }}</span>
                                        @endif
                                    </span>
                                </li>
                            @endif
                        </ul>

                        {{-- Staging notes --}}
                        @if ($pickTicket->staging_notes)
                            <div class="mt-3 border-t border-gray-100 pt-3 dark:border-gray-700">
                                <p class="text-xs font-medium text-gray-500 dark:text-gray-400 mb-1">Notes for the warehouse</p>
                                <p class="text-xs text-gray-700 dark:text-gray-300 whitespace-pre-wrap">{{ $pickTicket->staging_notes }}</p>
                            </div>
                        @endif

                        {{-- Unstage reason --}}
                        @if ($pickTicket->unstage_reason)
                            <div class="mt-3 border-t border-red-100 pt-3 dark:border-red-900/30">
                                <p class="text-xs font-medium text-red-500 mb-1">Why the request was cancelled</p>
                                <p class="text-xs text-gray-700 dark:text-gray-300 whitespace-pre-wrap">{{ $pickTicket->unstage_reason }}</p>
                            </div>
                        @endif
                    </div>

                </div>
            </div>

        </div>
    </div>

    {{-- Record Delivery Modal --}}
    @if (in_array($pickTicket->status, ['staged', 'picked', 'partially_delivered']))
    <div id="pt-deliver-modal" class="hidden fixed inset-0 z-50 overflow-y-auto bg-black bg-opacity-50 p-4">
        <div class="flex min-h-full items-center justify-center">
        <div class="w-full max-w-4xl rounded-lg bg-white shadow-xl dark:bg-gray-800">
            <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                <div>
                    <h3 class="text-base font-semibold text-gray-900 dark:text-white">Record {{ $pickTicket->handoff_label }}</h3>
                    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">Enter the quantity {{ $pickTicket->fulfillment_type === 'pickup' ? 'picked up' : 'delivered' }} for each item. Leave at 0 for items not going out this time.</p>
                </div>
                <button type="button" onclick="document.getElementById('pt-deliver-modal').classList.add('hidden')"
                        class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <form method="POST" action="{{ route('pages.warehouse.pick-tickets.update-status', $pickTicket) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="action" value="deliver">

                {{-- Per-item qty table --}}
                <div class="overflow-x-auto border-b border-gray-100 dark:border-gray-700">
                    <table class="min-w-full divide-y divide-gray-100 dark:divide-gray-700 text-sm">
                        <thead class="bg-gray-50 dark:bg-gray-700/50">
                            <tr>
                                <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Item</th>
                                <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 w-36">Room</th>
                                <th class="px-4 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Ordered</th>
                                <th class="px-4 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Delivered</th>
                                <th class="px-4 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Remaining</th>
                                <th class="px-4 py-2.5 text-left text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 w-48">Source (stock)</th>
                                <th class="px-4 py-2.5 text-right text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400 w-32">Delivering Now</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-gray-700 bg-white dark:bg-gray-800">
                            @foreach ($pickTicket->items as $ptItem)
                                @php
                                    $ordered   = (float) $ptItem->quantity;
                                    $delivered = (float) $ptItem->delivered_qty;
                                    $remaining = max(0, $ordered - $delivered);
                                    $needsReceipt = $remaining > 0 && ! $ptItem->inventory_allocation_id;
                                    $receiptOptions = $availableReceiptsByItemId[$ptItem->id] ?? [];
                                @endphp
                                <tr class="{{ $remaining <= 0 ? 'opacity-50' : '' }}">
                                    <td class="px-4 py-2.5 text-gray-900 dark:text-white font-medium max-w-[200px]">
                                        <span class="block truncate" title="{{ $ptItem->item_name }}">{{ $ptItem->item_name }}</span>
                                        @if ($ptItem->unit)
                                            <span class="text-xs text-gray-400">{{ $ptItem->unit }}</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 text-gray-500 dark:text-gray-400 max-w-[9rem]">
                                        <span class="block truncate" title="{{ $ptItem->saleItem?->room?->room_name ?? '' }}">
                                            {{ $ptItem->saleItem?->room?->room_name ?? '—' }}
                                        </span>
                                    </td>
                                    <td class="px-4 py-2.5 text-right text-gray-700 dark:text-gray-300">
                                        {{ rtrim(rtrim(number_format($ordered, 2), '0'), '.') }}
                                    </td>
                                    <td class="px-4 py-2.5 text-right {{ $delivered > 0 ? 'text-green-600 dark:text-green-400 font-medium' : 'text-gray-400' }}">
                                        {{ $delivered > 0 ? rtrim(rtrim(number_format($delivered, 2), '0'), '.') : '—' }}
                                    </td>
                                    <td class="px-4 py-2.5 text-right {{ $remaining > 0 ? 'text-orange-600 dark:text-orange-400 font-medium' : 'text-green-600 dark:text-green-400' }}">
                                        {{ $remaining > 0 ? rtrim(rtrim(number_format($remaining, 2), '0'), '.') : '✓' }}
                                    </td>
                                    <td class="px-4 py-2.5">
                                        @if (! $needsReceipt)
                                            <span class="text-xs text-teal-600 dark:text-teal-400">
                                                {{ $ptItem->inventory_allocation_id ? 'Linked to stock ✓' : '—' }}
                                            </span>
                                        @elseif (count($receiptOptions) > 0)
                                            <select name="receipts[{{ $ptItem->id }}]" required
                                                    class="w-full rounded border border-amber-300 bg-amber-50 px-2 py-1.5 text-xs focus:border-green-500 focus:ring-green-500 dark:border-amber-700 dark:bg-amber-900/20 dark:text-white">
                                                <option value="">Select stock to deliver from…</option>
                                                @foreach ($receiptOptions as $opt)
                                                    <option value="{{ $opt['id'] }}">{{ $opt['label'] }}</option>
                                                @endforeach
                                            </select>
                                        @else
                                            <span class="text-xs text-red-600 dark:text-red-400 font-medium">No stock found to link — receive inventory first.</span>
                                        @endif
                                    </td>
                                    <td class="px-4 py-2.5 text-right">
                                        @if ($remaining > 0 && ($needsReceipt && count($receiptOptions) === 0))
                                            <span class="text-xs text-gray-400">Blocked</span>
                                            <input type="hidden" name="items[{{ $ptItem->id }}]" value="0">
                                        @elseif ($remaining > 0)
                                            <input type="number"
                                                   name="items[{{ $ptItem->id }}]"
                                                   value="{{ rtrim(rtrim(number_format($remaining, 2, '.', ''), '0'), '.') }}"
                                                   min="0"
                                                   max="{{ rtrim(rtrim(number_format($remaining, 2, '.', ''), '0'), '.') }}"
                                                   step="any"
                                                   class="w-24 rounded border border-gray-300 px-2 py-1 text-right text-sm focus:border-green-500 focus:ring-green-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                                        @else
                                            <span class="text-xs text-green-600 dark:text-green-400">Done</span>
                                            <input type="hidden" name="items[{{ $ptItem->id }}]" value="0">
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Received by + notes --}}
                <div class="space-y-3 px-6 py-4">
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Received by <span class="text-gray-400 font-normal">(optional)</span>
                            </label>
                            <input type="text" name="received_by"
                                   placeholder="Name of person at site"
                                   class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-green-500 focus:ring-green-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white dark:placeholder-gray-400">
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Delivery notes <span class="text-gray-400 font-normal">(optional)</span>
                            </label>
                            <input type="text" name="delivery_notes"
                                   placeholder="e.g. Left in garage"
                                   class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-green-500 focus:ring-green-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white dark:placeholder-gray-400">
                        </div>
                    </div>
                    <div class="rounded-md bg-green-50 px-3 py-2 text-xs text-green-700 dark:bg-green-900/20 dark:text-green-400">
                        Delivered by: <strong>{{ auth()->user()->name }}</strong> · {{ now()->format('M j, Y') }}
                    </div>
                </div>

                <div class="flex justify-end gap-3 border-t border-gray-200 px-6 py-4 dark:border-gray-700">
                    <button type="button"
                            onclick="document.getElementById('pt-deliver-modal').classList.add('hidden')"
                            class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200">
                        Cancel
                    </button>
                    <button type="submit"
                            class="inline-flex items-center gap-1.5 rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700">
                        <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>
                        </svg>
                        Confirm Delivery
                    </button>
                </div>
            </form>
        </div>
        </div>
    </div>
    @endif

    {{-- Cancel Request Modal --}}
    @if (in_array($pickTicket->status, \App\Models\PickTicket::REQUEST_OPEN_STATUSES))
    @php $hasStock = $pickTicket->items->whereNotNull('inventory_allocation_id')->isNotEmpty(); @endphp
    <div id="pt-unstage-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50 p-4">
        <div class="w-full max-w-md rounded-lg bg-white shadow-xl dark:bg-gray-800">
            <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">Cancel Request</h3>
                <button type="button" onclick="document.getElementById('pt-unstage-modal').classList.add('hidden')"
                        class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <form method="POST" action="{{ route('pages.warehouse.pick-tickets.unstage', $pickTicket) }}">
                @csrf
                <div class="space-y-4 px-6 py-4">
                    <div class="rounded-md bg-gray-50 px-3 py-2.5 text-xs text-gray-600 dark:bg-gray-700/50 dark:text-gray-400 space-y-1">
                        <div><span class="font-medium text-gray-700 dark:text-gray-300">PT #:</span> {{ $pickTicket->pt_number }} · {{ $pickTicket->status_label }}</div>
                        <div>
                            <span class="font-medium text-gray-700 dark:text-gray-300">Requested by:</span>
                            {{ $pickTicket->requestedBy?->name ?? $pickTicket->creator?->name ?? '—' }}
                            @if ($pickTicket->ready_at) · {{ $pickTicket->ready_at->format('M j, Y g:i a') }} @endif
                        </div>
                    </div>
                    <p class="text-sm text-gray-600 dark:text-gray-300">
                        @if ($hasStock)
                            The warehouse stops working on it. Received stock goes back to <strong>Stock In</strong>, still reserved for this job, and can be requested again later.
                        @else
                            The warehouse stops working on it and the ticket is cancelled.
                        @endif
                        @if (in_array($pickTicket->status, ['picked', 'staged']))
                            <span class="block mt-1 text-orange-700 dark:text-orange-400">It has already been {{ $pickTicket->status }}, so let the warehouse know to put it back.</span>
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
                            onclick="document.getElementById('pt-unstage-modal').classList.add('hidden')"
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

    {{-- Stage Modal (Mark Staged, or Picked & Staged in one go) --}}
    @if (in_array($pickTicket->status, ['ready', 'picked']))
    <div id="pt-stage-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50 p-4">
        <div class="w-full max-w-md rounded-lg bg-white shadow-xl dark:bg-gray-800">
            <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">{{ $pickTicket->status === 'ready' ? 'Picked & Staged' : 'Mark Staged' }}</h3>
                <button type="button" onclick="document.getElementById('pt-stage-modal').classList.add('hidden')"
                        class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <form method="POST" action="{{ route('pages.warehouse.pick-tickets.update-status', $pickTicket) }}">
                @csrf @method('PATCH')
                <input type="hidden" name="action" value="mark_staged">
                <div class="space-y-3 px-6 py-4">
                    <label class="block text-sm font-medium text-gray-700 dark:text-gray-300">Where is it staged? <span class="text-gray-400 font-normal">(optional)</span></label>
                    <input type="text" name="staging_location" maxlength="255" placeholder="e.g. Bay 2, by the roll-up door"
                           class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-orange-500 focus:ring-orange-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                    <p class="text-xs text-gray-500 dark:text-gray-400">Shows on the ticket so whoever hands it off knows where to find it.</p>
                </div>
                <div class="flex justify-end gap-3 border-t border-gray-200 px-6 py-4 dark:border-gray-700">
                    <button type="button" onclick="document.getElementById('pt-stage-modal').classList.add('hidden')"
                            class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200">
                        Cancel
                    </button>
                    <button type="submit" class="rounded-lg bg-orange-600 px-4 py-2 text-sm font-medium text-white hover:bg-orange-700">
                        Mark Staged
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

    {{-- Edit Pick Ticket Modal --}}
    @if (in_array($pickTicket->status, ['pending', 'ready']))
    <div id="pt-edit-modal" class="hidden fixed inset-0 z-50 flex items-center justify-center bg-black bg-opacity-50 p-4">
        <div class="w-full max-w-md rounded-lg bg-white shadow-xl dark:bg-gray-800">
            <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4 dark:border-gray-700">
                <h3 class="text-base font-semibold text-gray-900 dark:text-white">Edit Pick Ticket</h3>
                <button type="button" onclick="document.getElementById('pt-edit-modal').classList.add('hidden')"
                        class="text-gray-400 hover:text-gray-600 dark:hover:text-gray-300">
                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>
                    </svg>
                </button>
            </div>
            <form method="POST" action="{{ route('pages.warehouse.pick-tickets.update', $pickTicket) }}"
                  x-data="{ fulfillmentType: '{{ $pickTicket->fulfillment_type ?? 'delivery' }}' }">
                @csrf @method('PATCH')
                <div class="space-y-4 px-6 py-4">

                    {{-- Fulfillment Type --}}
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">Type</label>
                        <div class="flex gap-4">
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="radio" name="fulfillment_type" value="delivery"
                                       x-model="fulfillmentType"
                                       class="text-blue-600 focus:ring-blue-500">
                                <span class="text-sm text-gray-700 dark:text-gray-300">Deliver on Site</span>
                            </label>
                            <label class="flex items-center gap-2 cursor-pointer">
                                <input type="radio" name="fulfillment_type" value="pickup"
                                       x-model="fulfillmentType"
                                       class="text-blue-600 focus:ring-blue-500">
                                <span class="text-sm text-gray-700 dark:text-gray-300">Installer Pickup</span>
                            </label>
                        </div>
                    </div>

                    {{-- Date & Time --}}
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                <span x-text="fulfillmentType === 'pickup' ? 'Pickup Date' : 'Delivery Date'">Date</span>
                                <span class="text-gray-400 font-normal">(optional)</span>
                            </label>
                            <input type="date" name="delivery_date"
                                   value="{{ $pickTicket->delivery_date?->format('Y-m-d') }}"
                                   class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                        </div>
                        <div>
                            <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                                Time <span class="text-gray-400 font-normal">(optional)</span>
                            </label>
                            <input type="time" name="delivery_time"
                                   value="{{ $pickTicket->delivery_time }}"
                                   class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white">
                        </div>
                    </div>

                    {{-- Staging Notes --}}
                    <div>
                        <label class="mb-1 block text-sm font-medium text-gray-700 dark:text-gray-300">
                            Notes <span class="text-gray-400 font-normal">(optional)</span>
                        </label>
                        <textarea name="staging_notes" rows="3"
                                  placeholder="e.g. Deliver to the loading bay. Handle with care."
                                  class="block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm focus:border-blue-500 focus:ring-blue-500 dark:border-gray-600 dark:bg-gray-700 dark:text-white dark:placeholder-gray-400">{{ $pickTicket->staging_notes }}</textarea>
                    </div>

                </div>
                <div class="flex justify-end gap-3 border-t border-gray-200 px-6 py-4 dark:border-gray-700">
                    <button type="button"
                            onclick="document.getElementById('pt-edit-modal').classList.add('hidden')"
                            class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:bg-gray-800 dark:text-gray-200">
                        Cancel
                    </button>
                    <button type="submit"
                            class="rounded-lg bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">
                        Save Changes
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endif

</x-app-layout>
