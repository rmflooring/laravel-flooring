<?php

namespace App\Services\Agent\Command;

use App\Http\Controllers\Pages\PurchaseOrderController;
use App\Models\AgentChat;
use App\Models\InventoryAllocation;
use App\Models\InventoryReceipt;
use App\Models\Opportunity;
use App\Models\PurchaseOrderItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Models\WorkOrder;
use App\Services\Agent\AgentToolValidationException;
use App\Services\InventoryService;
use App\Services\PickTicketService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Agent tools for material coverage: what each material line on a sale still needs, and
 * allocating matching stock from inventory to it (Agent page and email agent).
 *
 * Rules agreed with Richard (2026-12-23):
 *  - A line still needs: Order Qty (or Qty) minus what's allocated from stock minus what's
 *    still owed on open POs. Stock received from a PO is auto-allocated on receipt, so it's
 *    counted once, as allocated. Qty already on a PO is never pulled from stock.
 *  - Stock matches the way "Assign from stock" on the Sale Status page does: same catalog
 *    item (InventoryService::resolveStyleId), or for a line with no catalog item, receipts
 *    from that line's own POs. Never a "similar" product.
 *  - Oldest receipt first, never more than the line still needs.
 *  - allocate_from_inventory shows the plan and changes nothing until the user confirms
 *    (confirmed=true). It allocates and updates the pick ticket exactly like
 *    InventoryAllocationController::store, and can be undone while the pick ticket is
 *    still pending or ready.
 */
class InventoryTools
{
    public function __construct(
        private AgentActionService $actions,
        private InventoryService $inventory,
        private PickTicketService $pickTickets,
    ) {}

    private function po(): PurchaseOrderController
    {
        return app(PurchaseOrderController::class);
    }

    // ── check_material_coverage ─────────────────────────────────────────────

    public function checkCoverage(User $user, array $in): array
    {
        if (! $this->allowed($user)) {
            return $this->denied();
        }

        $sales = $this->sales($in);

        $out = $sales->map(function (Sale $sale) {
            $lines = $this->lines($sale);
            $plan = $this->plan($lines);

            return array_filter([
                'sale_id' => $sale->id,
                'sale_number' => $sale->sale_number,
                'status' => $sale->status,
                'can_allocate' => $this->blockReason($sale) === null,
                'why_not' => $this->blockReason($sale),
                'lines' => $lines->map(fn ($l) => $this->lineOut($l, $plan))->values()->all(),
                'no_material_lines' => $lines->isEmpty() ? true : null,
            ], fn ($v) => $v !== null);
        })->values()->all();

        return [
            'result' => ['sales' => $out],
            'cards' => [],
            'summary' => 'check_material_coverage: ' . $sales->count() . ' sale(s)',
        ];
    }

    // ── allocate_from_inventory ─────────────────────────────────────────────

