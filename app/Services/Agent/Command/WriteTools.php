<?php

namespace App\Services\Agent\Command;

use App\Models\AgentChat;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Installer;
use App\Models\Opportunity;
use App\Models\ProjectManager;
use App\Models\Rfm;
use App\Models\User;
use App\Services\Agent\AgentToolValidationException;
use App\Services\OpportunityFolderService;
use App\Services\RfmBookingService;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Tools that create or change records from the Agent page. They take effect straight
 * away (no confirm step) and each is logged as an AgentAction with an Undo link.
 *
 * Rules agreed with Richard:
 *   - a customer needs a name (or company) plus at least one phone or email;
 *   - always check for an existing customer first and ask "use this one or create new?";
 *   - the salesperson defaults to Marco unless the user names someone else.
 * Every tool checks the user's own create/edit permission.
 */
class WriteTools
{
    public const STATUSES = ['New', 'Awaiting Site Measure', 'Estimate Sent', 'Approved', 'In Progress', 'Lost', 'Closed'];

    private const CUSTOMER_TYPES = ['individual', 'company', 'restoration', 'builder', 'property_manager'];

    private const DUPLICATE_OPP_DAYS = 60;

    public function __construct(
        private AgentActionService $actions,
        private LookupTools $lookups,
        private RfmBookingService $rfms,
    ) {}

    // ── create_customer ──────────────────────────────────────────────────────

    public function createCustomer(User $user, ?AgentChat $chat, array $in): array
    {
        if (! $this->allowed($user, 'create customers')) {
            return $this->denied('create customers');
        }

        $fields = ['name', 'company_name', 'phone', 'mobile', 'email', 'address', 'city', 'province', 'postal_code',
            'customer_type', 'parent_customer_id', 'claim_number', 'insurance_company', 'adjuster', 'policy_number', 'dol'];
        $f = collect($fields)->mapWithKeys(fn ($k) => [$k => is_string($in[$k] ?? null) ? (trim($in[$k]) ?: null) : ($in[$k] ?? null)]);

        if (! $f['name'] && ! $f['company_name']) {
            throw new AgentToolValidationException('A customer needs a name or company name.');
        }
        if (! $f['phone'] && ! $f['mobile'] && ! $f['email']) {
            throw new AgentToolValidationException('A customer needs at least one phone number or email. Ask the user for one.');
        }
        if ($f['email'] && ! filter_var($f['email'], FILTER_VALIDATE_EMAIL)) {
            throw new AgentToolValidationException("\"{$f['email']}\" isn't a valid email address.");
        }
        if ($f['customer_type'] && ! in_array($f['customer_type'], self::CUSTOMER_TYPES, true)) {
            throw new AgentToolValidationException('customer_type must be one of: ' . implode(', ', self::CUSTOMER_TYPES) . '.');
        }

        $parent = null;
        if ($f['parent_customer_id']) {
            $parent = Customer::find((int) $f['parent_customer_id']);
            if (! $parent) {
                throw new AgentToolValidationException("There is no customer #{$f['parent_customer_id']}.");
            }
            if ($parent->parent_id) {
                throw new AgentToolValidationException("Customer #{$parent->id} is itself a job site. A job site must sit under a parent customer.");
            }
        }

        $dol = null;
        if ($f['dol']) {
            try {
                $dol = Carbon::parse($f['dol'])->toDateString();
            } catch (\Exception) {
                throw new AgentToolValidationException("\"{$f['dol']}\" isn't a date I can read.");
            }
        }

        // Existing customer check — the user decides, never the agent
        if (empty($in['confirmed_new'])) {
            $dupes = $this->possibleDuplicateCustomers($f);
            if ($dupes->isNotEmpty()) {
                return [
                    'result' => [
                        'created' => false,
                        'reason' => 'possible_duplicates',
                        'message' => 'These existing customers look like a match. Ask the user whether to use one of them '
                            . 'or create a new customer anyway; only call again with confirmed_new=true if they say create new.',
                        'possible_duplicates' => $dupes->map(fn ($d) => $d['payload'])->values()->all(),
                    ],
                    'cards' => $dupes->map(fn ($d) => $d['card'])->values()->all(),
                    'summary' => 'create_customer: held, possible duplicates ' . $dupes->map(fn ($d) => '#' . $d['payload']['customer_id'])->implode(', '),
                ];
            }
        }

        $customer = Customer::create([
            'parent_id' => $parent?->id,
            'name' => $f['name'],
            'company_name' => $f['company_name'],
            'phone' => $f['phone'],
            'mobile' => $f['mobile'],
            'email' => $f['email'] ? mb_strtolower($f['email']) : null,
            'address' => $f['address'],
            'city' => $f['city'],
            'province' => $f['province'] ?? ($f['address'] || $f['city'] ? 'BC' : null),
            'postal_code' => $f['postal_code'] ? strtoupper($f['postal_code']) : null,
            // Job sites inherit nothing here; the column isn't nullable and existing job sites use individual
            'customer_type' => $f['customer_type'] ?? 'individual',
            'customer_status' => 'Active',
            'insurance_company' => $f['insurance_company'],
            'adjuster' => $f['adjuster'],
            'policy_number' => $f['policy_number'],
            'claim_number' => $f['claim_number'],
            'dol' => $dol,
        ]);

        $action = $this->actions->record($chat, $user, 'create_customer', 'customer', $customer->id, null, ['id' => $customer->id]);

        return [
            'result' => [
                'created' => true,
                'customer_id' => $customer->id,
                'kind' => $parent ? 'job site under ' . ($parent->company_name ?: $parent->name) : 'parent customer',
                'action_id' => $action->id,
            ],
            'cards' => [$this->withAction($this->lookups->customerCard($user, $customer->fresh('parent')), $action)],
            'summary' => "create_customer: created #{$customer->id}" . ($parent ? " under #{$parent->id}" : ''),
        ];
    }

