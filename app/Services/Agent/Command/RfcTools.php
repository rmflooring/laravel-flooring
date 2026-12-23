<?php

namespace App\Services\Agent\Command;

use App\Models\AgentChat;
use App\Models\CustomerReturn;
use App\Models\CustomerReturnItem;
use App\Models\Opportunity;
use App\Models\PickTicketItem;
use App\Models\Sale;
use App\Models\User;
use App\Services\Agent\AgentToolValidationException;
use App\Services\CustomerReturnService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Agent tools for returns from the customer (RFCs): what's out at a job that can come back,
 * create an RFC, and receive it back into inventory (Agent page and email agent).
 *
 * Rules agreed with Richard (2026-12-23):
 *  - An RFC is made the way the New RFC form makes one: a Draft, linked to the pick ticket the
 *    material went out on (one RFC per pick ticket), lines copied from the pick ticket lines.
 *  - A line can't return more than is still out: delivered − returned − already on a draft RFC.
 *  - After creating, the agent asks whether to put it back into inventory. Yes runs the same
 *    Receive as the RFC page (CustomerReturnService::receive: stock goes up, pick ticket
 *    returned qty updated). No leaves it as a Draft to receive when the material arrives.
 *  - Damaged items are pointed out before that question.
 *  - A created RFC can be undone while it's still a Draft. Receiving isn't undone by the agent.
 */
class RfcTools
{
    private const CONDITIONS = ['good', 'damaged', 'partial'];

    public function __construct(
        private AgentActionService $actions,
        private InventoryTools $inventory,
        private CustomerReturnService $returns,
    ) {}

    // ── list_returnable_material ────────────────────────────────────────────

    public function listReturnable(User $user, array $in): array
    {
        if (! $this->allowed($user)) {
            return $this->denied();
        }

        $sales = $this->sales($in);
        $out = $sales->map(fn (Sale $sale) => [
            'sale_id' => $sale->id,
            'sale_number' => $sale->sale_number,
            'lines' => $this->returnable($sale)->map(fn ($l) => $this->lineOut($l))->values()->all(),
            'draft_rfcs' => CustomerReturn::where('sale_id', $sale->id)->where('status', 'draft')->pluck('rfc_number')->all(),
        ])->values()->all();

        return [
            'result' => ['sales' => $out, 'note' => collect($out)->every(fn ($s) => empty($s['lines']))
                ? 'Nothing is out at the job to return (no delivered pick ticket lines still at the site).' : null],
            'cards' => [],
            'summary' => 'list_returnable_material: ' . $sales->count() . ' sale(s), '
                . collect($out)->sum(fn ($s) => count($s['lines'])) . ' line(s) returnable',
        ];
    }

    // ── create_rfc ──────────────────────────────────────────────────────────

