<?php

namespace App\Services\Agent\Command;

use App\Models\Customer;
use App\Models\Opportunity;
use App\Models\PickTicket;
use App\Models\Rfm;
use App\Models\User;
use App\Services\Agent\AgentToolValidationException;
use App\Services\Agent\FindOpportunityService;
use Illuminate\Support\Collection;

/**
 * Read-only tools for the Agent page: find a customer, find an opportunity, and pull
 * one opportunity's full status. Each returns the payload Claude sees plus the record
 * cards the page shows under the reply, and checks the user's own permissions — the
 * agent can never see more than the person asking could see in Floor Manager.
 */
class LookupTools
{
    private const MAX_CUSTOMERS = 8;

    private const MAX_OPPORTUNITIES = 15;

    public function __construct(private FindOpportunityService $opportunities) {}

    /**
     * @return array{result: array, cards: array, summary: string}
     */
    public function findCustomer(User $user, string $query): array
    {
        if (! $this->allowed($user, 'view customers')) {
            return $this->denied('customers');
        }

        $query = trim($query);
        if (mb_strlen($query) < 2) {
            throw new AgentToolValidationException('Give a name, phone number, email or address to search for.');
        }

        $customers = $this->searchCustomers($query);

        return [
            'result' => [
                'authorized' => true,
                'count' => $customers->count(),
                'customers' => $customers->map(fn (Customer $c) => $this->customerPayload($c))->values()->all(),
            ],
            'cards' => $customers->take(5)->map(fn (Customer $c) => $this->customerCard($user, $c))->values()->all(),
            'summary' => "find_customer(\"{$query}\"): " . ($customers->isEmpty() ? 'no matches' : $customers->pluck('id')->map(fn ($id) => "#{$id}")->implode(', ')),
        ];
    }

    /**
     * @return array{result: array, cards: array, summary: string}
     */
    public function findOpportunity(User $user, array $input): array
    {
        if (! $this->allowed($user, 'view opportunities')) {
            return $this->denied('opportunities');
        }

        $criteria = collect(['client_name', 'address', 'claim_number', 'job_no'])
            ->mapWithKeys(fn ($k) => [$k => trim((string) ($input[$k] ?? '')) ?: null]);

        if ($criteria->filter()->isEmpty()) {
            throw new AgentToolValidationException('Give at least one of client_name, address, claim_number or job_no.');
        }

        $candidates = $this->opportunities->searchCandidates(
            $criteria['client_name'], $criteria['address'], $criteria['claim_number'], $criteria['job_no'],
            self::MAX_OPPORTUNITIES,
        );

        $opps = Opportunity::with(['parentCustomer', 'jobSiteCustomer', 'projectManager'])
            ->whereIn('id', array_column($candidates, 'opportunity_id'))
            ->get()
            ->keyBy('id');

        $rows = collect($candidates)
            ->filter(fn (array $c) => $opps->has($c['opportunity_id']))
            ->map(fn (array $c) => [...$this->opportunityPayload($opps[$c['opportunity_id']]), 'match_score' => $c['score']])
            ->values();

        return [
            'result' => ['authorized' => true, 'count' => $rows->count(), 'opportunities' => $rows->all()],
            'cards' => $rows->take(6)->map(fn (array $r) => $this->opportunityCard($opps[$r['opportunity_id']]))->all(),
            'summary' => 'find_opportunity(' . $criteria->filter()->map(fn ($v, $k) => "{$k}=\"{$v}\"")->implode(', ') . '): '
                . ($rows->isEmpty() ? 'no matches' : $rows->map(fn ($r) => "#{$r['opportunity_id']} ({$r['match_score']})")->implode(', ')),
        ];
    }