    private function possibleDuplicateCustomers(Collection $f): Collection
    {
        $found = collect();

        foreach (['phone', 'mobile'] as $key) {
            $digits = substr(preg_replace('/\D/', '', (string) $f[$key]), -10);
            if (strlen($digits) >= 7) {
                Customer::with('parent')
                    ->where(fn ($q) => $q->whereRaw("REGEXP_REPLACE(COALESCE(phone,''), '[^0-9]', '') LIKE ?", ["%{$digits}"])
                        ->orWhereRaw("REGEXP_REPLACE(COALESCE(mobile,''), '[^0-9]', '') LIKE ?", ["%{$digits}"]))
                    ->limit(5)->get()
                    ->each(fn ($c) => $found->put($c->id, [$c, 'same phone number']));
            }
        }

        if ($f['email']) {
            Customer::with('parent')->whereRaw('LOWER(email) = ?', [mb_strtolower($f['email'])])->limit(5)->get()
                ->each(fn ($c) => $found->put($c->id, $found[$c->id] ?? [$c, 'same email']));
        }

        foreach (['name', 'company_name'] as $key) {
            $needle = mb_strtolower((string) $f[$key]);
            if (mb_strlen($needle) < 3) {
                continue;
            }
            $first = explode(' ', $needle)[0];
            Customer::with('parent')
                ->where(fn ($q) => $q->where('name', 'like', "%{$first}%")->orWhere('company_name', 'like', "%{$first}%"))
                ->limit(200)->get()
                ->each(function ($c) use ($needle, $found) {
                    $best = 0;
                    foreach ([$c->name, $c->company_name] as $v) {
                        if ($v) {
                            similar_text($needle, mb_strtolower($v), $pct);
                            $best = max($best, $pct);
                        }
                    }
                    if ($best >= 85 && ! $found->has($c->id)) {
                        $found->put($c->id, [$c, 'similar name']);
                    }
                });
        }

        return $found->take(5)->map(function ($pair) {
            [$c, $why] = $pair;
            $payload = ['customer_id' => $c->id, 'why' => $why, 'name' => $c->name, 'company_name' => $c->company_name,
                'phone' => $c->phone, 'email' => $c->email, 'address' => trim(($c->address ?? '') . ' ' . ($c->city ?? '')) ?: null,
                'kind' => $c->parent_id ? 'job site under ' . ($c->parent?->company_name ?: $c->parent?->name) : 'parent customer'];
            $card = $this->lookups->customerCard(null, $c);
            $card['lines'][] = 'Possible match: ' . $why;

            return ['payload' => $payload, 'card' => $card];
        })->values();
    }

    // ── create_opportunity ───────────────────────────────────────────────────

