<?php

namespace App\Services\Agent\Command;

use App\Http\Controllers\Pages\PurchaseOrderController;
use App\Models\AgentChat;
use App\Models\Opportunity;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Agent\AgentToolValidationException;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Agent page tools for ordering material: list what's still to order on a sale, and
 * create a purchase order for one vendor.
 *
 * The PO is made the way the New PO form makes one (same checks, item names, costs,
 * delivery address and pickup calendar event), and is left Pending: the agent never
 * sends it to the vendor. Someone opens it, checks it and sends it from Floor Manager.
 * Combining the same material across rooms and full-box rounding stay on the form.
 */
class PurchaseOrderTools
{
    private const FULFILLMENT = ['delivery_site', 'delivery_warehouse', 'delivery_custom', 'pickup'];

    public function __construct(
        private AgentActionService $actions,
    ) {}

    private function po(): PurchaseOrderController
    {
        return app(PurchaseOrderController::class);
    }

    // ── list_materials_to_order ─────────────────────────────────────────────

    public function listMaterials(User $user, array $in): array
    {
        if (! $this->allowed($user, 'create purchase orders')) {
            return $this->denied('create purchase orders');
        }

        $sales = $this->sales($in);
        $vendors = $this->po()->orderableVendors();

        $out = $sales->map(function (Sale $sale) use ($vendors) {
            $lines = $this->remainingLines($sale, $vendors);

            return array_filter([
                'sale_id' => $sale->id,
                'sale_number' => $sale->sale_number,
                'status' => $sale->status,
                'can_order' => $this->blockReason($sale) === null,
                'why_not' => $this->blockReason($sale),
                'lines_to_order' => $lines->map(fn ($l) => array_filter([
                    'sale_item_id' => $l['item']->id,
                    'room' => $l['room'],
                    'material' => $l['name'],
                    'still_to_order' => $l['remaining'],
                    'unit' => $l['item']->unit,
                    'usual_vendor' => $l['vendor']?->company_name,
                    'usual_vendor_id' => $l['vendor']?->id,
                ], fn ($v) => $v !== null && $v !== ''))->values()->all(),
                'fully_ordered' => $lines->isEmpty() ? true : null,
            ], fn ($v) => $v !== null);
        })->values()->all();

        $count = collect($out)->sum(fn ($s) => count($s['lines_to_order']));

        return [
            'result' => ['sales' => $out],
            'cards' => [],
            'summary' => 'list_materials_to_order: ' . $sales->count() . " sale(s), {$count} line(s) to order",
        ];
    }

    // ── create_purchase_order ───────────────────────────────────────────────