    /**
     * A customer's jobs (as parent or job site), newest first, optionally by status.
     *
     * @return array{result: array, cards: array, summary: string}
     */
    public function listCustomerOpportunities(User $user, int $customerId, ?string $status = null, int $limit = 10): array
    {
        if (! $this->allowed($user, 'view opportunities')) {
            return $this->denied('opportunities');
        }

        $customer = Customer::find($customerId);
        if (! $customer) {
            throw new AgentToolValidationException("There is no customer #{$customerId}.");
        }

        $limit = max(1, min($limit, 25));
        $query = Opportunity::with(['parentCustomer', 'jobSiteCustomer', 'projectManager'])
            ->where(fn ($q) => $q->where('parent_customer_id', $customerId)->orWhere('job_site_customer_id', $customerId))
            ->when($status, fn ($q) => $q->where('status', $status));

        $total = (clone $query)->count();
        $opps = $query->latest('id')->limit($limit)->get();

        return [
            'result' => [
                'authorized' => true,
                'customer' => ($customer->company_name ?: $customer->name) . " (#{$customer->id})",
                'total_matching' => $total,
                'showing' => $opps->count(),
                'statuses_in_use' => Opportunity::where(fn ($q) => $q->where('parent_customer_id', $customerId)->orWhere('job_site_customer_id', $customerId))
                    ->selectRaw('status, count(*) c')->groupBy('status')->pluck('c', 'status')->all(),
                'opportunities' => $opps->map(fn (Opportunity $o) => $this->opportunityPayload($o))->values()->all(),
            ],
            'cards' => $opps->take(8)->map(fn (Opportunity $o) => $this->opportunityCard($o))->values()->all(),
            'summary' => "list_customer_opportunities(#{$customerId}" . ($status ? ", {$status}" : '') . "): {$opps->count()} of {$total}",
        ];
    }

    /**
     * Everything about one job: customers, status, people, measures, estimates, sales,
     * work orders and pick tickets.
     *
     * @return array{result: array, cards: array, summary: string}
     */
    public function getOpportunity(User $user, int $opportunityId): array
    {
        if (! $this->allowed($user, 'view opportunities')) {
            return $this->denied('opportunities');
        }

        $opp = Opportunity::with([
            'parentCustomer', 'jobSiteCustomer', 'projectManager',
            'rfms.estimator', 'rfms.installer', 'estimates', 'sales.workOrders.installer',
        ])->find($opportunityId);

        if (! $opp) {
            throw new AgentToolValidationException("There is no opportunity #{$opportunityId}.");
        }

        $sales = $opp->sales->sortBy('id');
        $pickTickets = PickTicket::whereIn('sale_id', $sales->pluck('id'))
            ->whereNotIn('status', ['cancelled'])
            ->orderBy('id')
            ->get();

        $rfm = $opp->rfms->first(); // newest scheduled first

        $detail = [
            ...$this->opportunityPayload($opp),
            'requires_measure' => (bool) $opp->requires_rfm,
            'status_reason' => $opp->status_reason,
            'latest_measure' => $rfm ? [
                'rfm_id' => $rfm->id,
                'status' => $rfm->status,
                'scheduled_at' => $rfm->scheduled_at?->format('D M j, Y g:i A'),
                'flooring_type' => $rfm->flooring_type,
            ] : null,
            // Every measure (RFM) with its id, so one can be changed with update_rfm
            'measures' => $opp->rfms->sortByDesc('scheduled_at')->map(fn ($r) => $this->rfmPayload($r))->values()->all(),
            'estimates' => $opp->estimates->sortBy('id')->map(fn ($e) => [
                'estimate_id' => $e->id,
                'estimate_number' => $e->estimate_number,
                'status' => $e->status,
                'grand_total' => (float) $e->grand_total,
                'created' => $e->created_at?->toDateString(),
            ])->values()->all(),
            'sales' => $sales->map(fn ($s) => [
                'sale_id' => $s->id,
                'sale_number' => $s->sale_number,
                'status' => $s->status,
                // revised_contract_total is stored as 0.00 until a change order revises it
                'contract_total' => (float) $s->revised_contract_total > 0 ? (float) $s->revised_contract_total : (float) $s->grand_total,
                'invoiced_total' => (float) $s->invoiced_total,
                'work_orders' => $s->workOrders->map(fn ($w) => [
                    'wo_number' => $w->wo_number,
                    'status' => $w->status,
                    'installer' => $w->installer?->company_name,
                    'scheduled' => $w->scheduled_date?->format('D M j, Y') . ($w->scheduled_time ? ' ' . $w->scheduled_time : ''),
                ])->values()->all(),
            ])->values()->all(),
            // Latest notes, so "what's the latest on this job" can be answered
            'recent_notes' => $opp->notes()->with('user')->latest('id')->limit(5)->get()->map(fn ($n) => [
                'by' => $n->user?->name,
                'at' => $n->created_at?->format('D M j, Y g:i A'),
                'note' => \Illuminate\Support\Str::limit($n->body, 500),
            ])->values()->all(),
            'files' => [
                'photos_and_videos' => $opp->documents()->where('category', 'media')->count(),
                'documents' => $opp->documents()->whereIn('category', ['documents', 'generated_document'])->count(),
            ],
            // Purchase orders: whether material was ordered, from whom, and what's arrived
            'purchase_orders' => $this->allowed($user, 'view purchase orders')
                ? $this->purchaseOrdersFor($opp, $sales)
                : 'Not shown: this user does not have permission to view purchase orders.',
            'pick_tickets' => $pickTickets->map(fn (PickTicket $pt) => [
                'pt_number' => $pt->pt_number,
                'status' => $pt->status_label,
                'pickup_or_delivery' => $pt->status === 'pending' ? null : $pt->fulfillment_type,
                'date' => $pt->delivery_date?->format('D M j'),
                'staged_at' => $pt->staging_location,
            ])->values()->all(),
        ];

        return [
            'result' => ['authorized' => true, 'opportunity' => $detail],
            'cards' => [$this->opportunityCard($opp, $detail)],
            'summary' => "get_opportunity(#{$opp->id}): job {$opp->job_no}, {$opp->status}, "
                . count($detail['estimates']) . ' estimate(s), ' . count($detail['sales']) . ' sale(s)',
        ];
    }