    public function createOpportunity(User $user, ?AgentChat $chat, array $in): array
    {
        if (! $this->allowed($user, 'create opportunities')) {
            return $this->denied('create opportunities');
        }

        $parent = Customer::find((int) ($in['parent_customer_id'] ?? 0));
        if (! $parent) {
            throw new AgentToolValidationException('parent_customer_id must be an existing customer. Find or create the customer first.');
        }
        if ($parent->parent_id) {
            throw new AgentToolValidationException("Customer #{$parent->id} is a job site, not a parent customer. Use its parent (#{$parent->parent_id}) as parent_customer_id and this one as job_site_customer_id.");
        }

        $site = null;
        if (! empty($in['job_site_customer_id'])) {
            $site = Customer::find((int) $in['job_site_customer_id']);
            if (! $site) {
                throw new AgentToolValidationException("There is no customer #{$in['job_site_customer_id']}.");
            }
            if ($site->id !== $parent->id && $site->parent_id !== $parent->id) {
                throw new AgentToolValidationException("Job site #{$site->id} doesn't belong to customer #{$parent->id}.");
            }
        }

        $status = $this->status($in['status'] ?? 'New');
        $pm = $this->projectManager($parent, $in['project_manager_name'] ?? null);
        $salesPerson = $this->salesPerson($in['sales_person_name'] ?? null);
        $jobNo = trim((string) ($in['job_no'] ?? '')) ?: null;

        if (empty($in['confirmed_new'])) {
            $recent = Opportunity::with(['parentCustomer', 'jobSiteCustomer', 'projectManager'])
                ->where('parent_customer_id', $parent->id)
                ->where(fn ($q) => $site ? $q->where('job_site_customer_id', $site->id) : $q->whereNull('job_site_customer_id')->orWhere('job_site_customer_id', $parent->id))
                ->whereNotIn('status', ['Lost', 'Closed'])
                ->where('created_at', '>=', now()->subDays(self::DUPLICATE_OPP_DAYS))
                ->latest('id')->limit(5)->get();

            if ($jobNo) {
                $recent = $recent->merge(Opportunity::with(['parentCustomer', 'jobSiteCustomer', 'projectManager'])->where('job_no', $jobNo)->limit(3)->get())->unique('id');
            }

            if ($recent->isNotEmpty()) {
                return [
                    'result' => [
                        'created' => false,
                        'reason' => 'possible_duplicates',
                        'message' => 'This customer/job site already has an open opportunity from the last 60 days (or the same job number). '
                            . 'Ask the user whether one of these is the job, or create a new one anyway; only call again with '
                            . 'confirmed_new=true if they say create new.',
                        'existing' => $recent->map(fn ($o) => $this->lookups->opportunityPayload($o))->values()->all(),
                    ],
                    'cards' => $recent->map(fn ($o) => $this->lookups->opportunityCard($o))->values()->all(),
                    'summary' => 'create_opportunity: held, existing ' . $recent->map(fn ($o) => "#{$o->id}")->implode(', '),
                ];
            }
        }

        $opp = Opportunity::create([
            'parent_customer_id' => $parent->id,
            'job_site_customer_id' => $site?->id,
            'project_manager_id' => $pm?->id,
            'job_no' => $jobNo,
            'status' => $status,
            'requires_rfm' => array_key_exists('requires_measure', $in) ? (bool) $in['requires_measure'] : true,
            'is_active' => true,
            'sales_person_1' => (string) $salesPerson->id,
        ]);

        $action = $this->actions->record($chat, $user, 'create_opportunity', 'opportunity', $opp->id, null, ['id' => $opp->id]);
        $opp->load(['parentCustomer', 'jobSiteCustomer', 'projectManager']);

        return [
            'result' => [
                'created' => true,
                'opportunity_id' => $opp->id,
                'status' => $opp->status,
                'sales_person' => $this->employeeName($salesPerson),
                'project_manager' => $pm?->name,
                'action_id' => $action->id,
                'missing' => array_values(array_filter([
                    $site ? null : 'job site',
                    $jobNo ? null : 'job number',
                    $pm ? null : 'project manager',
                ])),
            ],
            'cards' => [$this->withAction($this->lookups->opportunityCard($opp), $action)],
            'summary' => "create_opportunity: created #{$opp->id} for customer #{$parent->id}" . ($site ? ", job site #{$site->id}" : ''),
        ];
    }

    // ── update_opportunity ───────────────────────────────────────────────────