    public function allocate(User $user, ?AgentChat $chat, array $in): array
    {
        if (! $this->allowed($user)) {
            return $this->denied();
        }

        $sale = $this->sale($in);
        if (! $sale) {
            throw new AgentToolValidationException('Give the sale_number (or sale_id) of the sale to allocate to.');
        }
        if ($reason = $this->blockReason($sale)) {
            throw new AgentToolValidationException($reason);
        }

        $only = collect($in['sale_item_ids'] ?? [])->map(fn ($id) => (int) $id)->filter()->values();
        if ($only->isNotEmpty()) {
            $unknown = $only->diff(SaleItem::where('sale_id', $sale->id)->where('item_type', 'material')->pluck('id'));
            if ($unknown->isNotEmpty()) {
                throw new AgentToolValidationException('Line(s) ' . $unknown->implode(', ') . " aren't material lines on sale {$sale->sale_number}.");
            }
        }

        $lines = $this->lines($sale, $only->all());
        $plan = $this->plan($lines);
        $summary = $this->planSummary($lines, $plan);

        if (empty($plan)) {
            return [
                'result' => [
                    'allocated' => false,
                    'nothing_to_allocate' => true,
                    'sale_number' => $sale->sale_number,
                    ...$summary,
                    'message' => 'Nothing was allocated: no line that still needs material has matching stock in inventory.',
                ],
                'cards' => [],
                'summary' => "allocate_from_inventory(sale {$sale->sale_number}): nothing in stock to allocate",
            ];
        }

        if (empty($in['confirmed'])) {
            return [
                'result' => [
                    'held' => true,
                    'needs_confirmation' => true,
                    'sale_number' => $sale->sale_number,
                    ...$summary,
                    'message' => 'Nothing allocated yet. Show the user this plan (line, qty, from which stock) and what stays '
                        . 'short, and ask them to confirm. Only after they say yes, call again with confirmed=true.',
                ],
                'cards' => [],
                'summary' => "allocate_from_inventory(sale {$sale->sale_number}): plan shown, " . count($plan) . ' allocation(s), waiting for confirmation',
            ];
        }

        // Confirmed: work it out again inside the transaction (stock may have moved since
        // the plan was shown) and allocate exactly like "Assign from stock".
        [$allocations, $lines, $plan] = DB::transaction(function () use ($sale, $only) {
            $lines = $this->lines($sale, $only->all(), lock: true);
            $plan = $this->plan($lines);
            $made = [];

            foreach ($plan as $step) {
                $receipt = InventoryReceipt::with(['allocations', 'transactions'])->findOrFail($step['receipt_id']);
                $item = $lines->first(fn ($l) => $l['item']->id === $step['sale_item_id'])['item'];
                $allocation = $this->inventory->allocate($receipt, $item, $step['quantity'], 'Allocated by the agent');

                $workOrder = WorkOrder::where('sale_id', $sale->id)
                    ->where('status', '<>', 'cancelled')
                    ->whereHas('items.relatedMaterials', fn ($q) => $q->where('sale_item_id', $item->id))
                    ->first();
                $this->pickTickets->createFromAllocation($allocation, $workOrder);

                $made[] = $allocation;
            }

            return [$made, $lines, $plan];
        });

        if (empty($allocations)) {
            return [
                'result' => [
                    'allocated' => false,
                    'nothing_to_allocate' => true,
                    'sale_number' => $sale->sale_number,
                    ...$this->planSummary($lines, $plan),
                    'message' => 'Nothing was allocated: the stock in the plan has been used since it was shown.',
                ],
                'cards' => [],
                'summary' => "allocate_from_inventory(sale {$sale->sale_number}): stock gone before confirming",
            ];
        }

        $action = $this->actions->record($chat, $user, 'allocate_inventory', 'sale', $sale->id, null, [
            'allocation_ids' => collect($allocations)->pluck('id')->all(),
        ]);

        // What's still short after allocating
        $after = $this->lines($sale, $only->all());
        $done = $this->planSummary($after, []);
        $total = collect($plan)->count();
        $ptNumbers = \App\Models\PickTicketItem::whereIn('inventory_allocation_id', collect($allocations)->pluck('id'))
            ->with('pickTicket')->get()->pluck('pickTicket.pt_number')->filter()->unique()->values()->all();

        $card = [
            'type' => 'sale',
            'id' => $sale->id,
            'title' => "Sale {$sale->sale_number} · stock allocated",
            'badge' => 'Allocated',
            'lines' => array_values(array_filter([
                $sale->customer_name ?: null,
                $total . ' ' . ($total === 1 ? 'allocation' : 'allocations') . ' from inventory',
                $ptNumbers ? 'Pick ticket ' . implode(', ', $ptNumbers) : null,
            ])),
            'url' => route('pages.sales.status', $sale),
            'action' => ['id' => $action->id, 'label' => $action->label(), 'undone' => false],
        ];

        return [
            'result' => [
                'created' => true,
                'action_id' => $action->id,
                'sale_number' => $sale->sale_number,
                'allocated' => collect($plan)->map(fn ($s) => [
                    'sale_item_id' => $s['sale_item_id'],
                    'material' => $s['material'],
                    'room' => $s['room'],
                    'quantity' => $s['quantity'],
                    'unit' => $s['unit'],
                    'from_stock' => $s['receipt_label'],
                ])->values()->all(),
                'pick_tickets' => $ptNumbers,
                'still_short' => $done['still_short'],
                'still_short_note' => $done['still_short'] ? 'These lines still need material: order it (a purchase order) or wait for stock.' : null,
            ],
            'cards' => [$card],
            'summary' => "allocate_from_inventory(sale {$sale->sale_number}): {$total} allocation(s)"
                . ($ptNumbers ? ', PT ' . implode(', ', $ptNumbers) : ''),
        ];
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    /**
     * Material lines on the sale with what they need and the matching stock.
     *
     * @return Collection<int, array{item: SaleItem, room: string, name: string, unit: string, needed: float,
     *     allocated: float, on_order: float, still_needed: float, stock: array<int, array{id: int, available: float, label: string}>}>
     */
    private function lines(Sale $sale, array $onlyIds = [], bool $lock = false): Collection
    {
        $sale->load([
            'rooms' => fn ($q) => $q->orderBy('sort_order'),
            'rooms.items' => fn ($q) => $q->where('item_type', 'material')->where('is_removed', false)
                ->when($onlyIds, fn ($q) => $q->whereIn('id', $onlyIds))->orderBy('sort_order'),
        ]);

        $items = $sale->rooms->flatMap->items;
        if ($items->isEmpty()) {
            return collect();
        }
        $ids = $items->pluck('id')->all();

        // Allocated from stock — not counting allocations on a cancelled pick ticket (same as the Sale Status page)
        $allocated = InventoryAllocation::whereIn('inventory_allocations.sale_item_id', $ids)
            ->leftJoin('pick_ticket_items', 'pick_ticket_items.inventory_allocation_id', '=', 'inventory_allocations.id')
            ->leftJoin('pick_tickets', 'pick_tickets.id', '=', 'pick_ticket_items.pick_ticket_id')
            ->where(fn ($q) => $q->whereNull('pick_tickets.id')->orWhere('pick_tickets.status', '<>', 'cancelled'))
            ->selectRaw('inventory_allocations.sale_item_id, SUM(inventory_allocations.quantity) as total')
            ->groupBy('inventory_allocations.sale_item_id')
            ->pluck('total', 'sale_item_id')
            ->map(fn ($v) => (float) $v);

        // Still owed by the vendor on open POs (what's been received is already allocated)
        $poItems = PurchaseOrderItem::with('receipts')
            ->whereIn('sale_item_id', $ids)
            ->whereHas('purchaseOrder', fn ($q) => $q->where('sale_id', $sale->id)->where('status', '<>', 'cancelled'))
            ->get();
        $onOrder = $poItems->groupBy('sale_item_id')->map(fn ($rows) => round($rows->sum(fn ($r) => $r->remainingQty()), 2));

        $out = collect();
        foreach ($sale->rooms as $room) {
            foreach ($room->items as $item) {
                $needed = PickTicketService::effectiveQty($item);
                $alloc = round((float) ($allocated[$item->id] ?? 0), 2);
                $ordered = (float) ($onOrder[$item->id] ?? 0);

                $out->push([
                    'item' => $item,
                    'room' => $room->room_name ?: 'Unnamed Room',
                    'name' => $this->po()->buildItemName($item),
                    'unit' => (string) $item->unit,
                    'needed' => round($needed, 2),
                    'allocated' => $alloc,
                    'on_order' => $ordered,
                    'still_needed' => round(max(0, $needed - $alloc - $ordered), 2),
                    'stock' => $this->matchingStock($item, $poItems->where('sale_item_id', $item->id)->pluck('id')->all(), $lock),
                ]);
            }
        }

        return $out;
    }

    /** Receipts with stock available for this line, oldest first. */
    private function matchingStock(SaleItem $item, array $poItemIds, bool $lock): array
    {
        $styleId = $this->inventory->resolveStyleId($item);

        $query = InventoryReceipt::with(['allocations', 'transactions'])->orderBy('received_date')->orderBy('id');
        if ($styleId) {
            $query->where('product_style_id', $styleId);
        } elseif ($poItemIds) {
            $query->whereNull('product_style_id')->whereIn('purchase_order_item_id', $poItemIds);
        } else {
            return [];
        }
        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'available' => round($r->available_qty, 2),
                'label' => "receipt #{$r->id}, received " . ($r->received_date?->format('M j, Y') ?? '?')
                    . ($r->purchase_order_id ? ' (from a PO)' : ''),
            ])
            ->filter(fn ($r) => $r['available'] > 0.001)
            ->values()
            ->all();
    }

    /**
     * Oldest stock first, never more than a line still needs; a receipt shared by two
     * lines is only used once.
     *
     * @return array<int, array{sale_item_id: int, receipt_id: int, quantity: float, material: string, room: string, unit: string, receipt_label: string}>
     */
    private function plan(Collection $lines): array
    {
        $used = [];
        $plan = [];

        foreach ($lines as $l) {
            $need = $l['still_needed'];
            foreach ($l['stock'] as $r) {
                if ($need <= 0.001) {
                    break;
                }
                $left = round($r['available'] - ($used[$r['id']] ?? 0), 2);
                if ($left <= 0.001) {
                    continue;
                }
                $take = round(min($need, $left), 2);
                $used[$r['id']] = ($used[$r['id']] ?? 0) + $take;
                $need = round($need - $take, 2);
                $plan[] = [
                    'sale_item_id' => $l['item']->id,
                    'receipt_id' => $r['id'],
                    'quantity' => $take,
                    'material' => $l['name'],
                    'room' => $l['room'],
                    'unit' => $l['unit'],
                    'receipt_label' => $r['label'],
                ];
            }
        }

        return $plan;
    }

    /** The plan grouped for Claude: what gets allocated, what stays short, what's already covered. */
    private function planSummary(Collection $lines, array $plan): array
    {
        $byLine = collect($plan)->groupBy('sale_item_id');

        $toAllocate = $byLine->map(fn ($steps) => [
            'sale_item_id' => $steps->first()['sale_item_id'],
            'material' => $steps->first()['material'],
            'room' => $steps->first()['room'],
            'quantity' => round($steps->sum('quantity'), 2),
            'unit' => $steps->first()['unit'],
            'from_stock' => $steps->map(fn ($s) => "{$s['quantity']} from {$s['receipt_label']}")->all(),
        ])->values()->all();

        $short = $lines->map(function ($l) use ($byLine) {
            $left = round($l['still_needed'] - (float) ($byLine->get($l['item']->id)?->sum('quantity') ?? 0), 2);

            return $left > 0.001 ? array_filter([
                'sale_item_id' => $l['item']->id,
                'material' => $l['name'],
                'room' => $l['room'],
                'still_needed' => $left,
                'unit' => $l['unit'],
                'on_order' => $l['on_order'] > 0 ? $l['on_order'] : null,
                'why' => empty($l['stock']) ? 'no matching stock in inventory' : 'not enough matching stock',
            ], fn ($v) => $v !== null) : null;
        })->filter()->values()->all();

        $covered = $lines->filter(fn ($l) => $l['still_needed'] <= 0.001)->map(fn ($l) => array_filter([
            'material' => $l['name'],
            'room' => $l['room'],
            'allocated' => $l['allocated'] ?: null,
            'on_order' => $l['on_order'] ?: null,
            'unit' => $l['unit'],
        ], fn ($v) => $v !== null))->values()->all();

        return [
            'to_allocate' => $toAllocate,
            'still_short' => $short,
            'already_covered' => $covered,
        ];
    }

    private function lineOut(array $l, array $plan): array
    {
        $fromStock = round(collect($plan)->where('sale_item_id', $l['item']->id)->sum('quantity'), 2);

        return array_filter([
            'sale_item_id' => $l['item']->id,
            'room' => $l['room'],
            'material' => $l['name'],
            'unit' => $l['unit'],
            'needed' => $l['needed'],
            'allocated_from_stock' => $l['allocated'],
            'on_open_po' => $l['on_order'],
            'still_needed' => $l['still_needed'],
            'stock_available_to_allocate' => $l['still_needed'] > 0 ? $fromStock : null,
            'short_after_stock' => $l['still_needed'] > 0 ? round($l['still_needed'] - $fromStock, 2) : null,
        ], fn ($v) => $v !== null);
    }

    /**
     * The sale by its number (what people say: "sale #245" is sale_number 245) or by id.
     * Ids and numbers differ, so the number is preferred. Null if neither was given.
     */
    public function sale(array $in): ?Sale
    {
        $number = trim(ltrim((string) ($in['sale_number'] ?? ''), '#'));
        if ($number !== '') {
            return Sale::where('sale_number', $number)->first()
                ?? throw new AgentToolValidationException("There is no sale #{$number}.");
        }
        if (! empty($in['sale_id'])) {
            return Sale::find((int) $in['sale_id'])
                ?? throw new AgentToolValidationException("There is no sale with id {$in['sale_id']}.");
        }

        return null;
    }

    /** Sales to look at: one sale, or a job's sales. */
    private function sales(array $in): Collection
    {
        if ($sale = $this->sale($in)) {
            return collect([$sale]);
        }

        $opp = Opportunity::find((int) ($in['opportunity_id'] ?? 0));
        if (! $opp) {
            throw new AgentToolValidationException('Give the sale_number (or sale_id) or the opportunity_id.');
        }
        $sales = Sale::where('opportunity_id', $opp->id)->whereNotIn('status', ['cancelled'])->orderBy('id')->get();
        if ($sales->isEmpty()) {
            throw new AgentToolValidationException("Opportunity #{$opp->id} has no sale yet.");
        }

        return $sales;
    }

    private function blockReason(Sale $sale): ?string
    {
        if ($sale->hasActiveChangeOrder()) {
            return "Sale {$sale->sale_number} has a change order in progress. Material can't be allocated until it's approved or cancelled.";
        }
        if (! $sale->isApprovedForWork()) {
            return "Sale {$sale->sale_number} isn't approved (it's " . str_replace('_', ' ', (string) $sale->status) . '), so material can\'t be allocated yet.';
        }

        return null;
    }

    private function allowed(User $user): bool
    {
        return $user->hasRole('admin') || $user->can('view sale status');
    }

    private function denied(): array
    {
        return [
            'result' => ['authorized' => false, 'message' => "This user doesn't have permission to see sale material status or allocate stock."],
            'cards' => [],
            'summary' => 'denied: view sale status',
        ];
    }
}