    /**
     * Every PO on the job (linked to the opportunity or one of its sales), newest last.
     * Status: pending = created but not sent to the vendor yet; ordered = sent, waiting
     * for the material; received = in our warehouse; delivered = went straight to site
     * or out to the job; cancelled.
     */
    private function purchaseOrdersFor(Opportunity $opp, Collection $sales): array
    {
        return \App\Models\PurchaseOrder::with(['vendor', 'items', 'orderedBy', 'receipts'])
            ->where(fn ($q) => $q->where('opportunity_id', $opp->id)->orWhereIn('sale_id', $sales->pluck('id')))
            ->orderBy('id')
            ->get()
            ->map(function (\App\Models\PurchaseOrder $po) use ($sales) {
                $remaining = $po->items->isNotEmpty() ? $po->remainingToReceive() : null;

                return array_filter([
                    'po_number' => $po->po_number,
                    'status' => $po->status_label,
                    'meaning' => match ($po->status) {
                        'pending' => 'created, not ordered from the vendor yet',
                        'ordered' => 'ordered from the vendor, material not in yet',
                        'received' => 'material received into the warehouse',
                        'delivered' => 'material delivered',
                        'cancelled' => 'cancelled',
                        default => null,
                    },
                    'vendor' => $po->vendor?->company_name,
                    'sale_number' => $sales->firstWhere('id', $po->sale_id)?->sale_number,
                    'ordered_on' => $po->sent_at?->format('D M j, Y'),
                    'ordered_by' => $po->orderedBy?->name,
                    'vendor_order_number' => $po->vendor_order_number,
                    'expected_delivery' => $po->expected_delivery_date?->format('D M j, Y'),
                    'fulfillment' => $po->fulfillment_method ? $po->fulfillment_label : null,
                    'received' => $po->receivedSummary(),
                    'still_to_receive' => $po->status === 'ordered' && $remaining !== null && $remaining > 0
                        ? $po->items->filter(fn ($i) => $i->remainingQty() > 0)->map(fn ($i) => $i->item_name . ': ' . $i->remainingQty() . ' ' . $i->unit)->take(10)->values()->all()
                        : null,
                    'items' => $po->items->sortBy('sort_order')->take(15)->map(fn ($i) => trim($i->item_name . ' — ' . (float) $i->quantity . ' ' . $i->unit))->values()->all(),
                    'more_items' => $po->items->count() > 15 ? $po->items->count() - 15 : null,
                    'cost_total' => round($po->grand_total, 2),
                ], fn ($v) => $v !== null && $v !== []);
            })
            ->values()
            ->all();
    }

    // ── Customers ────────────────────────────────────────────────────────────

