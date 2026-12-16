<?php

namespace App\Services\Agent\Command;

use App\Models\AgentChat;
use App\Models\Condition;
use App\Models\Estimate;
use App\Models\EstimateItem;
use App\Models\EstimateRoom;
use App\Models\Opportunity;
use App\Models\ProductStyle;
use App\Models\Setting;
use App\Models\User;
use App\Services\Agent\AgentToolValidationException;
use App\Services\EstimateNumberService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Agent page tools for starting an estimate: search the catalog, and create a Draft
 * estimate on a job with the rooms and lines the user asked for (agreed scope: only
 * what's asked; no labour, waste or freight added on the agent's own).
 *
 * The draft is filled in the way the estimate form fills a new one from a job (customer,
 * job site, address, PM, salespeople, default tax group and conditions), lines are priced
 * from the catalog the way the form prices them, and totals and tax are worked out the
 * way the form's script does (GST on everything, PST on materials only), so it opens in
 * the normal editor looking like one a person made.
 */
class EstimateTools
{
    private const SEARCH_LIMIT = 10;

    public function __construct(
        private LookupTools $lookups,
        private AgentActionService $actions,
    ) {}

    // ── search_estimate_catalog ──────────────────────────────────────────────

    public function searchCatalog(User $user, array $in): array
    {
        if (! $this->allowed($user, 'create estimates')) {
            return $this->denied('create estimates');
        }

        $kind = $in['kind'] ?? 'material';
        $query = trim((string) ($in['query'] ?? ''));

        $results = match ($kind) {
            'material' => $this->searchMaterials($query),
            'labour' => $this->searchLabour($query),
            'freight' => $this->searchFreight($query),
            default => throw new AgentToolValidationException('kind must be material, labour or freight.'),
        };

        return [
            'result' => ['kind' => $kind, 'count' => count($results), 'matches' => $results,
                'note' => count($results) >= self::SEARCH_LIMIT ? 'Showing the best ' . self::SEARCH_LIMIT . ' matches; a more specific search narrows it.' : null],
            'cards' => [],
            'summary' => "search_estimate_catalog({$kind}, \"{$query}\"): " . count($results) . ' match(es)',
        ];
    }

    private function searchMaterials(string $query): array
    {
        $tokens = $this->tokens($query);
        if (! $tokens) {
            throw new AgentToolValidationException('Say what to look for, e.g. a manufacturer, product line or colour.');
        }

        $styles = ProductStyle::query()
            ->where('product_styles.status', 'active')
            ->whereHas('productLine', fn ($l) => $l->where('status', 'active'))
            ->where(function ($q) use ($tokens) {
                foreach ($tokens as $t) {
                    $q->orWhere('product_styles.name', 'like', "%{$t}%")
                        ->orWhere('product_styles.sku', 'like', "%{$t}%")
                        ->orWhere('product_styles.color', 'like', "%{$t}%")
                        ->orWhere('product_styles.style_number', 'like', "%{$t}%")
                        ->orWhereHas('productLine', fn ($l) => $l->where('name', 'like', "%{$t}%")
                            ->orWhere('manufacturer', 'like', "%{$t}%")
                            ->orWhere('collection', 'like', "%{$t}%")
                            ->orWhereHas('productType', fn ($pt) => $pt->where('name', 'like', "%{$t}%")));
                }
            })
            ->with('productLine.productType.soldByUnit')
            ->limit(400)
            ->get();

        return $styles
            ->map(function (ProductStyle $s) use ($tokens) {
                $line = $s->productLine;
                $hay = mb_strtolower(implode(' ', [$s->name, $s->sku, $s->color, $s->style_number, $line?->name, $line?->manufacturer, $line?->collection, $line?->productType?->name]));
                $score = collect($tokens)->filter(fn ($t) => str_contains($hay, mb_strtolower($t)))->count();

                return [$score, $s];
            })
            ->sortByDesc(fn ($pair) => $pair[0])
            ->take(self::SEARCH_LIMIT)
            ->map(fn ($pair) => $this->materialPayload($pair[1]))
            ->values()
            ->all();
    }

