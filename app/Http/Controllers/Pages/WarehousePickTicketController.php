<?php

namespace App\Http\Controllers\Pages;

use App\Http\Controllers\Controller;
use App\Models\InventoryAllocation;
use App\Models\PickTicket;
use App\Models\PickTicketItem;
use App\Models\SaleItem;
use App\Services\PickTicketService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

class WarehousePickTicketController extends Controller
{
    public function index(Request $request): View
    {
        $showDelivered = $request->boolean('show_delivered', false);

        $query = PickTicket::query()
            ->with(['sale', 'workOrder', 'items'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->status))
            // Default view is the warehouse to-do list: requested and not finished.
            // Stock In (not requested yet), delivered etc. are reachable via the filters.
            ->when(! $request->filled('status') && ! $showDelivered, fn ($q) => $q->whereIn('status', PickTicket::WAREHOUSE_STATUSES))
            ->when($request->filled('search'), function ($q) use ($request) {
                $q->where('pt_number', 'like', '%' . $request->search . '%');
            });

        $allowedSorts = ['pt_number', 'status', 'delivery_date', 'created_at'];
        $sort      = in_array($request->sort, $allowedSorts) ? $request->sort : null;
        $direction = $request->direction === 'desc' ? 'desc' : 'asc';

        if ($sort === 'delivery_date') {
            $query->orderByRaw("CASE WHEN delivery_date IS NULL THEN 1 ELSE 0 END")
                  ->orderBy('delivery_date', $direction)
                  ->orderBy('created_at');
        } elseif ($sort) {
            $query->orderBy($sort, $direction);
        } else {
            // Default: status priority, then earliest install date, then oldest created_at
            $query->orderByRaw("
                CASE status
                    WHEN 'ready'               THEN 0
                    WHEN 'picked'              THEN 1
                    WHEN 'staged'              THEN 2
                    WHEN 'partially_delivered' THEN 3
                    WHEN 'pending'             THEN 4
                    WHEN 'delivered'           THEN 5
                    WHEN 'returned'            THEN 6
                    WHEN 'cancelled'           THEN 7
                    ELSE 8
                END
            ")->orderByRaw("CASE WHEN delivery_date IS NULL THEN 1 ELSE 0 END")
              ->orderBy('delivery_date')
              ->orderBy('created_at');
        }

        $pickTickets = $query->paginate(30)->withQueryString();

        $statuses = PickTicket::STATUS_LABELS;

        return view('pages.warehouse.pick-tickets.index', compact('pickTickets', 'statuses', 'showDelivered'));
    }

    public function show(PickTicket $pickTicket, \App\Services\InventoryService $inventory): View
    {
        $pickTicket->load(['sale', 'workOrder.installer', 'items.saleItem.room', 'creator', 'updater', 'unstagedBy']);

        // One packing list per delivery (older tickets may have a single one covering everything)
        $packingLists = \App\Models\PackingList::where('pick_ticket_id', $pickTicket->id)
            ->withCount('items')
            ->orderBy('id')
            ->get();

        // Items from the sale that can still be added to this PT
        $availableSaleItems = collect();
        if (in_array($pickTicket->status, ['pending', 'ready']) && $pickTicket->sale_id) {
            $existingSaleItemIds = $pickTicket->items->pluck('sale_item_id')->filter()->toArray();
            $availableSaleItems = SaleItem::whereHas('room', fn ($q) => $q->where('sale_id', $pickTicket->sale_id))
                ->where('item_type', 'material')
                ->when(!empty($existingSaleItemIds), fn ($q) => $q->whereNotIn('id', $existingSaleItemIds))
                ->with('room')
                ->orderBy('id')
                ->get();
        }

        // For items not yet linked to inventory, find receipts they could be delivered
        // from — required at delivery time now (see PickTicketService::deliver()).
        //
        // Two ways a receipt can match this item, and both are checked — matching
        // only by product_style_id (as this used to) misses receipts that came from
        // a PO item which was never tagged with a catalog style (e.g. the material
        // was ordered by typing a description rather than picking it from the
        // dropdown, same free-text gap seen elsewhere in this app). Found live
        // 2026-10-07, PT 106-78 item "Aqua Expert Reducer — AE1201 - Monet": PO 70-78
        // was received (receipt #143, qty 1), but with product_style_id null and
        // only linked via purchase_order_item_id — so this page said "No stock
        // found to link" for material that had, in fact, already been received.
        $availableReceiptsByItemId = [];
        foreach ($pickTicket->items as $item) {
            if ($item->inventory_allocation_id || ! $item->saleItem) {
                continue;
            }

            $styleId   = $inventory->resolveStyleId($item->saleItem);
            $poItemIds = \App\Models\PurchaseOrderItem::where('sale_item_id', $item->sale_item_id)->pluck('id');

            if (! $styleId && $poItemIds->isEmpty()) {
                continue;
            }

            $availableReceiptsByItemId[$item->id] = \App\Models\InventoryReceipt::with('allocations')
                ->where(function ($q) use ($styleId, $poItemIds) {
                    if ($styleId) {
                        $q->orWhere('product_style_id', $styleId);
                    }
                    if ($poItemIds->isNotEmpty()) {
                        $q->orWhereIn('purchase_order_item_id', $poItemIds);
                    }
                })
                ->orderBy('received_date')
                ->get()
                ->map(fn ($receipt) => [
                    'id'        => $receipt->id,
                    'label'     => $receipt->item_name . ' — ' . rtrim(rtrim(number_format($receipt->available_qty, 2), '0'), '.') . ' ' . $receipt->unit . ' available (received ' . $receipt->received_date?->format('M j, Y') . ')',
                    'available' => $receipt->available_qty,
                ])
                ->filter(fn ($r) => $r['available'] > 0)
                ->values();
        }

        return view('pages.warehouse.pick-tickets.show', compact('pickTicket', 'packingLists', 'availableSaleItems', 'availableReceiptsByItemId'));
    }

    public function pdf(PickTicket $pickTicket): Response
    {
        $pickTicket->load(['sale', 'workOrder.installer', 'items.saleItem.room', 'creator']);

        $pdf = Pdf::loadView('pdf.pick-ticket', compact('pickTicket'));

        return $pdf->stream('pick-ticket-' . $pickTicket->pt_number . '.pdf');
    }

    /** Cancel a pick request (route name kept from when this was "Unstage"). */
    public function unstage(Request $request, PickTicket $pickTicket, PickTicketService $service): RedirectResponse
    {
        $request->validate([
            'unstage_reason' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $service->cancelRequest($pickTicket, $request->input('unstage_reason'));
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $pickTicket->fresh()->status === 'pending'
            ? 'Request cancelled. The received stock is back to Stock In, still reserved for this job.'
            : 'Request cancelled.');
    }

    public function update(Request $request, PickTicket $pickTicket, PickTicketService $pickTickets): RedirectResponse
    {
        abort_unless(in_array($pickTicket->status, ['pending', 'ready']), 422);

        $data = $request->validate([
            'fulfillment_type' => ['nullable', 'in:pickup,delivery'],
            'delivery_date'    => ['nullable', 'date'],
            'delivery_time'    => ['nullable', 'date_format:H:i'],
            'staging_notes'    => ['nullable', 'string', 'max:2000'],
        ]);

        $pickTicket->update([
            'fulfillment_type' => $data['fulfillment_type'] ?: null,
            'delivery_date'    => $data['delivery_date'] ?: null,
            'delivery_time'    => $data['delivery_time'] ?: null,
            'staging_notes'    => $data['staging_notes'] ?: null,
        ]);

        // Keep the warehouse delivery calendar in sync — a ticket created another
        // way (e.g. "Assign from stock") never gets a fulfillment type until it's
        // edited here, so this is the only place that sync would otherwise happen.
        $pickTickets->syncDeliveryCalendarEvent($pickTicket);

        return back()->with('success', 'Pick ticket updated.');
    }

    public function addItems(Request $request, PickTicket $pickTicket): RedirectResponse
    {
        abort_unless(in_array($pickTicket->status, ['pending', 'ready']), 422, 'Items can only be changed before the warehouse starts picking.');

        $request->validate([
            'sale_item_ids'   => ['required', 'array', 'min:1'],
            'sale_item_ids.*' => ['required', 'integer'],
            'notes'           => ['nullable', 'string', 'max:1000'],
        ]);

        $existingSaleItemIds = $pickTicket->items()->pluck('sale_item_id')->filter()->toArray();

        // Validate each requested sale item belongs to the PT's sale, is material, and isn't already on the PT
        $saleItems = SaleItem::whereIn('id', $request->sale_item_ids)
            ->whereHas('room', fn ($q) => $q->where('sale_id', $pickTicket->sale_id))
            ->where('item_type', 'material')
            ->whereNotIn('id', $existingSaleItemIds)
            ->with('room')
            ->get();

        if ($saleItems->isEmpty()) {
            return back()->withErrors(['sale_item_ids' => 'No valid items selected.']);
        }

        $nextSortOrder = $pickTicket->items()->max('sort_order') + 1;

        // Optional note for the warehouse (e.g. "not in inventory — leftover jug
        // labelled BINTING"). Saved on the added line(s) themselves, not the ticket,
        // so removing an item also removes its note. Stamped with who and when.
        $note     = trim((string) $request->input('notes'));
        $lineNote = $note !== ''
            ? $note . ' — ' . (auth()->user()?->name ?? 'Staff') . ', ' . now()->timezone('America/Vancouver')->format('M j')
            : null;

        foreach ($saleItems as $index => $saleItem) {
            $itemName = implode(' — ', array_filter([
                $saleItem->product_type,
                $saleItem->manufacturer,
                $saleItem->style,
                $saleItem->color_item_number,
            ])) ?: 'Material';

            PickTicketItem::create([
                'pick_ticket_id'          => $pickTicket->id,
                'inventory_allocation_id' => null,
                'sale_item_id'            => $saleItem->id,
                'item_name'               => $itemName,
                'unit'                    => $saleItem->unit ?? '',
                'quantity'                => \App\Services\PickTicketService::effectiveQty($saleItem),
                'notes'                   => $lineNote,
                'sort_order'              => $nextSortOrder + $index,
            ]);
        }

        return back()->with('success', $saleItems->count() . ' ' . \Str::plural('item', $saleItems->count()) . ' added to pick ticket.' . ($note !== '' ? ' Note saved.' : ''));
    }

    public function updateItem(Request $request, PickTicket $pickTicket, PickTicketItem $item): RedirectResponse
    {
        abort_unless(in_array($pickTicket->status, ['pending', 'ready']), 422);
        abort_unless($item->pick_ticket_id === $pickTicket->id, 404);

        $data = $request->validate([
            'quantity' => ['required', 'numeric', 'min:0.01'],
        ]);

        $item->update(['quantity' => $data['quantity']]);

        return back()->with('success', 'Item quantity updated.');
    }

    public function removeItem(PickTicket $pickTicket, PickTicketItem $item): RedirectResponse
    {
        abort_unless(in_array($pickTicket->status, ['pending', 'ready']), 422);
        abort_unless($item->pick_ticket_id === $pickTicket->id, 404);

        // Delete the allocation outright rather than stamping released_at — that flag
        // means "physically shipped out" (see PickTicketService::deliver()) and
        // InventoryReceipt::available_qty counts it against the receipt forever
        // regardless of released_at, so stamping it here never actually freed the
        // reserved quantity for anyone else to use. Deleting the row is what makes it
        // available again. Mirrors InventoryAllocationController::destroy() and
        // PickTicketService::cancel(), which already do this correctly.
        if ($item->inventory_allocation_id) {
            InventoryAllocation::where('id', $item->inventory_allocation_id)->delete();
        }

        $item->delete();

        return back()->with('success', 'Item removed from pick ticket.');
    }

    public function updateStatus(Request $request, PickTicket $pickTicket, PickTicketService $service): RedirectResponse
    {
        $request->validate([
            'action'         => ['required', 'string', 'in:mark_picked,mark_staged,deliver,cancel,revert_status'],
            'staging_location' => ['nullable', 'string', 'max:255'],
            'received_by'    => ['nullable', 'string', 'max:255'],
            'delivery_notes' => ['nullable', 'string', 'max:2000'],
            'items'          => ['nullable', 'array'],
            'items.*'        => ['nullable', 'numeric', 'min:0'],
            'receipts'       => ['nullable', 'array'],
            'receipts.*'     => ['nullable', 'integer', 'exists:inventory_receipts,id'],
        ]);

        try {
            $result = match ($request->action) {
                'mark_picked'    => $service->markPicked($pickTicket),
                'mark_staged'    => $service->markStaged($pickTicket, $request->input('staging_location')),
                'deliver'        => $service->deliver(
                                        $pickTicket,
                                        $request->input('items', []),
                                        $request->input('received_by'),
                                        $request->input('delivery_notes'),
                                        $request->input('receipts', []),
                                    ),
                'cancel'         => $service->cancel($pickTicket),
                'revert_status'  => $service->revertStatus($pickTicket),
            };
        } catch (\InvalidArgumentException $e) {
            return back()->with('error', $e->getMessage());
        }

        // A recorded delivery creates its own packing list — open it, ready to print and sign
        if ($result instanceof \App\Models\PackingList) {
            return redirect()->route('pages.warehouse.packing-lists.show', $result)
                ->with('success', 'Delivery recorded. Packing list ' . $result->pl_number . ' is ready to print and sign.');
        }

        return back()->with('success', 'Pick ticket updated.');
    }
}