    public function create(User $user, ?AgentChat $chat, array $in): array
    {
        if (! $this->allowed($user)) {
            return $this->denied();
        }

        $sale = $this->inventory->sale($in)
            ?? throw new AgentToolValidationException('Give the sale_number of the sale the material is coming back from.');

        $requested = collect($in['items'] ?? []);
        if ($requested->isEmpty()) {
            throw new AgentToolValidationException('Say which lines are coming back and how much (pick_ticket_item_id from list_returnable_material).');
        }

        $returnable = $this->returnable($sale)->keyBy(fn ($l) => $l['pt_item']->id);
        $lines = [];
        $problems = [];
        foreach ($requested as $r) {
            $id = (int) ($r['pick_ticket_item_id'] ?? 0);
            $line = $returnable->get($id);
            $qty = round((float) ($r['quantity'] ?? 0), 2);
            $condition = strtolower(trim((string) ($r['condition'] ?? 'good'))) ?: 'good';

            if (! $line) {
                $problems[] = PickTicketItem::whereKey($id)->whereHas('pickTicket', fn ($q) => $q->where('sale_id', $sale->id))->exists()
                    ? "Line {$id} has nothing still out at the job to return."
                    : "Line {$id} isn't a pick ticket line on sale {$sale->sale_number}.";
                continue;
            }
            if (isset($lines[$id])) {
                $problems[] = "Line {$id} is listed twice; give it once with the total.";
                continue;
            }
            if ($qty <= 0) {
                $problems[] = "\"{$line['pt_item']->item_name}\" needs a quantity above 0.";
            } elseif ($qty > $line['can_return'] + 0.001) {
                $problems[] = "\"{$line['pt_item']->item_name}\": only {$line['can_return']} {$line['pt_item']->unit} is still out at the job, not {$qty}.";
            }
            if (! in_array($condition, self::CONDITIONS, true)) {
                $problems[] = "Condition must be good, damaged or partial (got \"{$condition}\").";
            }
            $lines[$id] = [...$line, 'qty' => $qty, 'condition' => $condition, 'notes' => trim((string) ($r['notes'] ?? '')) ?: null];
        }
        if ($problems) {
            throw new AgentToolValidationException(implode(' ', $problems));
        }

        $reason = trim((string) ($in['reason'] ?? '')) ?: null;
        $notes = trim((string) ($in['notes'] ?? '')) ?: null;

        // One RFC per pick ticket, like the form
        $rfcs = DB::transaction(function () use ($lines, $sale, $reason, $notes) {
            return collect($lines)->groupBy(fn ($l) => $l['pt_item']->pick_ticket_id)->map(function ($group, $ptId) use ($sale, $reason, $notes) {
                $rfc = CustomerReturn::create([
                    'pick_ticket_id' => $ptId,
                    'sale_id' => $sale->id,
                    'status' => 'draft',
                    'reason' => $reason,
                    'notes' => $notes,
                ]);
                foreach ($group as $l) {
                    $rfc->items()->create([
                        'pick_ticket_item_id' => $l['pt_item']->id,
                        'sale_item_id' => $l['pt_item']->sale_item_id,
                        'item_name' => $l['pt_item']->item_name,
                        'unit' => $l['pt_item']->unit ?? '',
                        'quantity_returned' => $l['qty'],
                        'condition' => $l['condition'],
                        'notes' => $l['notes'],
                    ]);
                }

                return $rfc->load('items');
            })->values();
        });

        $cards = [];
        $created = [];
        foreach ($rfcs as $rfc) {
            $action = $this->actions->record($chat, $user, 'create_rfc', 'customer_return', $rfc->id, null, [
                'status' => 'draft',
            ]);
            $cards[] = $this->card($rfc, $action);
            $created[] = [
                'rfc_number' => $rfc->rfc_number,
                'action_id' => $action->id,
                'lines' => $rfc->items->map(fn ($i) => array_filter([
                    'material' => $i->item_name,
                    'quantity' => (float) $i->quantity_returned,
                    'unit' => $i->unit,
                    'condition' => $i->condition,
                ]))->values()->all(),
            ];
        }

        $damaged = collect($lines)->whereIn('condition', ['damaged', 'partial'])
            ->map(fn ($l) => "{$l['qty']} {$l['pt_item']->unit} {$l['pt_item']->item_name} ({$l['condition']})")->values()->all();

        return [
            'result' => [
                'created' => true,
                'sale_number' => $sale->sale_number,
                'rfcs' => $created,
                'damaged_items' => $damaged ?: null,
                'next' => 'The RFC is a Draft; nothing is back in inventory yet. Ask the user whether to put it back into '
                    . 'inventory now' . ($damaged ? ', pointing out the damaged items first' : '') . '. If yes, call '
                    . 'receive_rfc. If no, it stays a Draft for the warehouse to receive when the material arrives.',
            ],
            'cards' => $cards,
            'summary' => 'create_rfc(sale ' . $sale->sale_number . '): ' . $rfcs->pluck('rfc_number')->implode(', '),
        ];
    }

    // ── receive_rfc ─────────────────────────────────────────────────────────

    public function receive(User $user, ?AgentChat $chat, array $in): array
    {
        if (! $this->allowed($user)) {
            return $this->denied();
        }

        $rfc = $this->rfc($in);
        if ($rfc->status !== 'draft') {
            throw new AgentToolValidationException("RFC {$rfc->rfc_number} has already been received"
                . ($rfc->received_date ? ' on ' . $rfc->received_date->format('M j, Y') : '') . '.');
        }

        $receivedBy = trim((string) ($in['received_by'] ?? '')) ?: $user->name;
        $this->returns->receive($rfc, $receivedBy, null);
        $rfc->refresh()->load('items');

        $action = $this->actions->record($chat, $user, 'receive_rfc', 'customer_return', $rfc->id, ['status' => 'draft'], ['status' => 'received']);

        return [
            'result' => [
                'updated' => true,
                'rfc_number' => $rfc->rfc_number,
                'received' => $rfc->items->map(fn ($i) => array_filter([
                    'material' => $i->item_name,
                    'quantity' => (float) $i->quantity_returned,
                    'unit' => $i->unit,
                    'condition' => $i->condition,
                ]))->values()->all(),
                'message' => 'Received: the material is back in inventory and the pick ticket shows it returned. '
                    . 'This can\'t be undone from the agent.',
            ],
            'cards' => [$this->card($rfc, $action)],
            'summary' => "receive_rfc({$rfc->rfc_number}): back in inventory",
        ];
    }

    // ── helpers ─────────────────────────────────────────────────────────────