    private function materialPayload(ProductStyle $s): array
    {
        $line = $s->productLine;

        return array_filter([
            'product_style_id' => $s->id,
            'product_type' => $line?->productType?->name,
            'manufacturer' => $line?->manufacturer,
            'product_line' => $line?->name,
            'style_color' => $s->name,
            'unit' => $this->materialUnit($s),
            'sell_price' => $this->materialPrice($s),
            'box_size' => $s->use_box_qty && (float) $s->units_per > 0 ? (float) $s->units_per : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    private function searchLabour(string $query): array
    {
        $tokens = $this->tokens($query);

        $rows = DB::table('labour_items as li')
            ->join('labour_types as lt', 'lt.id', '=', 'li.labour_type_id')
            ->leftJoin('unit_measures as um', 'um.id', '=', 'li.unit_measure_id')
            ->where('li.status', 'Active')
            ->whereNull('li.deleted_at')
            ->when($tokens, fn ($q) => $q->where(function ($w) use ($tokens) {
                foreach ($tokens as $t) {
                    $w->orWhere('li.description', 'like', "%{$t}%")->orWhere('lt.name', 'like', "%{$t}%");
                }
            }))
            ->select('li.id', 'li.description', 'li.sell', 'lt.name as labour_type', 'um.code as unit')
            ->limit(300)
            ->get();

        return $rows
            ->sortByDesc(fn ($r) => collect($tokens)->filter(fn ($t) => str_contains(mb_strtolower($r->description . ' ' . $r->labour_type), mb_strtolower($t)))->count())
            ->take(self::SEARCH_LIMIT)
            ->map(fn ($r) => [
                'labour_item_id' => $r->id,
                'labour_type' => $r->labour_type,
                'description' => $r->description,
                'unit' => $r->unit,
                'sell_price' => (float) $r->sell,
            ])
            ->values()
            ->all();
    }

    private function searchFreight(string $query): array
    {
        $tokens = $this->tokens($query);

        return DB::table('freight_items')
            ->when($tokens, fn ($q) => $q->where(function ($w) use ($tokens) {
                foreach ($tokens as $t) {
                    $w->orWhere('description', 'like', "%{$t}%");
                }
            }))
            ->orderBy('description')
            ->limit(self::SEARCH_LIMIT)
            ->get(['id', 'description', 'sell_price'])
            ->map(fn ($r) => ['freight_item_id' => $r->id, 'description' => $r->description, 'sell_price' => (float) $r->sell_price])
            ->all();
    }

    // ── create_estimate ──────────────────────────────────────────────────────

    public function createEstimate(User $user, ?AgentChat $chat, array $in): array
    {
        if (! $this->allowed($user, 'create estimates')) {
            return $this->denied('create estimates');
        }

        $opp = Opportunity::with(['parentCustomer', 'jobSiteCustomer', 'projectManager', 'estimates'])->find((int) ($in['opportunity_id'] ?? 0));
        if (! $opp) {
            throw new AgentToolValidationException("There is no opportunity #{$in['opportunity_id']}.");
        }

        // A draft already on the job is usually the one to finish, not a reason for another
        $drafts = $opp->estimates->where('status', 'draft');
        if ($drafts->isNotEmpty() && empty($in['confirmed_new'])) {
            return [
                'result' => [
                    'created' => false,
                    'held' => 'This job already has a draft estimate. Ask whether to start another one anyway (then call again with confirmed_new = true).',
                    'existing_drafts' => $drafts->map(fn ($e) => ['estimate_number' => $e->estimate_number, 'total' => (float) $e->grand_total, 'created' => $e->created_at?->toDateString()])->values()->all(),
                ],
                'cards' => $drafts->map(fn ($e) => $this->estimateCard($e, $opp))->values()->all(),
                'summary' => "create_estimate(#{$opp->id}): held, {$drafts->count()} draft(s) already",
            ];
        }

        $rooms = $this->buildRooms($in['rooms'] ?? []);
        $headsUp = collect($rooms)->pluck('heads_up')->flatten()->filter()->values()->all();

        $taxGroupId = DB::table('default_tax')->orderByDesc('id')->value('tax_rate_group_id');
        $taxes = $taxGroupId ? $this->groupTaxes((int) $taxGroupId) : collect();
        $conditionId = (int) Setting::get('default_estimate_condition_id', 0) ?: null;
        $condition = $conditionId ? Condition::find($conditionId) : null;

        $estimate = DB::transaction(function () use ($opp, $rooms, $taxGroupId, $taxes, $condition, $user, $in) {
            $site = $opp->jobSiteCustomer;
            $estimate = Estimate::create([
                'estimate_number' => app(EstimateNumberService::class)->next(),
                'revision_no' => 0,
                'opportunity_id' => $opp->id,
                'status' => 'draft',
                'customer_name' => $opp->parentCustomer?->company_name ?: $opp->parentCustomer?->name,
                'homeowner_name' => $site?->name ?: $site?->company_name,
                'homeowner_phone' => $site?->phone,
                'homeowner_mobile' => $site?->mobile,
                'homeowner_email' => $site?->email,
                'job_no' => $opp->job_no,
                'job_address' => $this->jobAddress($site),
                'pm_name' => $opp->projectManager?->name,
                'salesperson_1_employee_id' => $this->employeeId($opp->sales_person_1),
                'salesperson_2_employee_id' => $this->employeeId($opp->sales_person_2),
                'notes' => trim((string) ($in['notes'] ?? '')) ?: null,
                'condition_id' => $condition?->id,
                'condition_body' => $condition?->body,
                'tax_group_id' => $taxGroupId,
                'tax_rate_percent' => (float) $taxes->sum('rate'),
                'created_by' => $user->id,
                'updated_by' => $user->id,
            ]);

            $totals = ['material' => 0.0, 'labour' => 0.0, 'freight' => 0.0];
            foreach ($rooms as $r => $room) {
                $sub = ['material' => 0.0, 'labour' => 0.0, 'freight' => 0.0];
                $roomModel = EstimateRoom::create(['estimate_id' => $estimate->id, 'room_name' => $room['name'], 'sort_order' => $r]);

                $order = ['material' => 0, 'labour' => 0, 'freight' => 0];
                foreach ($room['lines'] as $line) {
                    $type = $line['item_type'];
                    EstimateItem::create([...$line, 'estimate_id' => $estimate->id, 'estimate_room_id' => $roomModel->id, 'sort_order' => $order[$type]++]);
                    $sub[$type] += $line['line_total'];
                }

                $roomModel->update([
                    'subtotal_materials' => round($sub['material'], 2),
                    'subtotal_labour' => round($sub['labour'], 2),
                    'subtotal_freight' => round($sub['freight'], 2),
                    'room_total' => round(array_sum($sub), 2),
                ]);
                foreach ($sub as $k => $v) {
                    $totals[$k] += $v;
                }
            }

            $pretax = round(array_sum($totals), 2);
            $tax = round($this->tax($taxes, $pretax, $totals['material']), 2);
            $estimate->update([
                'subtotal_materials' => round($totals['material'], 2),
                'subtotal_labour' => round($totals['labour'], 2),
                'subtotal_freight' => round($totals['freight'], 2),
                'pretax_total' => $pretax,
                'tax_amount' => $tax,
                'grand_total' => round($pretax + $tax, 2),
            ]);

            return $estimate->refresh();
        });

        $action = $this->actions->record($chat, $user, 'create_estimate', 'estimate', $estimate->id, null, [
            'status' => $estimate->status,
            'grand_total' => $estimate->getRawOriginal('grand_total'),
            'updated_at' => $estimate->getRawOriginal('updated_at'),
        ]);

        $lineCount = collect($rooms)->sum(fn ($r) => count($r['lines']));
        $materialsOnly = $estimate->subtotal_labour == 0 && $estimate->subtotal_freight == 0 && $estimate->subtotal_materials > 0;

        return [
            'result' => [
                'created' => true,
                'estimate_id' => $estimate->id,
                'estimate_number' => $estimate->estimate_number,
                'status' => 'draft',
                'rooms' => collect($rooms)->map(fn ($r) => ['name' => $r['name'] ?: '(no name)', 'lines' => count($r['lines'])])->all(),
                'subtotal' => (float) $estimate->pretax_total,
                'tax' => (float) $estimate->tax_amount,
                'tax_group' => DB::table('tax_rate_groups')->where('id', $taxGroupId)->value('name'),
                'total' => (float) $estimate->grand_total,
                'heads_up' => array_values(array_filter([
                    ...$headsUp,
                    $materialsOnly && $taxes->count() < 2 ? 'Materials only: the estimator may want the GST + PST tax group.' : null,
                ])),
                'action_id' => $action->id,
            ],
            'cards' => [$this->withAction($this->estimateCard($estimate, $opp), $action)],
            'summary' => "create_estimate(#{$opp->id}): {$estimate->estimate_number}, " . count($rooms) . " room(s), {$lineCount} line(s), total {$estimate->grand_total}",
        ];
    }

    /**
     * Validates the requested rooms and turns each line into estimate_items columns,
     * priced from the catalog unless the user gave a price.
     */
    private function buildRooms(array $rooms): array
    {
        if (! $rooms) {
            throw new AgentToolValidationException('Add at least one room (its name can be empty).');
        }

        $styleIds = collect($rooms)->pluck('items')->flatten(1)->pluck('product_style_id')->filter()->unique();
        $styles = ProductStyle::with('productLine.productType.soldByUnit')->whereIn('id', $styleIds)->get()->keyBy('id');
        $labourIds = collect($rooms)->pluck('items')->flatten(1)->pluck('labour_item_id')->filter()->unique();
        $labour = DB::table('labour_items as li')
            ->join('labour_types as lt', 'lt.id', '=', 'li.labour_type_id')
            ->leftJoin('unit_measures as um', 'um.id', '=', 'li.unit_measure_id')
            ->whereIn('li.id', $labourIds)->whereNull('li.deleted_at')
            ->get(['li.id', 'li.description', 'li.sell', 'li.cost', 'lt.name as labour_type', 'um.code as unit'])->keyBy('id');
        $freightIds = collect($rooms)->pluck('items')->flatten(1)->pluck('freight_item_id')->filter()->unique();
        $freight = DB::table('freight_items')->whereIn('id', $freightIds)->get()->keyBy('id');

        $out = [];
        foreach (array_values($rooms) as $r => $room) {
            $name = trim((string) ($room['name'] ?? '')) ?: null;
            $where = $name ? "\"{$name}\"" : 'room ' . ($r + 1);
            $lines = [];
            $headsUp = [];

            foreach (array_values($room['items'] ?? []) as $item) {
                $qty = (float) ($item['quantity'] ?? 0);
                if ($qty <= 0) {
                    throw new AgentToolValidationException("Every line needs a quantity above 0 (in {$where}).");
                }
                $price = isset($item['sell_price']) && $item['sell_price'] !== '' ? round((float) $item['sell_price'], 4) : null;
                $notes = trim((string) ($item['notes'] ?? '')) ?: null;

                switch ($item['kind'] ?? null) {
                    case 'material':
                        $style = $styles->get((int) ($item['product_style_id'] ?? 0));
                        if (! $style) {
                            throw new AgentToolValidationException("Material lines need a product_style_id from search_estimate_catalog (in {$where}).");
                        }
                        $line = $style->productLine;
                        $sell = $price ?? $this->materialPrice($style);
                        $lines[] = [
                            'item_type' => 'material',
                            'product_type' => $line?->productType?->name,
                            'product_line_id' => $line?->id,
                            'product_style_id' => $style->id,
                            'manufacturer' => $line?->manufacturer,
                            'style' => $line?->name,
                            'color_item_number' => $style->name,
                            'quantity' => $qty,
                            'unit' => $this->materialUnit($style),
                            'cost_price' => (float) ($style->cost_price ?? 0),
                            'sell_price' => $sell,
                            'line_total' => round($qty * $sell, 2),
                            'notes' => $notes,
                        ];
                        if ($style->use_box_qty && (float) $style->units_per > 0) {
                            $box = (float) $style->units_per;
                            $rem = fmod($qty, $box);
                            if ($rem > 0.001 && abs($rem - $box) > 0.001) {
                                $headsUp[] = "{$line?->name} {$style->name} comes in boxes of {$box}; {$qty} isn't full boxes, so the estimator should set the order quantity.";
                            }
                        }
                        if ($style->status !== 'active' || $line?->status !== 'active') {
                            $headsUp[] = "{$line?->name} {$style->name} is marked inactive in the catalog.";
                        }
                        break;

                    case 'labour':
                        $catalog = $labour->get((int) ($item['labour_item_id'] ?? 0));
                        $description = $catalog?->description ?? trim((string) ($item['description'] ?? ''));
                        if (! $catalog && ($description === '' || $price === null)) {
                            throw new AgentToolValidationException("Labour lines need a labour_item_id from search_estimate_catalog, or a description and sell_price the user gave (in {$where}).");
                        }
                        $sell = $price ?? (float) $catalog->sell;
                        $lines[] = [
                            'item_type' => 'labour',
                            'labour_type' => $catalog?->labour_type ?? (trim((string) ($item['labour_type'] ?? '')) ?: null),
                            'description' => $description,
                            'quantity' => $qty,
                            'unit' => $catalog?->unit ?? (trim((string) ($item['unit'] ?? '')) ?: null),
                            'cost_price' => (float) ($catalog?->cost ?? 0),
                            'sell_price' => $sell,
                            'line_total' => round($qty * $sell, 2),
                            'notes' => $notes,
                        ];
                        break;

                    case 'freight':
                        $catalog = $freight->get((int) ($item['freight_item_id'] ?? 0));
                        $description = $catalog?->description ?? trim((string) ($item['description'] ?? ''));
                        if (! $catalog && ($description === '' || $price === null)) {
                            throw new AgentToolValidationException("Freight lines need a freight_item_id from search_estimate_catalog, or a description and sell_price the user gave (in {$where}).");
                        }
                        $sell = $price ?? (float) $catalog->sell_price;
                        $lines[] = [
                            'item_type' => 'freight',
                            'freight_description' => $description,
                            'quantity' => $qty,
                            'unit' => trim((string) ($item['unit'] ?? '')) ?: null,
                            'cost_price' => (float) ($catalog?->cost_price ?? 0),
                            'sell_price' => $sell,
                            'line_total' => round($qty * $sell, 2),
                            'notes' => $notes,
                        ];
                        break;

                    default:
                        throw new AgentToolValidationException("Each line's kind must be material, labour or freight (in {$where}).");
                }
            }

            $out[] = ['name' => $name, 'lines' => $lines, 'heads_up' => $headsUp];
        }

        return $out;
    }

    /** The taxes in a group: [name, rate]. */
    private function groupTaxes(int $groupId): Collection
    {
        return DB::table('tax_rate_group_items as tgi')
            ->join('tax_rates as tr', 'tr.id', '=', 'tgi.tax_rate_id')
            ->where('tgi.tax_rate_group_id', $groupId)
            ->get(['tr.name', 'tr.sales_rate'])
            ->map(fn ($t) => ['name' => strtoupper(trim($t->name)), 'rate' => (float) $t->sales_rate]);
    }

    /** As the estimate form: GST (and any other tax) on everything, PST on materials only. */
    private function tax(Collection $taxes, float $pretax, float $materials): float
    {
        return $taxes->sum(fn ($t) => ($t['name'] === 'PST' ? $materials : $pretax) * $t['rate'] / 100);
    }

    private function materialPrice(ProductStyle $s): float
    {
        // Same as /api/product-pricing: the style's price, else the line's default
        return round((float) ($s->sell_price ?? $s->productLine?->default_sell_price ?? 0), 4);
    }

    private function materialUnit(ProductStyle $s): ?string
    {
        return $s->productLine?->productType?->soldByUnit?->code;
    }

    private function jobAddress($site): ?string
    {
        if (! $site) {
            return null;
        }
        $street = trim(collect([$site->address, $site->address2])->filter()->implode(', '));
        $cityLine = trim(collect([$site->city, $site->province, $site->postal_code])->filter()->implode(', '));

        return trim(collect([$street, $cityLine])->filter()->implode("\n")) ?: null;
    }

    private function employeeId($value): ?int
    {
        return $value && DB::table('employees')->where('id', (int) $value)->exists() ? (int) $value : null;
    }

    public function estimateCard(Estimate $e, ?Opportunity $opp = null): array
    {
        $opp ??= $e->opportunity;
        $rooms = $e->rooms()->withCount('items')->get();

        return [
            'type' => 'estimate',
            'id' => $e->id,
            'title' => "Estimate {$e->estimate_number}" . ($opp ? ' · ' . ($opp->jobSiteOrParentName() ?: "Opportunity #{$opp->id}") : ''),
            'badge' => ucfirst((string) $e->status),
            'lines' => array_values(array_filter([
                $rooms->count() . ' ' . ($rooms->count() === 1 ? 'room' : 'rooms') . ', ' . $rooms->sum('items_count') . ' lines'
                    . ($rooms->pluck('room_name')->filter()->isNotEmpty() ? ': ' . $rooms->pluck('room_name')->filter()->implode(', ') : ''),
                'Total $' . number_format((float) $e->grand_total, 2) . ' (incl. $' . number_format((float) $e->tax_amount, 2) . ' tax)',
            ])),
            'url' => route('pages.estimates.edit', $e),
        ];
    }

    private function tokens(string $query): array
    {
        return collect(preg_split('/[\s,\/]+/', mb_strtolower($query)))
            ->map(fn ($t) => trim($t, " .-'\""))
            ->filter(fn ($t) => mb_strlen($t) >= 2)
            ->unique()
            ->values()
            ->all();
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