    private function searchCustomers(string $query): Collection
    {
        $digits = preg_replace('/\D/', '', $query);
        $isPhone = strlen($digits) >= 7 && strlen($digits) >= mb_strlen(preg_replace('/\s/', '', $query)) - 4;
        $isEmail = str_contains($query, '@');
        $tokens = array_values(array_filter(preg_split('/[\s,]+/', $query) ?: [], fn ($t) => mb_strlen($t) >= 2));

        $q = Customer::with('parent')->limit(60);

        if ($isPhone) {
            $last = substr($digits, -10);
            $q->where(function ($w) use ($last) {
                $w->whereRaw("REGEXP_REPLACE(COALESCE(phone,''), '[^0-9]', '') LIKE ?", ["%{$last}%"])
                  ->orWhereRaw("REGEXP_REPLACE(COALESCE(mobile,''), '[^0-9]', '') LIKE ?", ["%{$last}%"]);
            });
        } elseif ($isEmail) {
            $q->where('email', 'like', '%' . $query . '%');
        } else {
            // Every word must appear somewhere (name, company, email, address or city)
            foreach ($tokens as $token) {
                $q->where(function ($w) use ($token) {
                    foreach (['name', 'company_name', 'email', 'address', 'city', 'claim_number'] as $col) {
                        $w->orWhere($col, 'like', "%{$token}%");
                    }
                });
            }
        }

        $needle = mb_strtolower($query);

        return $q->get()
            ->sortByDesc(function (Customer $c) use ($needle) {
                $best = 0;
                foreach ([$c->name, $c->company_name] as $v) {
                    if ($v) {
                        similar_text($needle, mb_strtolower($v), $pct);
                        $best = max($best, $pct);
                    }
                }

                return $best;
            })
            ->take(self::MAX_CUSTOMERS)
            ->values();
    }

    private function customerPayload(Customer $c): array
    {
        $oppQuery = Opportunity::where(fn ($q) => $q->where('parent_customer_id', $c->id)->orWhere('job_site_customer_id', $c->id));
        $oppCount = (clone $oppQuery)->count();
        $opps = $oppQuery->with('jobSiteCustomer')->latest('id')->limit(3)->get();

        return [
            'customer_id' => $c->id,
            'name' => $c->name,
            'company_name' => $c->company_name,
            'kind' => $c->parent_id ? 'job site' : 'parent customer',
            'customer_type' => $c->customer_type,
            'parent_customer' => $c->parent ? ($c->parent->company_name ?: $c->parent->name) . " (#{$c->parent->id})" : null,
            'phone' => $c->phone,
            'mobile' => $c->mobile,
            'email' => $c->email,
            'address' => $this->address($c),
            'claim_number' => $c->claim_number,
            'opportunity_count' => $oppCount,
            'recent_opportunities' => $opps->map(fn ($o) => [
                'opportunity_id' => $o->id,
                'job_no' => $o->job_no,
                'status' => $o->status,
                'job_site' => $o->jobSiteOrParentName(),
                'created' => $o->created_at?->toDateString(),
            ])->all(),
        ];
    }

    public function customerCard(?User $user, Customer $c): array
    {
        return [
            'type' => 'customer',
            'id' => $c->id,
            'title' => $c->company_name ?: $c->name ?: "Customer #{$c->id}",
            'badge' => $c->parent_id ? 'Job site' : ucfirst(str_replace('_', ' ', (string) $c->customer_type) ?: 'Customer'),
            'lines' => array_values(array_filter([
                $c->company_name && $c->name ? $c->name : null,
                $c->parent ? 'Under ' . ($c->parent->company_name ?: $c->parent->name) : null,
                implode(' · ', array_filter([$c->phone ?: $c->mobile, $c->email])) ?: null,
                $this->address($c),
            ])),
            'url' => ! $user || $this->allowed($user, 'view customers') ? route('admin.customers.show', $c) : null,
        ];
    }

    // ── Opportunities ────────────────────────────────────────────────────────

    public function opportunityPayload(Opportunity $o): array
    {
        $site = $o->jobSiteCustomer;
        $parent = $o->parentCustomer;

        return [
            'opportunity_id' => $o->id,
            'job_no' => $o->job_no,
            'status' => $o->status,
            'job_site' => $site ? ($site->company_name ?: $site->name) . " (customer #{$site->id})" : null,
            'parent_customer' => $parent ? ($parent->company_name ?: $parent->name) . " (customer #{$parent->id})" : null,
            'address' => $site ? $this->address($site) : null,
            'claim_number' => $site?->claim_number,
            'project_manager' => $o->projectManager?->name,
            'created' => $o->created_at?->toDateString(),
        ];
    }

