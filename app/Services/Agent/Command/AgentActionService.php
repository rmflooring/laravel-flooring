<?php

namespace App\Services\Agent\Command;

use App\Models\AgentAction;
use App\Models\AgentChat;
use App\Models\Customer;
use App\Models\Estimate;
use App\Models\Opportunity;
use App\Models\OpportunityDocument;
use App\Models\OpportunityNote;
use App\Models\Rfm;
use App\Models\User;
use App\Services\Agent\AgentToolValidationException;
use App\Services\MediaThumbnailService;
use App\Services\RfmBookingService;
use Illuminate\Support\Facades\Storage;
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
 *   - a booked measure (RFM) only while nobody has edited it and it isn't done; the job's
 *     requires-measure flag and status go back too if the booking was what changed them;
 *   - a measure change: the old values go back and the same people are notified again.
 *   - attached files: removed from the job for good (they're still in the chat to attach again);
 *   - a note: deleted, unless someone has edited it since.
 *   - a started estimate: deleted (rooms and lines too) while it's still the untouched
 *     draft the agent made: nobody has saved it, sent it, revised it or made a sale from it.
 *   - a purchase order: deleted (with its lines and pickup calendar event) while it's still
 *     Pending, unsent and untouched: nobody has edited, sent, received or billed it.
 *   Both are hard deletes, so undoing them doesn't then block undoing the job they were on.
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

                return $this->editedSince($opp, $action->after) ? 'Someone has changed that opportunity since, so undoing could overwrite their edit.' : null;

            case 'create_rfm':
            case 'update_rfm':
                $rfm = Rfm::find($action->subject_id);
                if (! $rfm) {
                    return 'That measure no longer exists.';
                }
                if ($this->editedSince($rfm, $action->after)) {
                    return 'Someone has changed that measure since, so undoing could overwrite their edit.';
                }
                if ($action->action === 'create_rfm' && $rfm->status === 'completed') {
                    return 'The measure has been done.';
                }

                return null;

            case 'attach_files':
                if (! OpportunityDocument::whereIn('id', $action->after['document_ids'] ?? [])->exists()) {
                    return 'Those files have already been removed from the job.';
                }

                return null;

            case 'create_estimate':
                $estimate = Estimate::find($action->subject_id);
                if (! $estimate) {
                    return 'That estimate no longer exists.';
                }
                if (DB::table('sales')->where('source_estimate_id', $estimate->id)->exists()) {
                    return 'A sale has been made from that estimate.';
                }
                if (Estimate::where('parent_estimate_id', $estimate->id)->exists() || DB::table('estimate_follow_ups')->where('estimate_id', $estimate->id)->exists()) {
                    return 'That estimate has revisions or follow-ups now.';
                }

                return $this->editedSince($estimate, $action->after) ? 'Someone has worked on that estimate since, so it stays.' : null;

            case 'create_purchase_order':
                $po = \App\Models\PurchaseOrder::find($action->subject_id);
                if (! $po) {
                    return 'That purchase order no longer exists.';
                }
                if ($po->status !== 'pending' || $po->sent_at) {
                    return 'That purchase order has been sent or ordered.';
                }
                foreach (['inventory_receipts' => 'received against', 'bills' => 'billed', 'inventory_returns' => 'returned against', 'purchase_order_documents' => 'given documents'] as $table => $what) {
                    if (DB::table($table)->where('purchase_order_id', $po->id)->exists()) {
                        return "That purchase order has been {$what}.";
                    }
                }

                return $this->editedSince($po, $action->after) ? 'Someone has edited that purchase order since, so it stays.' : null;

            case 'allocate_inventory':
                $allocations = \App\Models\InventoryAllocation::whereIn('id', $action->after['allocation_ids'] ?? [])->get();
                if ($allocations->isEmpty()) {
                    return 'That stock has already been taken off the sale.';
                }
                $moved = \App\Models\PickTicketItem::whereIn('inventory_allocation_id', $allocations->pluck('id'))
                    ->whereHas('pickTicket', fn ($q) => $q->whereNotIn('status', ['pending', 'ready']))
                    ->exists();

                return $moved ? 'The warehouse has already picked or delivered that stock.' : null;

            case 'create_rfc':
                $rfc = \App\Models\CustomerReturn::find($action->subject_id);
                if (! $rfc) {
                    return 'That RFC has already been deleted.';
                }

                return $rfc->status !== 'draft' ? 'That RFC has been received into inventory.' : null;

            case 'add_note':
                $note = OpportunityNote::find($action->subject_id);
                if (! $note) {
                    return 'That note has already been deleted.';
                }

                return $this->editedSince($note, $action->after) ? 'Someone has edited that note since.' : null;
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

        $message = DB::transaction(function () use ($action, $user) {
            $message = match ($action->action) {
                'create_opportunity' => $this->deleteOpportunity($action->subject_id),
                'create_customer' => $this->deleteCustomer($action->subject_id),
                'update_opportunity' => $this->revertOpportunity($action),
                'create_rfm' => $this->undoCreateRfm($action),
                'update_rfm' => $this->undoUpdateRfm($action),
                'attach_files' => $this->detachFiles($action),
                'add_note' => $this->deleteNote($action->subject_id),
                'create_estimate' => $this->deleteEstimate($action->subject_id),
                'create_purchase_order' => $this->deletePurchaseOrder($action->subject_id),
                'allocate_inventory' => $this->releaseAllocations($action),
                'create_rfc' => $this->deleteRfc($action->subject_id),
            };

            $action->update(['undone_at' => now(), 'undone_by' => $user->id]);

            return $message;
        });

        return $message;
    }

    /** Whether any field the agent set no longer holds the agent's value. */
    private function editedSince($model, ?array $after): bool
    {
        foreach ($after ?? [] as $field => $value) {
            if (str_starts_with($field, '_')) {
                continue;
            }
            if ((string) $model->getRawOriginal($field) !== (string) $value) {
                return true;
            }
        }

        return false;
    }

    private function undoCreateRfm(AgentAction $action): string
    {
        $rfm = Rfm::findOrFail($action->subject_id);
        $opp = $rfm->opportunity;

        app(RfmBookingService::class)->forceDelete($rfm);

        // Put the job back as it was, unless someone has moved it on since
        $setByBooking = $action->after['_meta']['opportunity'] ?? null;
        $before = $action->before['opportunity'] ?? null;
        if ($opp && $before && $setByBooking
            && (string) $opp->getRawOriginal('requires_rfm') === (string) $setByBooking['requires_rfm']
            && $opp->status === $setByBooking['status']
            && ! $opp->rfms()->whereIn('status', ['pending', 'confirmed'])->exists()) {
            $opp->update($before);
        }

        $notified = $action->after['_meta']['notified'] ?? [];

        return 'Measure deleted.' . ($notified ? ' The booking notice already went out, so let the estimator know it\'s off.' : '');
    }

    private function undoUpdateRfm(AgentAction $action): string
    {
        $rfm = Rfm::with('opportunity')->findOrFail($action->subject_id);
        $before = collect($action->before ?? [])->except('status')->all();
        $before['flooring_type'] = json_decode($before['flooring_type'] ?? '[]', true) ?: [];

        // Whoever heard about the change hears about it being put back
        $notified = array_fill_keys($action->after['_meta']['notified'] ?? [], true);
        $service = app(RfmBookingService::class);
        $service->update($rfm, $before, $notified);

        if (($action->before['status'] ?? null) && $action->before['status'] !== $rfm->status) {
            $service->setStatus($rfm, $action->before['status']);
        }

        return 'Measure changes reverted.' . ($notified ? ' The same people were notified of the change back.' : '');
    }

    private function detachFiles(AgentAction $action): string
    {
        $docs = OpportunityDocument::withTrashed()->whereIn('id', $action->after['document_ids'] ?? [])->get();
        foreach ($docs as $doc) {
            // Same as "delete permanently" on the Documents tab
            if ($doc->disk && $doc->path) {
                Storage::disk($doc->disk)->delete($doc->path);
            }
            MediaThumbnailService::deleteFiles($doc);
            $doc->forceDelete();
        }
        $count = $docs->count();

        return $count === 1 ? 'File removed from the job.' : "{$count} files removed from the job.";
    }

    private function deleteEstimate(int $id): string
    {
        $estimate = Estimate::findOrFail($id);
        DB::table('estimate_items')->where('estimate_id', $id)->delete();
        DB::table('estimate_rooms')->where('estimate_id', $id)->delete();
        $estimate->delete();

        return "Estimate {$estimate->estimate_number} deleted.";
    }

    private function deletePurchaseOrder(int $id): string
    {
        $po = \App\Models\PurchaseOrder::findOrFail($id);
        app(\App\Http\Controllers\Pages\PurchaseOrderController::class)->cancelCalendarEvent($po);
        $po->forceDelete(); // lines go with it (cascade)

        return "Purchase order {$po->po_number} deleted.";
    }

    /** Same as removing an allocation on the Sale Status page: the pick ticket line stays, unlinked, and the stock is free again. */
    private function releaseAllocations(AgentAction $action): string
    {
        $allocations = \App\Models\InventoryAllocation::whereIn('id', $action->after['allocation_ids'] ?? [])->get();
        foreach ($allocations as $allocation) {
            \App\Models\PickTicketItem::where('inventory_allocation_id', $allocation->id)->update(['inventory_allocation_id' => null]);
            $allocation->delete();
        }
        $count = $allocations->count();

        return ($count === 1 ? 'Allocation' : "{$count} allocations") . ' removed; the stock is available again.';
    }

    /** A draft RFC has no inventory receipts, so it goes completely (as "delete permanently" on the RFC list). */
    private function deleteRfc(int $id): string
    {
        $rfc = \App\Models\CustomerReturn::withTrashed()->findOrFail($id);
        $rfc->items()->delete();
        $rfc->forceDelete();

        return "RFC {$rfc->rfc_number} deleted.";
    }

    private function deleteNote(int $id): string
    {
        OpportunityNote::withTrashed()->whereKey($id)->first()?->forceDelete();

        return 'Note deleted.';
    }

    private function deleteCustomer(int $id): string
    {
        Customer::whereKey($id)->delete();

        return 'Customer deleted.';
    }

    private function revertOpportunity(AgentAction $action): string
    {
        Opportunity::findOrFail($action->subject_id)->update($action->before ?? []);

        return 'Changes reverted.';
    }

    private function deleteOpportunity(int $id): string
    {
        // Email-agent tasks can point at an opportunity; detach rather than block.
        DB::table('agent_tasks')->where('opportunity_id', $id)->update(['opportunity_id' => null]);
        Opportunity::whereKey($id)->delete();

        return 'Opportunity deleted.';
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