    /**
     * Delivered pick ticket lines on the sale with something still out at the job.
     *
     * @return Collection<int, array{pt_item: PickTicketItem, pt_number: string, delivered: float, returned: float, on_draft: float, can_return: float}>
     */
    private function returnable(Sale $sale): Collection
    {
        $items = PickTicketItem::with(['pickTicket', 'saleItem.room'])
            ->whereHas('pickTicket', fn ($q) => $q->where('sale_id', $sale->id)->where('status', '<>', 'cancelled'))
            ->where('delivered_qty', '>', 0)
            ->orderBy('pick_ticket_id')->orderBy('sort_order')
            ->get();

        $onDraft = CustomerReturnItem::whereIn('pick_ticket_item_id', $items->pluck('id'))
            ->whereHas('customerReturn', fn ($q) => $q->where('status', 'draft'))
            ->selectRaw('pick_ticket_item_id, SUM(quantity_returned) as qty')
            ->groupBy('pick_ticket_item_id')
            ->pluck('qty', 'pick_ticket_item_id');

        return $items->map(function (PickTicketItem $i) use ($onDraft) {
            $delivered = (float) $i->delivered_qty;
            $returned = (float) $i->returned_qty;
            $draft = (float) ($onDraft[$i->id] ?? 0);

            return [
                'pt_item' => $i,
                'pt_number' => $i->pickTicket->pt_number,
                'room' => $i->saleItem?->room?->room_name,
                'delivered' => $delivered,
                'returned' => $returned,
                'on_draft' => $draft,
                'can_return' => round(max(0, $delivered - $returned - $draft), 2),
            ];
        })->filter(fn ($l) => $l['can_return'] > 0.001)->values();
    }

    private function lineOut(array $l): array
    {
        return array_filter([
            'pick_ticket_item_id' => $l['pt_item']->id,
            'pick_ticket' => $l['pt_number'],
            'material' => $l['pt_item']->item_name,
            'room' => $l['room'],
            'unit' => $l['pt_item']->unit,
            'delivered' => $l['delivered'],
            'already_returned' => $l['returned'] ?: null,
            'on_draft_rfc' => $l['on_draft'] ?: null,
            'can_return' => $l['can_return'],
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function card(CustomerReturn $rfc, \App\Models\AgentAction $action): array
    {
        $rfc->loadMissing('items', 'sale');
        $count = $rfc->items->count();

        return [
            'type' => 'rfc',
            'id' => $rfc->id,
            'title' => "RFC {$rfc->rfc_number}",
            'badge' => $rfc->status_label,
            'lines' => array_values(array_filter([
                $rfc->sale ? "Sale {$rfc->sale->sale_number}" . ($rfc->sale->customer_name ? " · {$rfc->sale->customer_name}" : '') : null,
                $count . ' ' . ($count === 1 ? 'line' : 'lines') . ': ' . $rfc->items->map(fn ($i) => (float) $i->quantity_returned . " {$i->unit} {$i->item_name}"
                    . ($i->condition && $i->condition !== 'good' ? " ({$i->condition})" : ''))->implode('; '),
                $rfc->status === 'draft' ? 'Not back in inventory yet' : 'Back in inventory',
            ])),
            'url' => route('pages.inventory.rfc.show', $rfc),
            'action' => ['id' => $action->id, 'label' => $action->label(), 'undone' => false],
        ];
    }

    /** The RFC by number (e.g. RFC-3-110) or id. */
    public function rfc(array $in): CustomerReturn
    {
        $number = trim((string) ($in['rfc_number'] ?? ''));
        if ($number !== '') {
            // RFC numbers look like RFC-21-72 (sequence-sale). Accept "21-72" or "rfc 21-72" too.
            $core = ltrim(preg_replace('/^rfc[-\s#]*/i', '', $number), '#');
            $rfc = CustomerReturn::where('rfc_number', $number)->first()
                ?? CustomerReturn::where('rfc_number', 'RFC-' . $core)->first();
            if (! $rfc) {
                $matches = CustomerReturn::where('rfc_number', 'like', 'RFC-' . $core . '-%')->get();
                if ($matches->count() > 1) {
                    throw new AgentToolValidationException("Several RFCs start with RFC-{$core}: " . $matches->pluck('rfc_number')->implode(', ') . '. Ask which one.');
                }
                $rfc = $matches->first();
            }

            return $rfc ?? throw new AgentToolValidationException("There is no RFC {$number}.");
        }
        if (! empty($in['rfc_id'])) {
            return CustomerReturn::find((int) $in['rfc_id'])
                ?? throw new AgentToolValidationException("There is no RFC with id {$in['rfc_id']}.");
        }

        throw new AgentToolValidationException('Give the rfc_number.');
    }

    private function sales(array $in): Collection
    {
        if ($sale = $this->inventory->sale($in)) {
            return collect([$sale]);
        }

        $opp = Opportunity::find((int) ($in['opportunity_id'] ?? 0));
        if (! $opp) {
            throw new AgentToolValidationException('Give the sale_number or the opportunity_id.');
        }
        $sales = Sale::where('opportunity_id', $opp->id)->whereNotIn('status', ['cancelled'])->orderBy('id')->get();
        if ($sales->isEmpty()) {
            throw new AgentToolValidationException("Opportunity #{$opp->id} has no sale.");
        }

        return $sales;
    }

    private function allowed(User $user): bool
    {
        return $user->hasRole('admin') || $user->can('create rfcs');
    }

    private function denied(): array
    {
        return [
            'result' => ['authorized' => false, 'message' => "This user doesn't have permission to create RFCs."],
            'cards' => [],
            'summary' => 'denied: create rfcs',
        ];
    }
}