    public function createPurchaseOrder(User $user, ?AgentChat $chat, array $in): array
    {
        if (! $this->allowed($user, 'create purchase orders')) {
            return $this->denied('create purchase orders');
        }

        $sale = Sale::find((int) ($in['sale_id'] ?? 0));
        if (! $sale) {
            throw new AgentToolValidationException("There is no sale #{$in['sale_id']}.");
        }
        if ($reason = $this->blockReason($sale)) {
            throw new AgentToolValidationException($reason);
        }

        $vendors = $this->po()->orderableVendors();
        $vendor = $this->vendor($in['vendor'] ?? null, $vendors);

        $method = (string) ($in['fulfillment_method'] ?? '');
        if (! in_array($method, self::FULFILLMENT, true)) {
            throw new AgentToolValidationException('Ask whether the material is delivered to the job site, delivered to the warehouse, '
                . 'delivered somewhere else, or picked up.');
        }
        $custom = trim((string) ($in['delivery_address'] ?? '')) ?: null;
        if ($method === 'delivery_custom' && ! $custom) {
            throw new AgentToolValidationException('Ask for the delivery address.');
        }
        if ($method === 'delivery_site' && ! $sale->job_address) {
            throw new AgentToolValidationException("Sale {$sale->sale_number} has no job address, so ask where it should be delivered.");
        }

        $expected = $this->date($in['expected_delivery_date'] ?? null);
        $pickupAt = null;
        if ($method === 'pickup' && ! empty($in['pickup_date'])) {
            $day = $this->date($in['pickup_date']);
            $time = trim((string) ($in['pickup_time'] ?? ''));
            if ($time !== '') {
                try {
                    $pickupAt = Carbon::parse("{$day} {$time}");
                } catch (\Exception) {
                    throw new AgentToolValidationException("\"{$time}\" isn't a time I can read.");
                }
            }
        }

        // Which lines, and how much of each
        $remaining = $this->remainingLines($sale, $vendors)->keyBy(fn ($l) => $l['item']->id);
        $requested = collect($in['items'] ?? []);
        if ($requested->isEmpty()) {
            throw new AgentToolValidationException('Say which lines to order (sale_item_id from list_materials_to_order).');
        }

        $lines = [];
        $problems = [];
        foreach ($requested as $r) {
            $id = (int) ($r['sale_item_id'] ?? 0);
            $line = $remaining->get($id);
            if (! $line) {
                $problems[] = SaleItem::where('sale_id', $sale->id)->whereKey($id)->exists()
                    ? "Line {$id} is already fully ordered or isn't material."
                    : "Line {$id} isn't on sale {$sale->sale_number}.";
                continue;
            }
            $qty = isset($r['quantity']) && $r['quantity'] !== '' && $r['quantity'] !== null ? round((float) $r['quantity'], 2) : $line['remaining'];
            if ($qty <= 0) {
                $problems[] = "\"{$line['name']}\" needs a quantity above 0.";
            } elseif ($qty > $line['remaining'] + 0.001) {
                $problems[] = "\"{$line['name']}\" ({$line['room']}): only {$line['remaining']} {$line['item']->unit} is left to order, not {$qty}.";
            }
            $lines[$id] = [...$line, 'qty' => $qty];
        }
        if ($problems) {
            throw new AgentToolValidationException(implode(' ', $problems));
        }

        $address = $this->po()->resolveDeliveryAddress($method, $custom, $sale);
        $notes = trim((string) ($in['special_instructions'] ?? '')) ?: null;

        $po = DB::transaction(function () use ($sale, $vendor, $method, $address, $expected, $notes, $pickupAt, $lines, $user) {
            $po = PurchaseOrder::create([
                'sale_id' => $sale->id,
                'opportunity_id' => $sale->opportunity_id,
                'vendor_id' => $vendor->id,
                'status' => 'pending',
                'expected_delivery_date' => $expected,
                'fulfillment_method' => $method,
                'delivery_address' => $address,
                'special_instructions' => $notes,
                'pickup_at' => $pickupAt,
                'ordered_by' => $user->id,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            $sort = 0;
            foreach (collect($lines)->sortBy(fn ($l) => $l['item']->sort_order) as $line) {
                PurchaseOrderItem::create([
                    'purchase_order_id' => $po->id,
                    'sale_item_id' => $line['item']->id,
                    'item_name' => $line['name'],
                    'quantity' => $line['qty'],
                    'unit' => $line['item']->unit,
                    'po_notes' => $line['item']->po_notes ?: null,
                    'cost_price' => (float) $line['item']->cost_price,
                    'sort_order' => $sort++,
                ]);
            }

            return $po;
        });

        if ($po->pickup_at) {
            $this->po()->syncCalendarCreate($po);
        }
        $po->refresh()->load('items', 'vendor');

        $action = $this->actions->record($chat, $user, 'create_purchase_order', 'purchase_order', $po->id, null, [
            'status' => $po->status,
            'updated_at' => $po->getRawOriginal('updated_at'),
        ]);

        $headsUp = [];
        $otherVendor = collect($lines)->filter(fn ($l) => $l['vendor'] && $l['vendor']->id !== $vendor->id);
        foreach ($otherVendor as $l) {
            $headsUp[] = "\"{$l['name']}\" is usually ordered from {$l['vendor']->company_name}.";
        }
        foreach ($lines as $l) {
            $style = $l['item']->productStyle;
            if ($style?->use_box_qty && (float) $style->units_per > 0) {
                $boxes = $l['qty'] / (float) $style->units_per;
                if (abs($boxes - round($boxes)) > 0.001) {
                    $headsUp[] = "\"{$l['name']}\" ({$l['room']}): {$l['qty']} {$l['item']->unit} is " . round($boxes, 2)
                        . " boxes of {$style->units_per}; round it to full boxes on the PO if needed.";
                }
            }
        }
        if (! $vendor->email) {
            $headsUp[] = "{$vendor->company_name} has no email on file, so the PO can't be emailed from Floor Manager.";
        }
        if ($method === 'pickup' && ! $pickupAt) {
            $headsUp[] = 'No pickup day and time yet, so nothing went on the warehouse calendar.';
        }

        return [
            'result' => [
                'created' => true,
                'po_number' => $po->po_number,
                'status' => 'Pending (not sent to the vendor)',
                'vendor' => $vendor->company_name,
                'sale_number' => $sale->sale_number,
                'lines' => $po->items->map(fn ($i) => "{$i->item_name}: " . (float) $i->quantity . " {$i->unit}")->all(),
                'cost_total' => round($po->grand_total, 2),
                'fulfillment' => $po->fulfillment_label . ($address ? " ({$address})" : ''),
                'pickup_on_calendar' => $po->calendar_event_id ? true : null,
                'heads_up' => $headsUp,
                'action_id' => $action->id,
            ],
            'cards' => [$this->withAction($this->poCard($po, $sale), $action)],
            'summary' => "create_purchase_order(sale {$sale->sale_number}): PO {$po->po_number} to {$vendor->company_name}, "
                . $po->items->count() . ' line(s), cost ' . round($po->grand_total, 2),
        ];
    }

    // ── search_stock_catalog ────────────────────────────────────────────────

    /** Catalog products for a stock PO: the same search the stock PO form uses (with cost and box size). */
    public function searchStockCatalog(User $user, array $in): array
    {
        if (! $this->allowed($user, 'create purchase orders')) {
            return $this->denied('create purchase orders');
        }

        $q = trim((string) ($in['query'] ?? ''));
        if (mb_strlen($q) < 2) {
            throw new AgentToolValidationException('Give at least 2 characters to search for.');
        }

        $vendorId = 0;
        if (! empty($in['vendor'])) {
            $vendorId = $this->vendor($in['vendor'], $this->po()->orderableVendors())->id;
        }

        $rows = collect($this->po()->catalogSearch(new \Illuminate\Http\Request(['q' => $q, 'vendor_id' => $vendorId]))->getData(true));
        $vendors = Vendor::whereIn('id', $rows->pluck('vendor_id')->filter()->unique())->pluck('company_name', 'id');

        return [
            'result' => [
                'products' => $rows->map(fn ($r) => array_filter([
                    'product_style_id' => $r['product_style_id'],
                    'name' => $r['item_name'],
                    'unit' => $r['unit'] ?: null,
                    'cost_price' => $r['cost_price'],
                    'box_size' => $r['use_box_qty'] && $r['units_per'] > 0 ? $r['units_per'] : null,
                    'usual_vendor' => $vendors[$r['vendor_id']] ?? null,
                ], fn ($v) => $v !== null))->values()->all(),
                'note' => $rows->count() >= 25 ? 'Only the first 25 matches; search more specifically if the product isn\'t here.' : null,
            ],
            'cards' => [],
            'summary' => "search_stock_catalog(\"{$q}\"): " . $rows->count() . ' product(s)',
        ];
    }

    // ── create_stock_purchase_order ─────────────────────────────────────────

    /**
     * A purchase order for stock, not tied to a sale — what the "New stock PO" form makes
     * (PurchaseOrderController::storeStock): no sale or job, delivered to the warehouse, another
     * address, or picked up. Saved as Pending and never sent; received stock goes into inventory
     * unallocated. Catalog lines take the catalog name, unit and cost (unless the user gave a
     * cost); like the form, a box-sold product's quantity is only rounded to full boxes when the
     * user said so.
     */
    public function createStockPurchaseOrder(User $user, ?AgentChat $chat, array $in): array
    {
        if (! $this->allowed($user, 'create purchase orders')) {
            return $this->denied('create purchase orders');
        }

        $vendors = $this->po()->orderableVendors();
        $vendor = $this->vendor($in['vendor'] ?? null, $vendors);

        $method = (string) ($in['fulfillment_method'] ?? '');
        if (! in_array($method, ['delivery_warehouse', 'delivery_custom', 'pickup'], true)) {
            throw new AgentToolValidationException('Ask whether the stock is delivered to the warehouse, delivered somewhere else, or picked up.');
        }
        $custom = trim((string) ($in['delivery_address'] ?? '')) ?: null;
        if ($method === 'delivery_custom' && ! $custom) {
            throw new AgentToolValidationException('Ask for the delivery address.');
        }

        $expected = $this->date($in['expected_delivery_date'] ?? null);
        $pickupAt = null;
        if ($method === 'pickup' && ! empty($in['pickup_date'])) {
            $day = $this->date($in['pickup_date']);
            $time = trim((string) ($in['pickup_time'] ?? ''));
            if ($time !== '') {
                try {
                    $pickupAt = Carbon::parse("{$day} {$time}");
                } catch (\Exception) {
                    throw new AgentToolValidationException("\"{$time}\" isn't a time I can read.");
                }
            }
        }

        $requested = collect($in['items'] ?? []);
        if ($requested->isEmpty()) {
            throw new AgentToolValidationException('Say what to order (product_style_id from search_stock_catalog, or a name, unit and cost for something not in the catalog).');
        }

        $styles = \App\Models\ProductStyle::with('productLine.productType', 'productLine.unit')
            ->whereIn('id', $requested->pluck('product_style_id')->filter()->map(fn ($id) => (int) $id))
            ->get()->keyBy('id');

        $lines = [];
        $problems = [];
        $headsUp = [];
        foreach ($requested as $n => $r) {
            $qty = round((float) ($r['quantity'] ?? 0), 2);
            $givenCost = isset($r['cost_price']) && $r['cost_price'] !== '' && $r['cost_price'] !== null ? round((float) $r['cost_price'], 2) : null;
            $notes = trim((string) ($r['notes'] ?? '')) ?: null;
            $styleId = (int) ($r['product_style_id'] ?? 0);

            if ($styleId) {
                $style = $styles->get($styleId);
                if (! $style || $style->status !== 'active' || $style->productLine?->status !== 'active') {
                    $problems[] = "Product {$styleId} isn't an active catalog product.";
                    continue;
                }
                $line = $style->productLine;
                $name = implode(' — ', array_filter([$line->productType?->name, $line->manufacturer, $line->name, $style->name, $style->color]));
                $unit = $line->unit?->label ?? '';

                if ($qty > 0 && $style->use_box_qty && (float) $style->units_per > 0) {
                    $per = (float) $style->units_per;
                    $boxes = round($qty / $per, 6);
                    if (abs($boxes - round($boxes)) > 0.001) {
                        $up = round(ceil($boxes) * $per, 4);
                        $round = $r['round_to_boxes'] ?? null;
                        if ($round === null) {
                            $problems[] = "\"{$name}\" is sold in boxes of {$per} {$unit}: {$qty} is " . round($boxes, 2) . ' boxes. '
                                . 'Ask whether to round up to ' . ceil($boxes) . " boxes ({$up} {$unit}) or order exactly {$qty}, then pass round_to_boxes.";
                            continue;
                        }
                        if ($round) {
                            $qty = $up;
                        }
                    }
                }
                if ($line->vendor_id && $line->vendor_id !== $vendor->id && ($usual = $vendors->firstWhere('id', $line->vendor_id))) {
                    $headsUp[] = "\"{$name}\" is usually ordered from {$usual->company_name}.";
                }
                $cost = $givenCost ?? (float) $style->cost_price;
                if ($givenCost === null && $cost <= 0) {
                    $headsUp[] = "\"{$name}\" has no cost in the catalog, so it's on the PO at \$0.00; set the cost on the PO.";
                }
            } else {
                $name = trim((string) ($r['item_name'] ?? ''));
                $unit = trim((string) ($r['unit'] ?? ''));
                $cost = $givenCost;
                if ($name === '') {
                    $problems[] = 'Line ' . ($n + 1) . ' needs a catalog product_style_id, or a name for something not in the catalog.';
                    continue;
                }
                if ($cost === null) {
                    $problems[] = "\"{$name}\" isn't from the catalog, so ask for its cost.";
                    continue;
                }
                $styleId = null;
            }

            if ($qty <= 0) {
                $problems[] = "\"{$name}\" needs a quantity above 0.";
                continue;
            }

            $lines[] = ['style_id' => $styleId ?: null, 'name' => mb_substr($name, 0, 255), 'unit' => $unit, 'qty' => $qty, 'cost' => $cost, 'notes' => $notes];
        }
        if ($problems) {
            throw new AgentToolValidationException(implode(' ', $problems));
        }

        $address = $this->po()->resolveDeliveryAddress($method, $custom, null);
        $notes = trim((string) ($in['special_instructions'] ?? '')) ?: null;

        $po = DB::transaction(function () use ($vendor, $method, $address, $expected, $notes, $pickupAt, $lines, $user) {
            $po = PurchaseOrder::create([
                'sale_id' => null,
                'opportunity_id' => null,
                'vendor_id' => $vendor->id,
                'status' => 'pending',
                'expected_delivery_date' => $expected,
                'fulfillment_method' => $method,
                'delivery_address' => $address,
                'special_instructions' => $notes,
                'pickup_at' => $pickupAt,
                'ordered_by' => $user->id,
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            foreach ($lines as $i => $line) {
                PurchaseOrderItem::create([
                    'purchase_order_id' => $po->id,
                    'sale_item_id' => null,
                    'product_style_id' => $line['style_id'],
                    'item_name' => $line['name'],
                    'quantity' => $line['qty'],
                    'unit' => $line['unit'] ?: null,
                    'cost_price' => $line['cost'],
                    'po_notes' => $line['notes'],
                    'sort_order' => $i,
                ]);
            }

            return $po;
        });

        if ($po->pickup_at) {
            $this->po()->syncCalendarCreate($po);
        }
        $po->refresh()->load('items', 'vendor');

        // Same action type as a sale PO, so undo uses the same checks (still pending, not sent/received/billed)
        $action = $this->actions->record($chat, $user, 'create_purchase_order', 'purchase_order', $po->id, null, [
            'status' => $po->status,
            'updated_at' => $po->getRawOriginal('updated_at'),
        ]);

        if (! $vendor->email) {
            $headsUp[] = "{$vendor->company_name} has no email on file, so the PO can't be emailed from Floor Manager.";
        }
        if ($method === 'pickup' && ! $pickupAt) {
            $headsUp[] = 'No pickup day and time yet, so nothing went on the warehouse calendar.';
        }

        return [
            'result' => [
                'created' => true,
                'po_number' => $po->po_number,
                'status' => 'Pending (not sent to the vendor)',
                'for' => 'Stock (not tied to a sale); received stock goes into inventory unallocated',
                'vendor' => $vendor->company_name,
                'lines' => $po->items->map(fn ($i) => "{$i->item_name}: " . (float) $i->quantity . " {$i->unit} at \$" . number_format((float) $i->cost_price, 2))->all(),
                'cost_total' => round($po->grand_total, 2),
                'fulfillment' => $po->fulfillment_label . ($address ? " ({$address})" : ''),
                'pickup_on_calendar' => $po->calendar_event_id ? true : null,
                'heads_up' => array_values(array_unique($headsUp)),
                'action_id' => $action->id,
            ],
            'cards' => [$this->withAction($this->poCard($po), $action)],
            'summary' => "create_stock_purchase_order: PO {$po->po_number} to {$vendor->company_name}, "
                . $po->items->count() . ' line(s), cost ' . round($po->grand_total, 2),
        ];
    }

    public function poCard(PurchaseOrder $po, ?Sale $sale = null): array
    {
        $sale ??= $po->sale;
        $po->loadMissing('items', 'vendor');

        return [
            'type' => 'purchase_order',
            'id' => $po->id,
            'title' => "PO {$po->po_number} · " . ($po->vendor?->company_name ?? 'Vendor'),
            'badge' => $po->status_label,
            'lines' => array_values(array_filter([
                $sale ? "Sale {$sale->sale_number}" . ($sale->customer_name ? " · {$sale->customer_name}" : '') : 'Stock (not tied to a sale)',
                $po->items->count() . ' ' . ($po->items->count() === 1 ? 'line' : 'lines') . ', cost $' . number_format($po->grand_total, 2),
                $po->fulfillment_label . ($po->pickup_at ? ' ' . $po->pickup_at->format('D M j, g:i A') : '')
                    . ($po->expected_delivery_date ? ' · expected ' . $po->expected_delivery_date->format('D M j') : ''),
            ])),
            'url' => route('pages.purchase-orders.show', $po),
        ];
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    /** Sales to look at: one by id, or a job's sales. */
    private function sales(array $in): Collection
    {
        if (! empty($in['sale_id'])) {
            $sale = Sale::find((int) $in['sale_id']);
            if (! $sale) {
                throw new AgentToolValidationException("There is no sale #{$in['sale_id']}.");
            }

            return collect([$sale]);
        }

        $opp = Opportunity::find((int) ($in['opportunity_id'] ?? 0));
        if (! $opp) {
            throw new AgentToolValidationException('Give the sale_id or the opportunity_id.');
        }
        $sales = Sale::where('opportunity_id', $opp->id)->whereNotIn('status', ['cancelled'])->orderBy('id')->get();
        if ($sales->isEmpty()) {
            throw new AgentToolValidationException("Opportunity #{$opp->id} has no sale yet, so there's nothing to order.");
        }

        return $sales;
    }

    private function blockReason(Sale $sale): ?string
    {
        if ($sale->hasActiveChangeOrder()) {
            return "Sale {$sale->sale_number} has a change order in progress. POs can't be made until it's approved or cancelled.";
        }
        if (! $sale->isApprovedForWork()) {
            return "Sale {$sale->sale_number} isn't approved (it's " . str_replace('_', ' ', (string) $sale->status) . '), so material can\'t be ordered yet.';
        }

        return null;
    }

    /**
     * Material lines with something left to order, in room order.
     *
     * @return Collection<int, array{item: SaleItem, room: string, name: string, remaining: float, vendor: ?Vendor}>
     */
    private function remainingLines(Sale $sale, Collection $vendors): Collection
    {
        $ordered = $this->po()->orderedQtys($sale->id);
        $byId = $vendors->keyBy('id');

        $sale->load([
            'rooms' => fn ($q) => $q->orderBy('sort_order'),
            'rooms.items' => fn ($q) => $q->where('item_type', 'material')->where('is_removed', false)->orderBy('sort_order'),
            'rooms.items.productLine',
            'rooms.items.productStyle',
        ]);

        $out = collect();
        foreach ($sale->rooms as $room) {
            foreach ($room->items as $item) {
                $effective = $item->order_qty !== null ? (float) $item->order_qty : (float) $item->quantity;
                $remaining = round(max(0, $effective - ($ordered[$item->id] ?? 0)), 2);
                if ($remaining <= 0.001) {
                    continue;
                }
                $vendorId = $this->po()->suggestedVendorId($item, $vendors);
                $out->push([
                    'item' => $item,
                    'room' => $room->room_name ?: 'Unnamed Room',
                    'name' => $this->po()->buildItemName($item),
                    'remaining' => $remaining,
                    'vendor' => $vendorId ? $byId->get($vendorId) : null,
                ]);
            }
        }

        return $out;
    }

    private function vendor($given, Collection $vendors): Vendor
    {
        if (is_numeric($given)) {
            $v = $vendors->firstWhere('id', (int) $given);
            if ($v) {
                return $v;
            }
            throw new AgentToolValidationException("Vendor #{$given} isn't an active supplier.");
        }

        $name = trim((string) $given);
        if ($name === '') {
            throw new AgentToolValidationException('Say which vendor to order from.');
        }

        $exact = $vendors->filter(fn ($v) => strcasecmp(trim($v->company_name), $name) === 0);
        $matches = $exact->isNotEmpty() ? $exact : $vendors->filter(fn ($v) => stripos($v->company_name, $name) !== false);

        if ($matches->count() === 1) {
            return $matches->first();
        }
        if ($matches->isEmpty()) {
            throw new AgentToolValidationException("No active supplier matches \"{$name}\". Ask which supplier they mean.");
        }

        throw new AgentToolValidationException("Several suppliers match \"{$name}\": "
            . $matches->take(6)->map(fn ($v) => "{$v->company_name} (#{$v->id})")->implode(', ') . '. Ask which one.');
    }

    private function date($value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        try {
            return Carbon::parse($value)->toDateString();
        } catch (\Exception) {
            throw new AgentToolValidationException("\"{$value}\" isn't a date I can read.");
        }
    }

    private function withAction(array $card, \App\Models\AgentAction $action): array
    {
        $card['action'] = ['id' => $action->id, 'label' => $action->label(), 'undone' => false];

        return $card;
    }

    private function allowed(User $user, string $permission): bool
    {
        return $user->hasRole('admin') || $user->can($permission);
    }

    private function denied(string $what): array
    {
        return [
            'result' => ['authorized' => false, 'message' => "This user doesn't have permission to {$what}."],
            'cards' => [],
            'summary' => "denied: {$what}",
        ];
    }
}