    public function updateOpportunity(User $user, ?AgentChat $chat, array $in): array
    {
        if (! $this->allowed($user, 'edit opportunities')) {
            return $this->denied('edit opportunities');
        }

        $opp = Opportunity::with('parentCustomer')->find((int) ($in['opportunity_id'] ?? 0));
        if (! $opp) {
            throw new AgentToolValidationException("There is no opportunity #{$in['opportunity_id']}.");
        }

        $changes = [];
        if (array_key_exists('status', $in) && $in['status'] !== null) {
            $changes['status'] = $this->status($in['status']);
        }
        if (array_key_exists('status_reason', $in)) {
            $changes['status_reason'] = trim((string) $in['status_reason']) ?: null;
        }
        if (array_key_exists('job_no', $in) && $in['job_no'] !== null) {
            $changes['job_no'] = trim((string) $in['job_no']) ?: null;
        }
        if (array_key_exists('requires_measure', $in) && $in['requires_measure'] !== null) {
            $changes['requires_rfm'] = (bool) $in['requires_measure'] ? 1 : 0;
        }
        if (! empty($in['project_manager_name'])) {
            $changes['project_manager_id'] = $this->projectManager($opp->parentCustomer, $in['project_manager_name'])?->id;
        }
        if (! empty($in['sales_person_name'])) {
            $changes['sales_person_1'] = (string) $this->salesPerson($in['sales_person_name'])->id;
        }

        $newStatus = $changes['status'] ?? $opp->status;
        if (! in_array($newStatus, ['Lost', 'Closed'], true) && isset($changes['status'])) {
            $changes['status_reason'] = null; // same as the opportunity edit form
        }
        if (($changes['status'] ?? null) === 'Lost') {
            $active = $opp->sales()->where('status', '<>', 'cancelled')->count();
            if ($active) {
                throw new AgentToolValidationException("This opportunity has {$active} active sale(s). They have to be cancelled before it can be marked Lost.");
            }
        }

        // Only what actually changes
        $changes = array_filter($changes, fn ($v, $k) => (string) $opp->getRawOriginal($k) !== (string) $v, ARRAY_FILTER_USE_BOTH);
        if (! $changes) {
            throw new AgentToolValidationException('Nothing to change: those values are already set.');
        }

        $before = collect($changes)->mapWithKeys(fn ($v, $k) => [$k => $opp->getRawOriginal($k)])->all();
        $opp->update($changes);
        $opp->refresh()->load(['parentCustomer', 'jobSiteCustomer', 'projectManager']);

        if (isset($changes['job_no'])) {
            try {
                app(OpportunityFolderService::class)->renameFolder($opp);
            } catch (\Throwable) {
                // The folder name catches up on the next edit; not worth failing the change over.
            }
        }

        $after = collect($changes)->mapWithKeys(fn ($v, $k) => [$k => $opp->getRawOriginal($k)])->all();
        $action = $this->actions->record($chat, $user, 'update_opportunity', 'opportunity', $opp->id, $before, $after);

        return [
            'result' => [
                'updated' => true,
                'opportunity_id' => $opp->id,
                'changed' => collect($changes)->keys()->map(fn ($k) => match ($k) {
                    'requires_rfm' => 'requires_measure', 'project_manager_id' => 'project_manager', 'sales_person_1' => 'sales_person', default => $k,
                })->values()->all(),
                'now' => [
                    'status' => $opp->status,
                    'status_reason' => $opp->status_reason,
                    'job_no' => $opp->job_no,
                    'requires_measure' => (bool) $opp->requires_rfm,
                    'project_manager' => $opp->projectManager?->name,
                    'sales_person' => $this->employeeName(Employee::find($opp->sales_person_1)),
                ],
                'action_id' => $action->id,
            ],
            'cards' => [$this->withAction($this->lookups->opportunityCard($opp), $action)],
            'summary' => "update_opportunity(#{$opp->id}): " . json_encode($before) . ' -> ' . json_encode($after),
        ];
    }

    // ── create_rfm ───────────────────────────────────────────────────────────

