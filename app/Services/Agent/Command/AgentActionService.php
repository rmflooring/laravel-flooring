<?php

namespace App\Services\Agent\Command;

use App\Models\AgentAction;
use App\Models\AgentChat;
use App\Models\Customer;
use App\Models\Opportunity;
use App\Models\User;
use App\Services\Agent\AgentToolValidationException;
use Illuminate\Support\Facades\DB;

/**
 * Records what the Agent page creates or changes, and undoes it.
 *
 * Undo rules (agreed with Richard):
 *   - a created opportunity can be undone only while nothing hangs off it
 *     (no measures, estimates, sales, POs, notes, documents, texts...);
 *   - a created customer only while nothing uses it (no opportunity, job site under it,
 *     measures, sales, payments, contacts...);
 *   - an update only while the fields it changed still hold the agent's values, so a
 *     later edit by a person is never silently overwritten.
 * Only the person whose chat did it can undo it.
 */
class AgentActionService
{
    /** Tables holding an opportunity_id that would be orphaned by deleting one. */
    private const OPPORTUNITY_REFERENCES = [
        'rfms' => 'opportunity_id',
        'estimates' => 'opportunity_id',
        'sales' => 'opportunity_id',
        'purchase_orders' => 'opportunity_id',
        'opportunity_documents' => 'opportunity_id',
        'opportunity_notes' => 'opportunity_id',
        'opportunity_shares' => 'opportunity_id',
        'showroom_visits' => 'opportunity_id',
        'sms_conversations' => 'opportunity_id',
        'flooring_sign_offs' => 'opportunity_id',
        'review_requests' => 'opportunity_id',
        'incoming_leads' => 'opportunity_id',
    ];

    /** Tables pointing at a customer. */
    private const CUSTOMER_REFERENCES = [
        'customers' => 'parent_id',
        'opportunities' => ['parent_customer_id', 'job_site_customer_id'],
        'rfms' => ['parent_customer_id', 'job_site_customer_id'],
        'sales' => 'customer_id',
        'customer_contacts' => 'customer_id',
        'customer_credits' => 'customer_id',
        'customer_payments' => 'customer_id',
        'project_managers' => 'customer_id',
        'quick_returns' => 'customer_id',
        'sample_checkouts' => 'customer_id',
        'showroom_visits' => 'customer_id',
        'sms_conversations' => 'customer_id',
    ];

    private const LABELS = [
        'rfms' => 'a measure', 'estimates' => 'an estimate', 'sales' => 'a sale',
        'purchase_orders' => 'a purchase order', 'opportunity_documents' => 'documents',
        'opportunity_notes' => 'notes', 'opportunity_shares' => 'a share link',
        'showroom_visits' => 'a showroom visit', 'sms_conversations' => 'text messages',
        'flooring_sign_offs' => 'a sign-off', 'review_requests' => 'a review request',
        'incoming_leads' => 'a web lead', 'customers' => 'job sites under it',
        'opportunities' => 'an opportunity', 'customer_contacts' => 'contacts',
        'customer_credits' => 'credits', 'customer_payments' => 'payments',
        'project_managers' => 'project managers', 'quick_returns' => 'returns',
        'sample_checkouts' => 'sample checkouts',
    ];

    public function record(?AgentChat $chat, User $user, string $action, string $type, int $id, ?array $before, array $after): AgentAction
    {
        return AgentAction::create([
            'agent_chat_id' => $chat?->id,
            'user_id' => $user->id,
            'action' => $action,
            'subject_type' => $type,
            'subject_id' => $id,
            'before' => $before,
            'after' => $after,
        ]);
    }

    /** Why this can't be undone right now, or null if it can. */
    public function blockedReason(AgentAction $action): ?string
    {
        if ($action->undone_at) {
            return 'Already undone.';
        }

        switch ($action->action) {
            case 'create_opportunity':
                if (! Opportunity::whereKey($action->subject_id)->exists()) {
                    return 'That opportunity no longer exists.';
                }

                return $this->usedBy(self::OPPORTUNITY_REFERENCES, $action->subject_id, 'the opportunity');

            case 'create_customer':
                if (! Customer::whereKey($action->subject_id)->exists()) {
                    return 'That customer no longer exists.';
                }

                return $this->usedBy(self::CUSTOMER_REFERENCES, $action->subject_id, 'the customer');

            case 'update_opportunity':
                $opp = Opportunity::find($action->subject_id);
                if (! $opp) {
                    return 'That opportunity no longer exists.';
                }
                foreach ($action->after ?? [] as $field => $value) {
                    if ((string) $opp->getRawOriginal($field) !== (string) $value) {
                        return 'Someone has changed that opportunity since, so undoing could overwrite their edit.';
                    }
                }

                return null;
        }

        return 'This action can\'t be undone.';
    }

    public function undo(AgentAction $action, User $user): string
    {
        if ($action->user_id !== $user->id) {
            throw new AgentToolValidationException('Only the person who made this change can undo it.');
        }

        if ($reason = $this->blockedReason($action)) {
            throw new AgentToolValidationException("Can't undo: {$reason}");
        }

        DB::transaction(function () use ($action, $user) {
            match ($action->action) {
                'create_opportunity' => $this->deleteOpportunity($action->subject_id),
                'create_customer' => Customer::whereKey($action->subject_id)->delete(),
                'update_opportunity' => Opportunity::findOrFail($action->subject_id)->update($action->before ?? []),
            };

            $action->update(['undone_at' => now(), 'undone_by' => $user->id]);
        });

        return match ($action->action) {
            'create_opportunity' => 'Opportunity deleted.',
            'create_customer' => 'Customer deleted.',
            'update_opportunity' => 'Changes reverted.',
        };
    }

    private function deleteOpportunity(int $id): void
    {
        // Email-agent tasks can point at an opportunity; detach rather than block.
        DB::table('agent_tasks')->where('opportunity_id', $id)->update(['opportunity_id' => null]);
        Opportunity::whereKey($id)->delete();
    }

    private function usedBy(array $references, int $id, string $what): ?string
    {
        $found = [];
        foreach ($references as $table => $columns) {
            $hit = DB::table($table)->where(function ($q) use ($columns, $id) {
                foreach ((array) $columns as $col) {
                    $q->orWhere($col, $id);
                }
            })->exists();

            if ($hit) {
                $found[] = self::LABELS[$table] ?? $table;
            }
        }

        return $found ? ucfirst($what) . ' is already in use (' . implode(', ', $found) . ').' : null;
    }
}
