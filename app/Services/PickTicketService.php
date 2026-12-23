<?php

namespace App\Services;

use App\Models\InventoryAllocation;
use App\Models\InventoryReceipt;
use App\Models\MicrosoftAccount;
use App\Models\MicrosoftCalendar;
use App\Models\PackingList;
use App\Models\PickTicket;
use App\Models\PickTicketItem;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\WorkOrder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PickTicketService
{
    // Microsoft 365 group calendar used for warehouse delivery scheduling.
    private const WAREHOUSE_CALENDAR_GROUP_ID = '4bfd495c-4df2-4eaa-9d8c-987c4ef23b02';

    public function __construct(private InventoryService $inventory) {}

    /**
     * Text the homeowner that their materials are being prepared for delivery.
     * Shared by staging from the sale page and from the work order page.
     * Returns false when the sale has no job phone or the send fails.
     */
    public function textCustomerAboutDelivery(PickTicket $pt, Sale $sale, SmsService $sms): bool
    {
        $phone = $sale->job_mobile ?: $sale->job_phone;
        if (! $phone) {
            return false;
        }

        $deliveryLine = $pt->delivery_date
            ? ' Your delivery is scheduled for ' . $pt->delivery_date->format('l, F j') . ($pt->delivery_time ? ' at ' . \Carbon\Carbon::createFromFormat('H:i', $pt->delivery_time)->format('g:i A') : '') . '.'
            : '';

        $body = 'Hi' . ($sale->homeowner_name ? ' ' . explode(' ', trim($sale->homeowner_name))[0] : '') . ','
            . $deliveryLine
            . ' Your flooring materials are being prepared for delivery'
            . ($sale->job_name ? ' for ' . $sale->job_name : '') . '.'
            . ' Please contact us if you have any questions.';

        return $sms->send($phone, $body, 'pt_delivery', $pt);
    }

    /**
     * Create, update, or remove a pick ticket's warehouse delivery calendar event
     * to match its current fulfillment_type/delivery_date/delivery_time/staging_notes.
     *
     * Previously this only ever ran once, inline in SaleController::stagePickTicket(),
     * at the moment a brand-new ticket was first staged for delivery — so a ticket
     * created another way (e.g. via "Assign from stock", which never asks for a
     * fulfillment type) and later switched to delivery through the pick ticket's own
     * Edit modal never got a calendar event at all. Pulled out here so both paths
     * (initial staging and later edits) go through the same logic, and made
     * idempotent: calling it again on a ticket that already has an event updates
     * that event in place instead of creating a duplicate, and calling it after the
     * ticket no longer qualifies (switched back to pickup, or date cleared) removes
     * the now-stale event instead of leaving it sitting on the calendar.
     *
     * @return bool false only when an attempted create/update/delete actually
     *     failed (e.g. an expired Microsoft 365 connection) — callers can use
     *     this to warn the user. True covers both success and "nothing to do"
     *     (no connected account, no warehouse calendar configured, etc.).
     */
    public function syncDeliveryCalendarEvent(PickTicket $pickTicket): bool
    {
        $pickTicket->loadMissing(['sale', 'calendarEvent.externalLink']);
        $sale = $pickTicket->sale;
        if (! $sale) {
            return true;
        }

        $qualifies = $pickTicket->fulfillment_type === 'delivery' && $pickTicket->delivery_date;

        if (! $qualifies) {
            return $this->removeDeliveryCalendarEvent($pickTicket);
        }

        try {
            $account = MicrosoftAccount::where('user_id', auth()->id())
                ->where('is_connected', true)
                ->first();
            if (! $account) {
                return true;
            }

            $calendar = MicrosoftCalendar::where('microsoft_account_id', $account->id)
                ->where('group_id', self::WAREHOUSE_CALENDAR_GROUP_ID)
                ->first();
            if (! $calendar) {
                return true;
            }

            $start = \Carbon\Carbon::parse(
                $pickTicket->delivery_date->format('Y-m-d') . ' ' . ($pickTicket->delivery_time ?? '09:00')
            );
            $end = $start->copy()->addHour();

            $pmName = $sale->pm_name ?? '';

            $eventData = [
                'title' => 'Delivery – ' . ($sale->customer_name ?? $sale->homeowner_name ?? 'Customer') . ' – Sale #' . $sale->sale_number,
                'notes' => implode("\n", array_filter([
                    'PT: ' . $pickTicket->pt_number,
                    $sale->job_name ? 'Job: ' . $sale->job_name : null,
                    $sale->homeowner_name ? 'Site contact: ' . $sale->homeowner_name : null,
                    $sale->job_address ? 'Address: ' . str_replace("\n", ', ', $sale->job_address) : null,
                    $pmName ? 'PM: ' . $pmName : null,
                    $pickTicket->staging_notes ? 'Notes: ' . $pickTicket->staging_notes : null,
                ])),
                'start' => $start,
                'end'   => $end,
            ];

            $calService = new GraphCalendarService();
            $link       = $pickTicket->calendarEvent?->externalLink;

            if ($link) {
                $calService->updateEvent($account, $link, $eventData);
                $pickTicket->calendarEvent?->update([
                    'title'       => $eventData['title'],
                    'starts_at'   => $eventData['start'],
                    'ends_at'     => $eventData['end'],
                    'description' => $eventData['notes'],
                ]);
            } else {
                $externalId = $calService->createEvent($account, $calendar, $eventData);
                $localEvent = $calService->persistLocalEvent(
                    $account, $calendar, $externalId, $eventData, PickTicket::class, $pickTicket->id
                );
                $pickTicket->update(['calendar_event_id' => $localEvent->id]);
            }
            return true;
        } catch (\Throwable $e) {
            Log::error('[PickTicket] Calendar sync failed', [
                'pt_id' => $pickTicket->id,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    private function removeDeliveryCalendarEvent(PickTicket $pickTicket): bool
    {
        if (! $pickTicket->calendar_event_id) {
            return true;
        }

        try {
            $link = $pickTicket->calendarEvent?->externalLink;
            if ($link) {
                $account = MicrosoftAccount::find($link->microsoft_account_id);
                if ($account) {
                    (new GraphCalendarService())->deleteEvent($account, $link);
                }
            }
            $pickTicket->calendarEvent?->delete();
            $pickTicket->update(['calendar_event_id' => null]);
            return true;
        } catch (\Throwable $e) {
            Log::error('[PickTicket] Calendar event removal failed', [
                'pt_id' => $pickTicket->id,
                'error' => $e->getMessage(),
            ]);
            return false;
        }
    }

    /**
     * Create a pick ticket from a single inventory allocation.
     * Optionally associates it with a work order.
     */
    public function createFromAllocation(
        InventoryAllocation $allocation,
        ?WorkOrder $workOrder = null
    ): PickTicket {
        $allocation->loadMissing('inventoryReceipt');

        return DB::transaction(function () use ($allocation, $workOrder) {
            // Consolidate into an existing open PT for the same sale + WO rather than
            // creating a new ticket for every allocation (which causes duplicate PTs per
            // job). Matches PickTicket::ACTIVE_STATUSES — the same definition of "still
            // open" used everywhere else in this app (e.g. blocking duplicate staging) —
            // rather than a hand-picked subset. A previous version of this fix excluded
            // 'partially_delivered', reasoning that once anything on a ticket has shipped
            // it shouldn't take new unrelated items. That was wrong per how this app
            // actually treats tickets: 'partially_delivered' already means "some items/qty
            // out, not all" and is itself counted as active everywhere else, so a ticket
            // in that state is exactly where a newly-allocated item on the same sale
            // belongs — it isn't a frozen, past-tense record just because something else
            // on it already went out. Confirmed live 2026-10-19, Sale #81 (id 84): PT
            // 109-81 had reached 'partially_delivered' (other items already delivered)
            // when the cork underlayment was allocated next; excluding that status meant
            // this lookup missed it and spawned PT 113-81 instead, which read as an
            // unexplained duplicate.
            $pt = PickTicket::where('sale_id', $allocation->sale_id)
                ->whereIn('status', PickTicket::ACTIVE_STATUSES)
                ->where('work_order_id', $workOrder?->id)
                ->first();

            if (! $pt) {
                $pt = PickTicket::create([
                    'sale_id'       => $allocation->sale_id,
                    'work_order_id' => $workOrder?->id,
                    'status'        => 'pending',
                ]);
            }

            // If this sale item is already on the ticket as an unallocated placeholder
            // (added when staged, before any stock was allocated), claim that line
            // instead of adding a duplicate row for the same material. A line that
            // already has its own allocation is left alone — that's a genuine second
            // batch (e.g. stock pulled from two different receipts).
            $existingItem = $pt->items()
                ->where('sale_item_id', $allocation->sale_item_id)
                ->whereNull('inventory_allocation_id')
                ->first();

            if ($existingItem) {
                $existingItem->update([
                    'inventory_allocation_id' => $allocation->id,
                    'quantity'                => $allocation->quantity,
                ]);

                return $pt;
            }

            $nextSort = (int) $pt->items()->max('sort_order') + 1;

            PickTicketItem::create([
                'pick_ticket_id'          => $pt->id,
                'inventory_allocation_id' => $allocation->id,
                'sale_item_id'            => $allocation->sale_item_id,
                'item_name'               => $allocation->inventoryReceipt->item_name,
                'unit'                    => $allocation->inventoryReceipt->unit,
                'quantity'                => $allocation->quantity,
                'sort_order'              => $nextSort,
            ]);

            return $pt;
        });
    }

    /**
     * An admin requests material for pickup or delivery ("Request Pick").
     *
     * Makes one "Ready to Pick" ticket for the chosen material sale items — that is what
     * puts it on the warehouse's to-do list. Any lines for those items already sitting on
     * a "Stock In" ticket (stock received, not requested yet) are moved onto it, keeping
     * their inventory allocations; a Stock In ticket left with no lines is removed. Items
     * with no Stock In line get a placeholder line for the full quantity, which a later
     * stock receipt claims (see createFromAllocation()).
     *
     * @param  int[]  $saleItemIds
     * @throws \InvalidArgumentException when an item is already on an open request
     */
    public function requestPick(
        Sale $sale,
        ?WorkOrder $workOrder,
        array $saleItemIds,
        string $fulfillmentType,
        ?string $notes = null,
        ?string $date = null,
        ?string $time = null,
    ): PickTicket {
        $saleItems = SaleItem::whereIn('id', $saleItemIds)
            ->whereHas('room', fn ($q) => $q->where('sale_id', $sale->id))
            ->where('item_type', 'material')
            ->orderBy('id')
            ->get();

        if ($saleItems->isEmpty()) {
            throw new \InvalidArgumentException('Choose at least one material to request.');
        }

        $alreadyRequested = PickTicketItem::whereIn('sale_item_id', $saleItems->pluck('id'))
            ->whereHas('pickTicket', fn ($q) => $q->where('sale_id', $sale->id)->whereIn('status', PickTicket::WAREHOUSE_STATUSES))
            ->with('pickTicket:id,pt_number')
            ->get();

        if ($alreadyRequested->isNotEmpty()) {
            throw new \InvalidArgumentException(
                'Already requested on pick ticket ' . $alreadyRequested->pluck('pickTicket.pt_number')->unique()->implode(', ')
                . '. Change or cancel that request instead.'
            );
        }

        $pt = DB::transaction(function () use ($sale, $workOrder, $saleItems, $fulfillmentType, $notes, $date, $time) {
            $pt = PickTicket::create([
                'sale_id'          => $sale->id,
                'work_order_id'    => $workOrder?->id,
                'status'           => 'ready',
                'requested_by'     => auth()->id(),
                'ready_at'         => now(),
                'fulfillment_type' => $fulfillmentType,
                'staging_notes'    => $notes ?: null,
                'delivery_date'    => $date ?: null,
                'delivery_time'    => $time ?: null,
            ]);

            $stockInLines = PickTicketItem::whereIn('sale_item_id', $saleItems->pluck('id'))
                ->whereHas('pickTicket', fn ($q) => $q->where('sale_id', $sale->id)->where('status', 'pending'))
                ->get()
                ->groupBy('sale_item_id');

            $sort = 0;
            foreach ($saleItems as $saleItem) {
                $lines = $stockInLines->get($saleItem->id);

                if ($lines && $lines->isNotEmpty()) {
                    foreach ($lines as $line) {
                        $line->update(['pick_ticket_id' => $pt->id, 'sort_order' => $sort++]);
                    }
                    continue;
                }

                PickTicketItem::create([
                    'pick_ticket_id'          => $pt->id,
                    'inventory_allocation_id' => null,
                    'sale_item_id'            => $saleItem->id,
                    'item_name'               => implode(' — ', array_filter([
                        $saleItem->product_type,
                        $saleItem->manufacturer,
                        $saleItem->style,
                        $saleItem->color_item_number,
                    ])) ?: 'Material',
                    'unit'                    => $saleItem->unit ?? '',
                    'quantity'                => self::effectiveQty($saleItem),
                    'sort_order'              => $sort++,
                ]);
            }

            // Stock In tickets whose lines all moved onto the request are now empty.
            PickTicket::where('sale_id', $sale->id)
                ->where('status', 'pending')
                ->whereDoesntHave('items')
                ->delete();

            return $pt;
        });

        $this->notifyWarehouseOfRequest($pt->fresh(['sale', 'items']));

        return $pt;
    }

    /** Phone alert to warehouse staff: something new is on their to-do list. */
    private function notifyWarehouseOfRequest(PickTicket $pt): void
    {
        try {
            $when = $pt->delivery_date
                ? $pt->delivery_date->format('D M j') . ($pt->delivery_time ? ' ' . \Carbon\Carbon::createFromFormat('H:i', $pt->delivery_time)->format('g:i A') : '')
                : 'No date set';

            app(PushNotificationService::class)->notifyEveryone(
                'pick_requested',
                'Pick ticket ' . $pt->pt_number . ' — ' . ($pt->fulfillment_type === 'pickup' ? 'installer pickup' : 'delivery'),
                trim(($pt->sale?->job_name ?: $pt->sale?->customer_name ?: 'Job') . ' · ' . $when . ' · ' . $pt->items->count() . ' item(s)'),
                route('mobile.warehouse.pick-tickets.show', $pt),
                'pt-' . $pt->id,
            );
        } catch (\Throwable $e) {
            Log::warning('[PickTicket] Warehouse push failed', ['pt_id' => $pt->id, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Admin cancels a request that hasn't left the building yet. Lines holding received
     * stock go back to "Stock In" (the stock stays reserved for the job); placeholder
     * lines are dropped. A request with no received stock at all is cancelled outright.
     */
    public function cancelRequest(PickTicket $pickTicket, ?string $reason = null): void
    {
        if (! in_array($pickTicket->status, PickTicket::REQUEST_OPEN_STATUSES, true)) {
            throw new \InvalidArgumentException('Only a request that has not been picked up or delivered can be cancelled.');
        }

        $this->removeDeliveryCalendarEvent($pickTicket);

        DB::transaction(function () use ($pickTicket, $reason) {
            $hasStock = $pickTicket->items()->whereNotNull('inventory_allocation_id')->exists();

            $audit = [
                'unstaged_by'    => auth()->id(),
                'unstaged_at'    => now(),
                'unstage_reason' => $reason ?: null,
            ];

            if (! $hasStock) {
                $pickTicket->update(['status' => 'cancelled'] + $audit);

                return;
            }

            $pickTicket->items()->whereNull('inventory_allocation_id')->delete();

            $pickTicket->update([
                'status'           => 'pending',
                'requested_by'     => null,
                'ready_at'         => null,
                'picked_at'        => null,
                'picked_by'        => null,
                'staged_at'        => null,
                'staged_by'        => null,
                'staging_location' => null,
                'fulfillment_type' => null,
                'delivery_date'    => null,
                'delivery_time'    => null,
            ] + $audit);
        });
    }

    /**
     * Mark the pick ticket as delivered.
     * Stamps delivered_at on the ticket and released_at on every linked allocation —
     * signifying the inventory has physically left the warehouse.
     */
    /**
     * Record a delivery (full or partial) against the pick ticket.
     *
     * $itemQtys is a map of [pick_ticket_item_id => qty_delivered_this_time].
     * Items omitted from the map (or with qty 0) are untouched.
     *
     * $receiptSelections is a map of [pick_ticket_item_id => inventory_receipt_id],
     * required for any item being delivered that has no inventory_allocation_id yet
     * (see the "must link a receipt to deliver" guardrail below).
     *
     * If every item reaches its full quantity the ticket moves to `delivered`
     * and inventory allocations are released. Otherwise it becomes
     * `partially_delivered` and can be delivered again later.
     *
     * @throws \InvalidArgumentException if a sale item has already been fully
     *     delivered on a different (non-cancelled) pick ticket — added
     *     2026-09-17 after a real incident where the same 555 SF underlayment
     *     line got "delivered" twice across two separate pick tickets, since
     *     nothing previously checked across tickets for the same sale item.
     * @throws \InvalidArgumentException if an item has no inventory_allocation_id
     *     and no matching entry in $receiptSelections — added the same day,
     *     closing the gap where createFromSale()/createFromWorkOrder() stage
     *     items with no inventory link at all (deliberately, for warehouse
     *     staging flexibility), which meant "delivered" material could sit
     *     with zero effect on stock and be invisible to Sale Status coverage.
     */
    public function deliver(
        PickTicket $pickTicket,
        array $itemQtys,
        ?string $receivedBy = null,
        ?string $deliveryNotes = null,
        array $receiptSelections = [],
    ): ?PackingList {
        if (! in_array($pickTicket->status, ['picked', 'staged', 'partially_delivered'], true)) {
            throw new \InvalidArgumentException('The warehouse has to pick this ticket before its ' . strtolower($pickTicket->handoff_label) . ' can be recorded.');
        }

        $pickTicket->loadMissing('items.saleItem');

        return DB::transaction(function () use ($pickTicket, $itemQtys, $receivedBy, $deliveryNotes, $receiptSelections) {
            $now              = now();
            $allFullyDelivered = true;
            $deliveredLines    = []; // what went out on this trip, for its packing list

            foreach ($pickTicket->items as $item) {
                $thisDelivery    = max(0, (float) ($itemQtys[$item->id] ?? 0));
                $alreadyDelivered = (float) $item->delivered_qty;
                $ordered          = (float) $item->quantity;

                if ($thisDelivery > 0 && $item->sale_item_id) {
                    $saleItem = $item->saleItem;
                    $needed   = $saleItem && $saleItem->order_qty !== null
                        ? (float) $saleItem->order_qty
                        : (float) ($saleItem->quantity ?? $ordered);

                    // Guardrail 1: block delivering more than this sale item actually
                    // needs once every non-cancelled pick ticket is accounted for —
                    // catches a duplicate/second pick ticket for material already
                    // fully delivered elsewhere.
                    $deliveredElsewhere = PickTicketItem::where('sale_item_id', $item->sale_item_id)
                        ->where('id', '<>', $item->id)
                        ->whereHas('pickTicket', fn ($q) => $q->where('status', '<>', 'cancelled'))
                        ->sum('delivered_qty');

                    $projectedTotal = (float) $deliveredElsewhere + $alreadyDelivered + $thisDelivery;

                    if ($projectedTotal > $needed + 0.01) {
                        $stillNeeded = max(0, $needed - $deliveredElsewhere - $alreadyDelivered);
                        throw new \InvalidArgumentException(
                            "\"{$item->item_name}\" — cannot deliver {$thisDelivery} {$item->unit}: "
                            . "{$deliveredElsewhere} {$item->unit} already delivered on another pick ticket "
                            . "for this line, only {$stillNeeded} {$item->unit} still needed. If this is a "
                            . "genuine second batch, increase the sale item's ordered quantity first."
                        );
                    }

                    // Guardrail 2: require this delivery to be backed by a real
                    // inventory allocation — either the one already on the item, or
                    // one selected right now — so stock and Sale Status coverage
                    // never again silently drift from what was actually delivered.
                    if ($item->inventory_allocation_id) {
                        $allocation = InventoryAllocation::with('inventoryReceipt')->find($item->inventory_allocation_id);

                        // The allocation already reserves up to $allocation->quantity —
                        // that's normal (e.g. it was set up earlier via "Assign from
                        // stock"), and delivering up to that reserved amount needs no
                        // extra receipt capacity at all. Only delivering BEYOND what's
                        // already reserved (a genuine top-up) needs to draw more from
                        // the receipt. A bare `$thisDelivery > available_qty` check here
                        // is wrong — available_qty already nets out this allocation's
                        // own reservation, so it would reject the completely normal case
                        // of delivering an already-fully-reserved allocation (confirmed
                        // live 2026-09-18: a 1600 SF allocation created up front couldn't
                        // be delivered at all, since available_qty on its receipt was
                        // already 0 — entirely expected, not a shortage).
                        $extraNeeded = max(0, ($alreadyDelivered + $thisDelivery) - (float) $allocation->quantity);

                        if ($extraNeeded > 0) {
                            $receiptAvailable = $allocation->inventoryReceipt->available_qty;

                            if ($extraNeeded > $receiptAvailable + 0.001) {
                                throw new \InvalidArgumentException(
                                    "\"{$item->item_name}\" — cannot deliver {$thisDelivery} {$item->unit}: "
                                    . "only {$receiptAvailable} {$item->unit} left in the linked receipt (#{$allocation->inventory_receipt_id}) "
                                    . "beyond what's already reserved for this item."
                                );
                            }

                            $allocation->increment('quantity', $extraNeeded);
                        }
                    } else {
                        $receiptId = $receiptSelections[$item->id] ?? null;

                        if (! $receiptId) {
                            throw new \InvalidArgumentException(
                                "\"{$item->item_name}\" has no linked inventory — select which receipt this is "
                                . "coming from before it can be delivered."
                            );
                        }

                        if (! $saleItem) {
                            throw new \InvalidArgumentException(
                                "\"{$item->item_name}\" has no linked sale item — cannot allocate inventory to it."
                            );
                        }

                        $receipt = InventoryReceipt::with('allocations')->findOrFail($receiptId);

                        $newAllocation = $this->inventory->allocate(
                            $receipt,
                            $saleItem,
                            $thisDelivery,
                            "Linked at delivery time (Pick Ticket {$pickTicket->pt_number})",
                        );

                        $item->inventory_allocation_id = $newAllocation->id;
                    }
                }

                if ($thisDelivery > 0) {
                    // Cap so we never exceed the ordered qty. Rounded to the column's 2dp:
                    // float addition (e.g. 300 + 284.82 = 584.8199999…) otherwise lands a
                    // hair under the ordered qty and leaves the ticket stuck at partial.
                    $newTotal = round(min($alreadyDelivered + $thisDelivery, $ordered), 2);
                    $item->update(['delivered_qty' => $newTotal]);

                    $applied = round($newTotal - $alreadyDelivered, 2);
                    if ($applied > 0) {
                        $deliveredLines[] = [
                            'pick_ticket_item_id'  => $item->id,
                            'item_name'            => $item->item_name,
                            'unit'                 => $item->unit,
                            'quantity'             => $applied,
                            'previously_delivered' => $alreadyDelivered,
                            'ordered_qty'          => $ordered,
                            'sort_order'           => (int) $item->sort_order,
                        ];
                    }

                    $alreadyDelivered = $newTotal;
                }

                // Same tolerance as syncOpenTicketLines(), so float noise never counts as short
                if ($alreadyDelivered + 0.005 < $ordered) {
                    $allFullyDelivered = false;
                }
            }

            $noteParts = [];
            if ($receivedBy)    $noteParts[] = 'Received by: ' . $receivedBy;
            if ($deliveryNotes) $noteParts[] = $deliveryNotes;

            if ($allFullyDelivered) {
                $this->markFullyDelivered($pickTicket, $now, $noteParts);
            } else {
                $pickTicket->update([
                    'status'       => 'partially_delivered',
                    'delivered_at' => $pickTicket->delivered_at ?? $now, // stamp first partial delivery
                    'notes'        => $noteParts ? trim(($pickTicket->notes ? $pickTicket->notes . "\n" : '') . implode("\n", $noteParts)) : $pickTicket->notes, // append, keep earlier notes
                ]);
            }

            // One packing list per delivery (partial or full), listing only what went
            // out on this trip, for the customer / installer to sign.
            if (! $deliveredLines) {
                return null;
            }

            $packingList = PackingList::create([
                'pick_ticket_id' => $pickTicket->id,
                'sale_id'        => $pickTicket->sale_id,
                'received_by'    => $receivedBy,
                'received_date'  => $now->toDateString(),
                'delivered_at'   => $now,
                'notes'          => $deliveryNotes,
            ]);
            $packingList->items()->createMany($deliveredLines);

            return $packingList;
        });
    }

    /**
     * Close out a ticket whose every line is fully delivered: release its
     * inventory allocations, mark it delivered, and roll linked POs forward.
     */
    /**
     * Repair for tickets left at partially_delivered although every line is fully
     * delivered (the float rounding bug fixed 2026-12-03 in deliver()). Finishes
     * them the same way the last delivery would have. Returns true when it did.
     */
    public function completeIfFullyDelivered(PickTicket $pickTicket): bool
    {
        if ($pickTicket->status !== 'partially_delivered') {
            return false;
        }

        $pickTicket->load('items');

        if ($pickTicket->items->isEmpty() || ! $pickTicket->items->every(
            fn ($i) => (float) $i->delivered_qty + 0.005 >= (float) $i->quantity
        )) {
            return false;
        }

        DB::transaction(fn () => $this->markFullyDelivered($pickTicket, now()));

        return true;
    }

    private function markFullyDelivered(PickTicket $pickTicket, $now, array $noteParts = []): void
    {
        $allocationIds = $pickTicket->items
            ->pluck('inventory_allocation_id')
            ->filter()
            ->values()
            ->all();

        InventoryAllocation::whereIn('id', $allocationIds)
            ->update(['released_at' => $now]);

        $pickTicket->update([
            'status'       => 'delivered',
            'delivered_at' => $pickTicket->delivered_at ?? $now,
            'returned_at'  => null,
            'notes'        => $noteParts ? trim(($pickTicket->notes ? $pickTicket->notes . "\n" : '') . implode("\n", $noteParts)) : $pickTicket->notes, // append, keep earlier notes
        ]);

        $this->transitionPOsToDelivered($pickTicket);
    }

    /**
     * The qty a sale material line actually needs fulfilled: its Order Qty when
     * set, otherwise the design Qty. Matches how POs, work orders, profits and
     * the delivery guardrail already read a sale item.
     */
    public static function effectiveQty(SaleItem $saleItem): float
    {
        return $saleItem->order_qty !== null
            ? (float) $saleItem->order_qty
            : (float) $saleItem->quantity;
    }

    /**
     * Keep open pick ticket lines in step with the sale after its quantities
     * change (e.g. Order Qty edited down because less was needed).
     *
     * Found live 2026-11-19, Sale #93: underlayment Order Qty was cut to 200 and
     * 200 was delivered, but the PT line still held the 320 design qty it was
     * created with, so the ticket was stuck at "Partial" forever.
     *
     * Only lines that are the sole non-cancelled PT line for their sale item are
     * synced — when material is split across several tickets/batches there's no
     * safe way to know which line should absorb the change. A line is never set
     * below what's already been delivered on it. A partially delivered ticket
     * whose lines are all now fully delivered is closed out as delivered.
     *
     * A line tied to an inventory allocation is never raised above that
     * allocation's quantity: raising it would ask the warehouse for stock that
     * isn't reserved. Found live 2026-12-23, Sale #113: PO received 12 of 14,
     * the line was claimed at 12, a sale save pushed it to 14, then the loose
     * 2 were allocated as a second line, so the ticket asked for 16. A shortfall
     * stays visible as unallocated qty on the sale; only an unallocated
     * placeholder line follows the sale qty up.
     */
    public function syncQuantitiesFromSale(Sale $sale): void
    {
        $items = PickTicketItem::with(['saleItem', 'pickTicket', 'inventoryAllocation'])
            ->whereNotNull('sale_item_id')
            ->whereHas('pickTicket', fn ($q) => $q
                ->where('sale_id', $sale->id)
                ->whereIn('status', PickTicket::ACTIVE_STATUSES))
            ->get();

        if ($items->isEmpty()) {
            return;
        }

        $lineCounts = PickTicketItem::whereIn('sale_item_id', $items->pluck('sale_item_id')->unique())
            ->whereHas('pickTicket', fn ($q) => $q->where('status', '<>', 'cancelled'))
            ->selectRaw('sale_item_id, COUNT(*) as c')
            ->groupBy('sale_item_id')
            ->pluck('c', 'sale_item_id');

        $touched = [];

        foreach ($items as $item) {
            if (! $item->saleItem || (int) ($lineCounts[$item->sale_item_id] ?? 0) !== 1) {
                continue;
            }

            $target = self::effectiveQty($item->saleItem);

            if ($item->inventory_allocation_id && $item->inventoryAllocation) {
                $target = min($target, (float) $item->inventoryAllocation->quantity);
            }

            $target = max($target, (float) $item->delivered_qty);

            if (abs($target - (float) $item->quantity) < 0.005) {
                continue;
            }

            $item->update(['quantity' => $target]);
            $touched[$item->pick_ticket_id] = $item->pickTicket;
        }

        foreach ($touched as $pickTicket) {
            if ($pickTicket->status !== 'partially_delivered') {
                continue;
            }

            $pickTicket->load('items');

            $allDelivered = $pickTicket->items->every(
                fn ($i) => (float) $i->delivered_qty + 0.005 >= (float) $i->quantity
            );

            if ($allDelivered) {
                $this->markFullyDelivered($pickTicket, now());
            }
        }
    }

    /**
     * Record a return (full or partial) against the pick ticket.
     *
     * $itemQtys is a map of [pick_ticket_item_id => qty_returned_this_time].
     * Returned qty is added to each item's returned_qty (capped at delivered_qty).
     *
     * If net-at-site (delivered - returned) reaches 0 for all items → status = returned,
     * allocations released_at cleared. Otherwise → partially_delivered.
     */
    public function returnTicket(PickTicket $pickTicket, array $itemQtys = [], ?string $returnNotes = null): void
    {
        $pickTicket->loadMissing('items');

        DB::transaction(function () use ($pickTicket, $itemQtys, $returnNotes) {
            $now        = now();
            $anyStillOut = false;
            // Whether the ticket still owes undelivered material, independent of
            // returns — a ticket that was delivered in full and later has some of
            // it returned is NOT "partially delivered"; only a ticket that never
            // went out in full still belongs in that status. Conflating the two
            // (added 2026-10-01, bug found live: 5 of 7 'partially_delivered'
            // tickets had every item's delivered_qty already == quantity — they'd
            // simply had a normal partial return of leftover material, not an
            // incomplete delivery) wrongly flagged fully-delivered tickets as
            // still needing warehouse action.
            $anyUnderDelivered = false;

            foreach ($pickTicket->items as $item) {
                $returning       = max(0, (float) ($itemQtys[$item->id] ?? 0));
                $alreadyReturned = (float) $item->returned_qty;
                $totalDelivered  = (float) $item->delivered_qty;

                if ($returning > 0) {
                    $newReturned = min($alreadyReturned + $returning, $totalDelivered);
                    $item->update(['returned_qty' => $newReturned]);
                    $alreadyReturned = $newReturned;
                }

                $netOut = $totalDelivered - $alreadyReturned;
                if ($netOut > 0) {
                    $anyStillOut = true;
                }

                if ($totalDelivered + 0.01 < (float) $item->quantity) {
                    $anyUnderDelivered = true;
                }
            }

            $noteParts = [];
            if ($returnNotes) {
                $noteParts[] = 'Return notes: ' . $returnNotes;
            }

            if ($anyStillOut && $anyUnderDelivered) {
                $pickTicket->update([
                    'status'      => 'partially_delivered',
                    'returned_at' => $pickTicket->returned_at ?? $now,
                    'notes'       => $noteParts ? trim(($pickTicket->notes ? $pickTicket->notes . "\n" : '') . implode("\n", $noteParts)) : $pickTicket->notes, // append, keep earlier notes
                ]);
            } elseif ($anyStillOut) {
                // Delivery was complete; some (not all) of it has since come back.
                // Nothing left for the warehouse to deliver, so this stays 'delivered'
                // rather than reverting to a status that implies otherwise.
                $pickTicket->update([
                    'status'      => 'delivered',
                    'returned_at' => $pickTicket->returned_at ?? $now,
                    'notes'       => $noteParts ? trim(($pickTicket->notes ? $pickTicket->notes . "\n" : '') . implode("\n", $noteParts)) : $pickTicket->notes, // append, keep earlier notes
                ]);
            } else {
                // All items fully returned — clear released_at on allocations
                $allocationIds = $pickTicket->items
                    ->pluck('inventory_allocation_id')
                    ->filter()
                    ->values()
                    ->all();

                InventoryAllocation::whereIn('id', $allocationIds)
                    ->update(['released_at' => null]);

                $pickTicket->update([
                    'status'      => 'returned',
                    'returned_at' => $pickTicket->returned_at ?? $now,
                    'notes'       => $noteParts ? trim(($pickTicket->notes ? $pickTicket->notes . "\n" : '') . implode("\n", $noteParts)) : $pickTicket->notes, // append, keep earlier notes
                ]);
            }
        });
    }

    /** Warehouse: items pulled off the shelves. */
    public function markPicked(PickTicket $pickTicket): void
    {
        if ($pickTicket->status !== 'ready') {
            throw new \InvalidArgumentException('Only a ticket that is Ready to Pick can be marked picked.');
        }

        $pickTicket->update(['status' => 'picked', 'picked_at' => now(), 'picked_by' => auth()->id()]);
    }

    /**
     * Warehouse: material set in a staging spot, waiting for the installer or the truck.
     * From "Ready to Pick" this does both steps at once (picked and staged).
     */
    public function markStaged(PickTicket $pickTicket, ?string $location = null): void
    {
        if (! in_array($pickTicket->status, ['ready', 'picked'], true)) {
            throw new \InvalidArgumentException('Only a ticket that is Ready to Pick or Picked can be staged.');
        }

        $now = now();
        $pickTicket->update([
            'status'           => 'staged',
            'picked_at'        => $pickTicket->picked_at ?? $now,
            'picked_by'        => $pickTicket->picked_by ?? auth()->id(),
            'staged_at'        => $now,
            'staged_by'        => auth()->id(),
            'staging_location' => $location !== null && trim($location) !== '' ? trim($location) : null,
        ]);
    }

    /**
     * Cancel the pick ticket.
     *
     * Releases any linked inventory allocations that were never delivered
     * (released_at still null) so that reserved stock goes back into the
     * warehouse's available pool. Allocations already released via delivery
     * are left alone, since that stock has physically left the warehouse.
     * Pick ticket item rows are kept (with their allocation link cleared)
     * so the cancelled ticket's history stays visible.
     */
    public function cancel(PickTicket $pickTicket): void
    {
        DB::transaction(function () use ($pickTicket) {
            $pickTicket->loadMissing('items');

            $allocationIds = $pickTicket->items
                ->pluck('inventory_allocation_id')
                ->filter()
                ->values()
                ->all();

            if ($allocationIds) {
                $releasableIds = InventoryAllocation::whereIn('id', $allocationIds)
                    ->whereNull('released_at')
                    ->pluck('id')
                    ->all();

                if ($releasableIds) {
                    PickTicketItem::where('pick_ticket_id', $pickTicket->id)
                        ->whereIn('inventory_allocation_id', $releasableIds)
                        ->update(['inventory_allocation_id' => null]);

                    InventoryAllocation::whereIn('id', $releasableIds)->delete();
                }
            }

            $pickTicket->update(['status' => 'cancelled']);
        });
    }

    /**
     * After a pick ticket is fully delivered, transition any linked POs from
     * 'received' → 'delivered' if every sale item on the PO now has a fully
     * delivered pick ticket item.
     */
    private function transitionPOsToDelivered(PickTicket $pickTicket): void
    {
        $saleItemIds = $pickTicket->items->pluck('sale_item_id')->filter()->unique()->values()->all();
        if (empty($saleItemIds)) {
            return;
        }

        $poIds = PurchaseOrderItem::whereIn('sale_item_id', $saleItemIds)
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->where('purchase_orders.status', 'received')
            ->pluck('purchase_orders.id')
            ->unique()
            ->all();

        foreach ($poIds as $poId) {
            $po = PurchaseOrder::with('items')->find($poId);
            if (! $po) {
                continue;
            }

            $allDelivered = $po->items->every(function ($poItem) {
                if (! $poItem->sale_item_id) {
                    return true; // items without a sale link don't block
                }

                return PickTicketItem::where('sale_item_id', $poItem->sale_item_id)
                    ->join('pick_tickets', 'pick_tickets.id', '=', 'pick_ticket_items.pick_ticket_id')
                    ->where('pick_tickets.status', 'delivered')
                    ->whereColumn('pick_ticket_items.delivered_qty', '>=', 'pick_ticket_items.quantity')
                    ->exists();
            });

            if ($allDelivered) {
                $po->update(['status' => 'delivered']);
            }
        }
    }

    /**
     * When a pick ticket delivery is reverted, move any 'delivered' POs that
     * have sale items on this ticket back to 'received'.
     */
    private function revertPOsFromDelivered(PickTicket $pickTicket): void
    {
        $saleItemIds = $pickTicket->items->pluck('sale_item_id')->filter()->unique()->values()->all();
        if (empty($saleItemIds)) {
            return;
        }

        $poIds = PurchaseOrderItem::whereIn('sale_item_id', $saleItemIds)
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->where('purchase_orders.status', 'delivered')
            ->pluck('purchase_orders.id')
            ->unique()
            ->all();

        if (! empty($poIds)) {
            PurchaseOrder::whereIn('id', $poIds)->update(['status' => 'received']);
        }
    }

    /**
     * Revert the pick ticket one step backwards in the status flow.
     *
     * picked              → ready   (clears picked_at/by)
     * staged              → picked  (clears staged_at/by and the staging location)
     * delivered / partially_delivered / returned → staged | picked | ready, whichever
     *   step the ticket last reached (resets delivered/returned qty, re-reserves stock)
     * ready has no warehouse step to go back to — use cancelRequest().
     */
    public function revertStatus(PickTicket $pickTicket): void
    {
        DB::transaction(function () use ($pickTicket) {
            switch ($pickTicket->status) {

                // 'ready' has no warehouse step to go back to: the admin cancels the
                // request instead (cancelRequest()).

                case 'picked':
                    $pickTicket->update(['status' => 'ready', 'picked_at' => null, 'picked_by' => null]);
                    break;

                case 'staged':
                    $pickTicket->update(['status' => 'picked', 'staged_at' => null, 'staged_by' => null, 'staging_location' => null]);
                    break;

                case 'delivered':
                case 'partially_delivered':
                    $pickTicket->loadMissing('items');

                    foreach ($pickTicket->items as $item) {
                        $item->update(['delivered_qty' => 0]);
                    }

                    // Delivered quantities are reset, so the deliveries' packing lists no longer apply
                    PackingList::where('pick_ticket_id', $pickTicket->id)->delete();

                    // Un-release allocations so stock is reserved again
                    $allocationIds = $pickTicket->items
                        ->pluck('inventory_allocation_id')
                        ->filter()->values()->all();

                    if ($allocationIds) {
                        InventoryAllocation::whereIn('id', $allocationIds)
                            ->update(['released_at' => null]);
                    }

                    $pickTicket->update(['status' => $this->statusBeforeHandoff($pickTicket), 'delivered_at' => null]);

                    // Revert any POs that were auto-transitioned to delivered
                    $this->revertPOsFromDelivered($pickTicket);
                    break;

                case 'returned':
                    $pickTicket->loadMissing('items');

                    foreach ($pickTicket->items as $item) {
                        $item->update(['delivered_qty' => 0, 'returned_qty' => 0]);
                    }

                    // Delivered quantities are reset, so the deliveries' packing lists no longer apply
                    PackingList::where('pick_ticket_id', $pickTicket->id)->delete();

                    // Un-release allocations — stock is back in warehouse
                    $allocationIds = $pickTicket->items
                        ->pluck('inventory_allocation_id')
                        ->filter()->values()->all();

                    if ($allocationIds) {
                        InventoryAllocation::whereIn('id', $allocationIds)
                            ->update(['released_at' => null]);
                    }

                    $pickTicket->update([
                        'status'       => $this->statusBeforeHandoff($pickTicket),
                        'delivered_at' => null,
                        'returned_at'  => null,
                    ]);
                    break;
            }
        });
    }

    /** Where a ticket goes back to when its pickup/delivery is undone. */
    private function statusBeforeHandoff(PickTicket $pickTicket): string
    {
        return $pickTicket->staged_at ? 'staged' : ($pickTicket->picked_at ? 'picked' : 'ready');
    }
}