    /**
     * Books a measure (RFM) the same way the RFM form does: calendar event, opportunity
     * moved to Awaiting Site Measure, notices. Who gets notified (agreed default):
     * the estimator and any installer by email + text, as the form does; the PM and
     * the customer only when the user asks.
     */
    public function createRfm(User $user, ?AgentChat $chat, array $in): array
    {
        if (! $this->allowed($user, 'create rfms')) {
            return $this->denied('book measures (RFMs)');
        }

        $opp = Opportunity::with(['jobSiteCustomer', 'parentCustomer'])->find((int) ($in['opportunity_id'] ?? 0));
        if (! $opp) {
            throw new AgentToolValidationException('opportunity_id must be an existing opportunity. Find or create the job first.');
        }

        $when = $this->rfmTime($in['scheduled_at'] ?? null);
        $types = $this->flooringTypes($in['flooring_types'] ?? null);
        $estimator = $this->employee($in['estimator_name'] ?? null);
        $installer = $this->installer($in['installer_name'] ?? null);

        if (empty($in['confirmed_new'])) {
            $open = $opp->rfms()->with(['estimator', 'installer', 'opportunity'])->whereIn('status', ['pending', 'confirmed'])->get();
            if ($open->isNotEmpty()) {
                return [
                    'result' => [
                        'created' => false,
                        'reason' => 'already_booked',
                        'message' => 'This job already has an open measure. Ask the user whether to change that one (update_rfm) '
                            . 'or book another; only call again with confirmed_new=true if they want another.',
                        'open_measures' => $open->map(fn ($r) => $this->lookups->rfmPayload($r))->values()->all(),
                    ],
                    'cards' => $open->map(fn ($r) => $this->lookups->rfmCard($r))->values()->all(),
                    'summary' => 'create_rfm: held, open measure ' . $open->map(fn ($r) => "#{$r->id}")->implode(', '),
                ];
            }
        }

        // Site address defaults to the job site's, as the form pre-fills it
        $site = $opp->jobSiteCustomer ?? $opp->parentCustomer;
        $address = [
            'site_address' => $this->clean($in['site_address'] ?? null) ?? $site?->address,
            'site_address2' => array_key_exists('site_address', $in) ? null : $site?->address2,
            'site_city' => $this->clean($in['site_city'] ?? null) ?? (array_key_exists('site_address', $in) ? null : $site?->city),
            'site_province' => $this->clean($in['site_province'] ?? null) ?? (array_key_exists('site_address', $in) ? 'BC' : ($site?->province ?: 'BC')),
            'site_postal_code' => $this->clean($in['site_postal_code'] ?? null) ?? (array_key_exists('site_address', $in) ? null : $site?->postal_code),
        ];

        $oppBefore = ['requires_rfm' => $opp->getRawOriginal('requires_rfm'), 'status' => $opp->status];
        $notify = $this->rfmNotify($in, true, (bool) $installer);

        $rfm = $this->rfms->create($opp, [
            'estimator_id' => $estimator->id,
            'installer_id' => $installer?->id,
            'flooring_type' => $types,
            'scheduled_at' => $when->toDateTimeString(),
            ...$address,
            'special_instructions' => $this->clean($in['special_instructions'] ?? null),
        ], $notify);

        $rfm->refresh();
        $opp->refresh();
        $action = $this->actions->record($chat, $user, 'create_rfm', 'rfm', $rfm->id,
            ['opportunity' => $oppBefore],
            [
                ...$this->rfmSnapshot($rfm),
                '_meta' => [
                    'opportunity' => ['requires_rfm' => $opp->getRawOriginal('requires_rfm'), 'status' => $opp->status],
                    'notified' => array_keys(array_filter($notify)),
                ],
            ]);

        return [
            'result' => [
                'created' => true,
                'rfm_id' => $rfm->id,
                'measure' => $this->lookups->rfmPayload($rfm->load(['estimator', 'installer'])),
                'opportunity_status' => $opp->status,
                ...$this->notifiedList($notify, $rfm, 'booked'),
                'heads_up' => $this->estimatorClashes($rfm),
                'action_id' => $action->id,
            ],
            'cards' => [$this->withAction($this->lookups->rfmCard($rfm), $action)],
            'summary' => "create_rfm: #{$rfm->id} on opportunity #{$opp->id} at {$rfm->scheduled_at}",
        ];
    }

    // ── update_rfm ───────────────────────────────────────────────────────────