    public function opportunityCard(Opportunity $o, ?array $detail = null): array
    {
        $parentName = $o->parentCustomer ? ($o->parentCustomer->company_name ?: $o->parentCustomer->name) : null;
        $title = $o->jobSiteOrParentName() ?: "Opportunity #{$o->id}";

        $lines = [
            $o->jobSiteCustomer ? $this->address($o->jobSiteCustomer) : null,
            $parentName && $parentName !== $title ? "Customer: {$parentName}" : null,
            $o->projectManager ? 'PM: ' . $o->projectManager->name : null,
        ];

        if ($detail) {
            $est = collect($detail['estimates']);
            if ($est->isNotEmpty()) {
                $last = $est->last();
                $lines[] = 'Estimates: ' . $est->count() . " (latest {$last['estimate_number']}, {$last['status']})";
            }
            foreach ($detail['sales'] as $s) {
                $wo = collect($s['work_orders'])->map(fn ($w) => "WO {$w['wo_number']} {$w['status']}" . ($w['scheduled'] ? " {$w['scheduled']}" : ''))->implode('; ');
                $lines[] = "Sale {$s['sale_number']} · {$s['status']}" . ($wo ? " — {$wo}" : '');
            }
            if (is_array($detail['purchase_orders'] ?? null) && $detail['purchase_orders']) {
                $lines[] = 'POs: ' . collect($detail['purchase_orders'])->map(fn ($p) => "{$p['po_number']} {$p['status']}" . (isset($p['vendor']) ? " ({$p['vendor']})" : ''))->implode('; ');
            }
            if ($detail['latest_measure']) {
                $lines[] = 'Measure: ' . $detail['latest_measure']['status'] . ($detail['latest_measure']['scheduled_at'] ? ' ' . $detail['latest_measure']['scheduled_at'] : '');
            }
        }

        return [
            'type' => 'opportunity',
            'id' => $o->id,
            'title' => $title . ($o->job_no ? " · Job {$o->job_no}" : ''),
            'badge' => $o->status ?: 'Opportunity',
            'lines' => array_values(array_filter($lines)),
            'url' => route('pages.opportunities.show', $o),
        ];
    }

    public function rfmPayload(Rfm $r): array
    {
        return [
            'rfm_id' => $r->id,
            'status' => $r->status,
            'scheduled_at' => $r->scheduled_at?->format('D M j, Y g:i A'),
            'estimator' => $r->estimator ? trim($r->estimator->first_name . ' ' . $r->estimator->last_name) : null,
            'installer' => $r->installer?->company_name,
            'flooring_type' => (array) $r->flooring_type,
            'site_address' => implode(', ', array_filter([$r->site_address, $r->site_address2, $r->site_city, $r->site_province, $r->site_postal_code])) ?: null,
            'special_instructions' => $r->special_instructions,
        ];
    }

    public function rfmCard(Rfm $r): array
    {
        $r->loadMissing(['estimator', 'installer', 'opportunity.parentCustomer', 'opportunity.jobSiteCustomer']);
        $opp = $r->opportunity;

        return [
            'type' => 'rfm',
            'id' => $r->id,
            'title' => 'Measure: ' . ($opp?->jobSiteOrParentName() ?: "RFM #{$r->id}") . ($opp?->job_no ? " · Job {$opp->job_no}" : ''),
            'badge' => ucfirst($r->status),
            'lines' => array_values(array_filter([
                $r->scheduled_at?->format('D M j, Y g:i A'),
                $r->estimator ? 'Estimator: ' . trim($r->estimator->first_name . ' ' . $r->estimator->last_name) : null,
                $r->installer ? 'Installer: ' . $r->installer->company_name : null,
                implode(', ', (array) $r->flooring_type) ?: null,
                implode(', ', array_filter([$r->site_address, $r->site_city])) ?: null,
            ])),
            'url' => route('pages.opportunities.rfms.show', [$r->opportunity_id, $r->id]),
        ];
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function address(Customer $c): ?string
    {
        return implode(', ', array_filter([$c->address, $c->city])) ?: null;
    }

    private function allowed(User $user, string $permission): bool
    {
        return $user->hasRole('admin') || $user->can($permission);
    }

    private function denied(string $what): array
    {
        return [
            'result' => ['authorized' => false, 'message' => "This user doesn't have access to {$what}."],
            'cards' => [],
            'summary' => "denied: no access to {$what}",
        ];
    }
}
