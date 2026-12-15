<?php

namespace App\Services\Agent\Command;

use App\Models\AgentChat;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Opportunity;
use App\Models\ProjectManager;
use App\Models\User;
use App\Services\Agent\AgentToolValidationException;
use App\Services\OpportunityFolderService;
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
    ) {}

    // ── create_customer ──────────────────────────────────────────────────────

    public function createCustomer(User $user, AgentChat $chat, array $in): array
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

    public function createOpportunity(User $user, AgentChat $chat, array $in): array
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

    public function updateOpportunity(User $user, AgentChat $chat, array $in): array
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

    /** Defaults to Marco Bruni (agreed with Richard) unless the user names someone. */
    private function salesPerson(?string $name): Employee
    {
        $name = trim((string) $name);

        if ($name === '') {
            $marco = Employee::where('first_name', 'Marco')->where('last_name', 'Bruni')->first() ?? Employee::find(2);
            if (! $marco) {
                throw new AgentToolValidationException('Couldn\'t find the default salesperson (Marco). Ask the user who the salesperson is.');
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