    public function updateRfm(User $user, ?AgentChat $chat, array $in): array
    {
        if (! $this->allowed($user, 'edit rfms')) {
            return $this->denied('edit measures (RFMs)');
        }

        $rfm = Rfm::with(['estimator', 'installer', 'opportunity'])->find((int) ($in['rfm_id'] ?? 0));
        if (! $rfm) {
            throw new AgentToolValidationException("There is no measure (RFM) #{$in['rfm_id']}. get_opportunity lists a job's measures with their ids.");
        }

        $changes = [];
        if (! empty($in['scheduled_at'])) {
            $changes['scheduled_at'] = $this->rfmTime($in['scheduled_at'])->toDateTimeString();
        }
        if (! empty($in['estimator_name'])) {
            $changes['estimator_id'] = $this->employee($in['estimator_name'])->id;
        }
        if (array_key_exists('installer_name', $in) && $in['installer_name'] !== null) {
            $changes['installer_id'] = in_array(mb_strtolower(trim($in['installer_name'])), ['', 'none', 'remove', 'no installer'], true)
                ? null
                : $this->installer($in['installer_name'])->id;
        }
        if (! empty($in['flooring_types'])) {
            $changes['flooring_type'] = $this->flooringTypes($in['flooring_types']);
        }
        foreach (['site_address', 'site_city', 'site_province', 'site_postal_code', 'special_instructions'] as $field) {
            if (array_key_exists($field, $in) && $in[$field] !== null) {
                $changes[$field] = $this->clean($in[$field]);
            }
        }

        $newStatus = null;
        if (! empty($in['status'])) {
            $newStatus = mb_strtolower(trim($in['status']));
            if (! in_array($newStatus, Rfm::STATUSES, true)) {
                throw new AgentToolValidationException('status must be one of: ' . implode(', ', Rfm::STATUSES) . '.');
            }
            if ($newStatus === $rfm->status) {
                $newStatus = null;
            }
        }

        // Only what actually changes
        $changes = array_filter($changes, function ($v, $k) use ($rfm) {
            if ($k === 'flooring_type') {
                return array_values((array) $rfm->flooring_type) !== array_values($v);
            }
            if ($k === 'scheduled_at') {
                return $rfm->scheduled_at->toDateTimeString() !== $v;
            }

            return (string) $rfm->getRawOriginal($k) !== (string) $v;
        }, ARRAY_FILTER_USE_BOTH);

        if (! $changes && ! $newStatus) {
            throw new AgentToolValidationException('Nothing to change: those values are already set.');
        }

        $before = $this->rfmSnapshot($rfm);

        // The edit form auto-ticks the estimator (and installer) when the visit itself moves or changes hands
        $keyChange = (bool) array_intersect(array_keys($changes), ['scheduled_at', 'estimator_id', 'installer_id', 'site_address', 'site_city', 'site_postal_code']);
        $notify = $this->rfmNotify($in, $keyChange, (bool) ($changes['installer_id'] ?? $rfm->installer_id));

        $changeList = [];
        if ($changes) {
            $changeList = $this->rfms->update($rfm, [...$this->rfmEditable($rfm), ...$changes], $changes ? $notify : []);
        }
        if ($newStatus) {
            $this->rfms->setStatus($rfm, $newStatus);
        }

        $rfm->refresh()->load(['estimator', 'installer']);
        $action = $this->actions->record($chat, $user, 'update_rfm', 'rfm', $rfm->id, $before, [
            ...$this->rfmSnapshot($rfm),
            '_meta' => ['notified' => $changes ? array_keys(array_filter($notify)) : []],
        ]);

        return [
            'result' => [
                'updated' => true,
                'rfm_id' => $rfm->id,
                'changed' => [...array_keys($changeList), ...($newStatus ? ['Status'] : [])],
                'now' => $this->lookups->rfmPayload($rfm),
                ...($changes ? $this->notifiedList($notify, $rfm, 'updated') : ['notified' => [], 'not_sent' => []]),
                'heads_up' => isset($changes['scheduled_at']) || isset($changes['estimator_id']) ? $this->estimatorClashes($rfm) : [],
                'action_id' => $action->id,
            ],
            'cards' => [$this->withAction($this->lookups->rfmCard($rfm), $action)],
            'summary' => "update_rfm(#{$rfm->id}): " . implode(', ', [...array_keys($changes), ...($newStatus ? ["status={$newStatus}"] : [])]),
        ];
    }

    /** The fields the RFM edit form always submits, so a partial change keeps the rest. */
    private function rfmEditable(Rfm $rfm): array
    {
        return [
            'estimator_id' => $rfm->estimator_id,
            'installer_id' => $rfm->installer_id,
            'flooring_type' => (array) $rfm->flooring_type,
            'scheduled_at' => $rfm->scheduled_at->toDateTimeString(),
            'site_address' => $rfm->site_address,
            'site_address2' => $rfm->site_address2,
            'site_city' => $rfm->site_city,
            'site_province' => $rfm->site_province,
            'site_postal_code' => $rfm->site_postal_code,
            'special_instructions' => $rfm->special_instructions,
        ];
    }

    /** Raw DB values, compared by Undo to tell whether someone has edited it since. */
    public function rfmSnapshot(Rfm $rfm): array
    {
        return collect(['estimator_id', 'installer_id', 'flooring_type', 'scheduled_at', 'site_address', 'site_city',
            'site_province', 'site_postal_code', 'special_instructions', 'status'])
            ->mapWithKeys(fn ($k) => [$k => $rfm->getRawOriginal($k)])->all();
    }

