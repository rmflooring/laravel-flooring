<?php

namespace App\Services\Agent;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Who may do what through the agent: the Agent page and agent@ email.
 *
 * An action is allowed when an admin has ticked it for one of the person's roles in
 * AI Agent Settings AND the person has the normal Floor Manager permission for it, so the
 * agent can never do more than the person could do on the screens themselves. Admins
 * can always do everything. Every tool call goes through here; Claude deciding to call
 * a tool is never permission.
 */
class AgentAccessGate
{
    /** action => [label for the settings grid, FM permission it also needs] */
    public const ACTIONS = [
        'look_up' => ['Use the agent and look up customers and jobs', 'view opportunities'],
        'create_customers' => ['Create customers', 'create customers'],
        'create_opportunities' => ['Create jobs (opportunities)', 'create opportunities'],
        'update_opportunities' => ['Change jobs: status, job number, PM, salesperson', 'edit opportunities'],
        'book_measures' => ['Book measures (RFMs)', 'create rfms'],
        'change_measures' => ['Change measures: reschedule, confirm, cancel', 'edit rfms'],
        'attach_files' => ['Attach files and photos to jobs', 'create documents'],
        'add_notes' => ['Add notes and log calls or emails', 'view opportunities'],
        'start_estimates' => ['Start draft estimates', 'create estimates'],
        'create_purchase_orders' => ['Create purchase orders (not sent to the vendor)', 'create purchase orders'],
        'allocate_inventory' => ['Check material coverage and allocate stock from inventory', 'view sale status'],
        'create_rfcs' => ['Create RFCs (returns from the customer) and receive them into inventory', 'create rfcs'],
        'ask_data' => ['Ask questions about the business data: sales, products, jobs, money', 'view reports'],
    ];

    /** Tool name => the action(s) it needs, for both the Agent page and the email agent. */
    public const TOOL_ACTIONS = [
        // Agent page
        'find_customer' => ['look_up'],
        'find_opportunity' => ['look_up'],
        'list_customer_opportunities' => ['look_up'],
        'get_opportunity' => ['look_up'],
        'create_customer' => ['create_customers'],
        'create_opportunity' => ['create_opportunities'],
        'update_opportunity' => ['update_opportunities'],
        'create_rfm' => ['book_measures'],
        'update_rfm' => ['change_measures'],
        'attach_files' => ['attach_files'],
        'add_note' => ['add_notes'],
        'search_estimate_catalog' => ['start_estimates'],
        'create_estimate' => ['start_estimates'],
        'list_materials_to_order' => ['create_purchase_orders'],
        'create_purchase_order' => ['create_purchase_orders'],
        'search_stock_catalog' => ['create_purchase_orders'],
        'create_stock_purchase_order' => ['create_purchase_orders'],
        'check_material_coverage' => ['allocate_inventory'],
        'allocate_from_inventory' => ['allocate_inventory'],
        'list_returnable_material' => ['create_rfcs'],
        'create_rfc' => ['create_rfcs'],
        'receive_rfc' => ['create_rfcs'],
        'describe_data' => ['ask_data'],
        'run_query' => ['ask_data'],
        // Email agent (create_opportunity there can also create the job site customer)
        'check_status' => ['look_up'],
        'attach_images' => ['attach_files'],
        'attach_document' => ['attach_files'],
        'log_communication' => ['add_notes'],
    ];

    /** Tools that change nothing and need no permission (asking a question, undoing your own change). */
    public const FREE_TOOLS = ['undo_action', 'request_clarification', 'no_actionable_intent'];

    /** @var array<string, array<string, bool>> cached per request: user id => action => allowed */
    private array $cache = [];

    public function can(?User $user, string $action): bool
    {
        if (! $user) {
            return false;
        }
        if ($user->hasRole('admin')) {
            return true;
        }

        return $this->cache[$user->id][$action] ??= $this->check($user, $action);
    }

    /**
     * Why this person may not use this tool, or null if they may.
     *
     * @param  string  $channel  'command' (Agent page) or 'email'
     */
    public function refusal(?User $user, string $tool, string $channel = 'command'): ?string
    {
        if (in_array($tool, self::FREE_TOOLS, true)) {
            return null;
        }
        if (! $user) {
            return 'The sender does not have a Floor Manager account, so the agent can\'t act for them.';
        }

        $actions = self::TOOL_ACTIONS[$tool] ?? null;
        if ($actions === null) {
            return null; // unknown tools are refused by the caller anyway
        }
        if ($channel === 'email' && $tool === 'create_opportunity') {
            $actions[] = 'create_customers';
        }

        foreach ($actions as $action) {
            if (! $this->can($user, $action)) {
                return "{$user->name} isn't allowed to " . lcfirst(self::ACTIONS[$action][0])
                    . ' through the agent. An admin can change this in AI Agent Settings.';
            }
        }

        return null;
    }

    /** Labels of what this person can't do, for the agent's instructions. */
    public function deniedLabels(User $user): array
    {
        return collect(self::ACTIONS)
            ->filter(fn ($def, $action) => ! $this->can($user, $action))
            ->map(fn ($def) => $def[0])
            ->values()
            ->all();
    }

    /** role => action => allowed, for the settings grid. */
    public function matrix(): array
    {
        $grid = [];
        foreach (DB::table('agent_access')->get() as $row) {
            $grid[$row->role][$row->action] = (bool) $row->allowed;
        }

        return $grid;
    }

    private function check(User $user, string $action): bool
    {
        [, $permission] = self::ACTIONS[$action] ?? [null, null];
        if (! $permission || ! $user->can($permission)) {
            return false;
        }

        $roles = $user->getRoleNames()->all();

        return $roles && DB::table('agent_access')
            ->whereIn('role', $roles)
            ->where('action', $action)
            ->where('allowed', true)
            ->exists();
    }
}