    private function rfmTime(?string $value): Carbon
    {
        $value = trim((string) $value);
        if ($value === '') {
            throw new AgentToolValidationException('scheduled_at is required: ask the user for the day and time of the measure.');
        }
        if (! preg_match('/\d{1,2}:\d{2}|\d\s*(am|pm)/i', $value)) {
            throw new AgentToolValidationException('A measure needs a time as well as a date. Ask the user what time.');
        }
        try {
            $when = Carbon::parse($value, config('app.timezone'));
        } catch (\Exception) {
            throw new AgentToolValidationException("\"{$value}\" isn't a date and time I can read. Use YYYY-MM-DD HH:MM.");
        }
        if ($when->isPast()) {
            throw new AgentToolValidationException('That time (' . $when->format('D M j, Y g:i A') . ') is in the past. Check the date with the user.');
        }

        return $when;
    }

    private function flooringTypes($value): array
    {
        $aliases = ['vinyl' => 'Vinyl / LVP', 'lvp' => 'Vinyl / LVP', 'lvt' => 'Vinyl / LVP', 'vinyl plank' => 'Vinyl / LVP',
            'sheet vinyl' => 'Vinyl / LVP', 'wood' => 'Hardwood', 'engineered' => 'Hardwood', 'engineered hardwood' => 'Hardwood',
            'cabinet' => 'Cabinets', 'kitchen cabinets' => 'Cabinets', 'carpets' => 'Carpet', 'tiles' => 'Tile'];

        $out = [];
        foreach ((array) $value as $v) {
            $key = mb_strtolower(trim((string) $v));
            $match = collect(Rfm::FLOORING_TYPES)->first(fn ($t) => mb_strtolower($t) === $key) ?? ($aliases[$key] ?? null);
            if (! $match) {
                throw new AgentToolValidationException("\"{$v}\" isn't a measure type. Use: " . implode(', ', Rfm::FLOORING_TYPES) . '.');
            }
            $out[] = $match;
        }

        if (! $out) {
            throw new AgentToolValidationException('Say what is being measured (' . implode(', ', Rfm::FLOORING_TYPES) . '). Ask the user if they didn\'t say.');
        }

        return array_values(array_unique($out));
    }

    private function installer(?string $name): ?Installer
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        $match = Installer::where('status', 'active')->get()
            ->filter(fn ($i) => str_contains(mb_strtolower($i->company_name . ' ' . $i->contact_name), mb_strtolower($name)));

        if ($match->count() === 1) {
            return $match->first();
        }

        throw new AgentToolValidationException($match->isEmpty()
            ? "No active installer matching \"{$name}\"."
            : "\"{$name}\" matches more than one installer: " . $match->pluck('company_name')->implode(', ') . '.');
    }

    /** $staff: notify the estimator (and installer) as the form would by default. */
    private function rfmNotify(array $in, bool $staff, bool $hasInstaller): array
    {
        $staff = $staff && ($in['notify_staff'] ?? true) !== false;

        return [
            'email_estimator' => $staff,
            'sms_estimator' => $staff,
            'email_installer' => $staff && $hasInstaller,
            'sms_installer' => $staff && $hasInstaller,
            'email_pm' => ! empty($in['notify_pm']),
            'sms_pm' => ! empty($in['notify_pm']),
            'sms_customer' => ! empty($in['notify_customer']),
        ];
    }

    /**
     * Who will really hear about it, after the admin settings and missing phone/email,
     * so the agent never says "I texted the customer" when texting is off.
     *
     * @return array{notified: string[], not_sent: string[]}
     */
    private function notifiedList(array $notify, Rfm $rfm, string $kind): array
    {
        $rfm->loadMissing(['estimator', 'installer', 'opportunity.projectManager', 'opportunity.jobSiteCustomer']);
        $mailOn = (bool) \App\Models\Setting::get('mail_notifications_enabled', '1');
        $smsOn = (bool) \App\Models\Setting::get('sms_enabled', '0') && (bool) \App\Models\Setting::get("sms_notify_rfm_{$kind}");
        $smsTo = array_filter(explode(',', \App\Models\Setting::get("sms_rfm_{$kind}_to", 'estimator,pm,installer')));
        $pm = $rfm->opportunity?->projectManager;
        $customer = $rfm->opportunity?->jobSiteCustomer;

        $people = [
            'estimator' => ['email' => $rfm->estimator?->email, 'phone' => $rfm->estimator?->phone, 'label' => 'estimator'],
            'installer' => ['email' => $rfm->installer?->email, 'phone' => $rfm->installer?->mobile ?: $rfm->installer?->phone, 'label' => 'installer'],
            'pm' => ['email' => $pm?->email, 'phone' => $pm?->mobile, 'label' => 'project manager'],
        ];

        $sent = [];
        $notSent = [];
        foreach ($people as $key => $p) {
            $how = [];
            if (! empty($notify["email_{$key}"])) {
                if (! $mailOn) {
                    $notSent[] = "{$p['label']} email: email notifications are turned off";
                } elseif (! $p['email']) {
                    $notSent[] = "{$p['label']} email: no email address on file";
                } else {
                    $how[] = 'email';
                }
            }
            if (! empty($notify["sms_{$key}"])) {
                if (! $smsOn || ! in_array($key, $smsTo, true)) {
                    $notSent[] = "{$p['label']} text: texting for measures is turned off in settings";
                } elseif (! $p['phone']) {
                    $notSent[] = "{$p['label']} text: no phone number on file";
                } else {
                    $how[] = 'text';
                }
            }
            if ($how) {
                $sent[] = "{$p['label']} (" . implode(' + ', $how) . ')';
            }
        }

        if (! empty($notify['sms_customer'])) {
            if (! $smsOn || ! in_array('customer', $smsTo, true)) {
                $notSent[] = 'customer text: texting customers about measures is turned off in settings';
            } elseif ($customer?->sms_opted_out) {
                $notSent[] = 'customer text: the customer has opted out of texts';
            } elseif (! ($customer?->mobile ?? $customer?->phone)) {
                $notSent[] = 'customer text: no phone number on file';
            } else {
                $sent[] = 'customer (text)';
            }
        }

        return ['notified' => $sent, 'not_sent' => $notSent];
    }

    /** Other open measures for the same estimator within two hours. */
    private function estimatorClashes(Rfm $rfm): array
    {
        return Rfm::with('opportunity.jobSiteCustomer', 'opportunity.parentCustomer')
            ->where('estimator_id', $rfm->estimator_id)
            ->where('id', '<>', $rfm->id)
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereBetween('scheduled_at', [$rfm->scheduled_at->copy()->subMinutes(119), $rfm->scheduled_at->copy()->addMinutes(119)])
            ->get()
            ->map(fn ($r) => 'The estimator already has a measure at ' . $r->scheduled_at->format('g:i A')
                . ' for ' . ($r->opportunity?->jobSiteOrParentName() ?: "RFM #{$r->id}") . '.')
            ->all();
    }

    private function clean($v): ?string
    {
        return is_string($v) ? (trim($v) ?: null) : null;
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    private function status(string $status): string
    {
        foreach (self::STATUSES as $s) {
            if (strcasecmp($s, trim($status)) === 0) {
                return $s;
            }
        }
        throw new AgentToolValidationException('status must be one of: ' . implode(', ', self::STATUSES) . '.');
    }

    /** Project managers belong to the parent customer (e.g. a restoration company's PMs). */
    private function projectManager(?Customer $parent, ?string $name): ?ProjectManager
    {
        $name = trim((string) $name);
        if ($name === '') {
            return null;
        }

        $pms = ProjectManager::where('customer_id', $parent?->id)->get();
        $match = $pms->filter(fn ($pm) => str_contains(mb_strtolower($pm->name), mb_strtolower($name)));

        if ($match->count() === 1) {
            return $match->first();
        }

        $list = $pms->pluck('name')->implode(', ') ?: 'none on file';
        throw new AgentToolValidationException($match->isEmpty()
            ? "No project manager matching \"{$name}\" for this customer. Their PMs: {$list}."
            : "\"{$name}\" matches more than one PM: " . $match->pluck('name')->implode(', ') . '.');
    }

    /** Salesperson: defaults to Marco Bruni (agreed with Richard) unless the user names someone. */
    private function salesPerson(?string $name): Employee
    {
        return $this->employee($name);
    }

    /** An employee by name; Marco Bruni when none is given (he does most sales and measures). */
    private function employee(?string $name): Employee
    {
        $name = trim((string) $name);

        if ($name === '') {
            $marco = Employee::where('first_name', 'Marco')->where('last_name', 'Bruni')->first() ?? Employee::find(2);
            if (! $marco) {
                throw new AgentToolValidationException('Couldn\'t find the default (Marco Bruni). Ask the user who it should be.');
            }

            return $marco;
        }

        $match = Employee::where('status', '<>', 'terminated')->get()
            ->filter(fn ($e) => str_contains(mb_strtolower($e->first_name . ' ' . $e->last_name), mb_strtolower($name)));

        if ($match->count() === 1) {
            return $match->first();
        }

        throw new AgentToolValidationException($match->isEmpty()
            ? "No employee matching \"{$name}\"."
            : "\"{$name}\" matches more than one employee: " . $match->map(fn ($e) => $this->employeeName($e))->implode(', ') . '.');
    }

    private function employeeName(?Employee $e): ?string
    {
        return $e ? trim($e->first_name . ' ' . $e->last_name) : null;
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
