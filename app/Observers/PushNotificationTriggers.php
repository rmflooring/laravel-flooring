<?php

namespace App\Observers;

use App\Models\IncomingLead;
use App\Models\Rfm;
use App\Models\SmsMessage;
use App\Models\WorkOrder;
use App\Services\PushNotificationService;
use Illuminate\Support\Facades\Log;

/**
 * Model events that send mobile app push notifications. Registered in
 * AppServiceProvider. Hooked on the models rather than controllers so every path
 * (web, mobile, API, agent, imports) triggers them. Never lets a push problem
 * break the save that triggered it.
 *
 * Appointment reminders are sent by the push:send-reminders command instead.
 */
class PushNotificationTriggers
{
    public static function register(): void
    {
        SmsMessage::created(fn (SmsMessage $m) => self::safely(fn () => self::smsReceived($m)));
        IncomingLead::created(fn (IncomingLead $l) => self::safely(fn () => self::leadReceived($l)));
        \App\Models\Message::created(fn (\App\Models\Message $m) => self::safely(fn () => self::internalMessage($m)));

        Rfm::created(fn (Rfm $rfm) => self::safely(fn () => self::rfmAssigned($rfm, true, true)));
        Rfm::updating(function (Rfm $rfm) {
            // A new time gets a fresh reminder
            if ($rfm->isDirty('scheduled_at')) {
                $rfm->push_reminder_sent_at = null;
            }
        });
        Rfm::updated(fn (Rfm $rfm) => self::safely(fn () => self::rfmAssigned(
            $rfm,
            $rfm->wasChanged('estimator_id'),
            $rfm->wasChanged('installer_id'),
        )));

        \App\Models\ShowroomVisit::updating(function (\App\Models\ShowroomVisit $visit) {
            if ($visit->isDirty('scheduled_at')) {
                $visit->push_reminder_sent_at = null;
            }
        });

        WorkOrder::created(fn (WorkOrder $wo) => self::safely(fn () => self::workOrderAssigned($wo)));
        WorkOrder::updated(function (WorkOrder $wo) {
            if ($wo->wasChanged('installer_id')) {
                self::safely(fn () => self::workOrderAssigned($wo));
            }
        });
    }

    private static function push(): PushNotificationService
    {
        return app(PushNotificationService::class);
    }

    private static function safely(callable $fn): void
    {
        try {
            $fn();
        } catch (\Throwable $e) {
            Log::warning('[Push] Trigger failed: ' . $e->getMessage());
        }
    }

    /** Recipients for an assignment, minus whoever made the change themselves. */
    private static function others(array $users): array
    {
        $me = auth()->id();

        return array_values(array_filter($users, fn ($u) => $u && $u->id !== $me));
    }

    private static function smsReceived(SmsMessage $message): void
    {
        if ($message->direction !== 'inbound') {
            return;
        }

        $conversation = $message->conversation;
        $from         = $conversation?->displayName() ?? 'Unknown number';
        $text         = trim((string) $message->body) !== '' ? $message->body : '(picture message)';

        self::push()->notifyEveryone(
            'sms',
            'SMS from ' . $from,
            $text,
            $conversation ? route('mobile.sms.show', $conversation) : route('mobile.sms.index'),
            'sms-' . ($conversation?->id ?? 'new'), // one notification per conversation, replaced as new texts arrive
        );
    }

    /** An internal message: everyone else in the conversation. */
    private static function internalMessage(\App\Models\Message $message): void
    {
        $thread = $message->thread;
        if (! $thread) {
            return;
        }

        $recipients = $thread->participants()->where('users.id', '<>', $message->sender_id)->get();
        if ($recipients->isEmpty()) {
            return;
        }

        $sender = $message->sender?->name ?? 'Someone';
        $body   = \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', trim((string) $message->body)), 140);

        self::push()->notifyUsers(
            $recipients,
            'messages',
            $sender . ($thread->subject ? ': ' . $thread->subject : ''),
            $body,
            route('mobile.messages.show', $thread),
            'msg-' . $thread->id, // one notification per conversation, replaced by newer messages
        );
    }

    private static function leadReceived(IncomingLead $lead): void
    {
        $details = collect([$lead->service_type ?: $lead->project_type, $lead->city, $lead->source])
            ->filter()->implode(' · ');

        self::push()->notifyEveryone(
            'leads',
            'New lead: ' . ($lead->name ?: 'Unknown'),
            $details ?: 'A new lead came in.',
            route('pages.leads.show', $lead),
            'lead-' . $lead->id,
        );
    }

    private static function rfmAssigned(Rfm $rfm, bool $estimatorChanged, bool $installerChanged): void
    {
        if (! $estimatorChanged && ! $installerChanged) {
            return;
        }

        if (in_array($rfm->status, ['completed', 'cancelled'], true)) {
            return;
        }

        $push       = self::push();
        $recipients = self::others([
            $estimatorChanged ? $push->userForEmployee($rfm->estimator_id) : null,
            $installerChanged ? $push->userForInstaller($rfm->installer_id) : null,
        ]);

        if (! $recipients) {
            return;
        }

        $push->notifyUsers(
            $recipients,
            'rfm_assigned',
            'RFM assigned to you',
            self::rfmSummary($rfm),
            route('mobile.rfms.show', $rfm),
            'rfm-' . $rfm->id,
        );
    }

    private static function workOrderAssigned(WorkOrder $wo): void
    {
        $push      = self::push();
        $installer = self::others([$push->userForInstaller($wo->installer_id)]);

        if (! $installer) {
            return;
        }

        $when = $wo->scheduled_date
            ? \Carbon\Carbon::parse($wo->scheduled_date)->format('D M j') . ($wo->scheduled_time ? ' ' . \Carbon\Carbon::parse($wo->scheduled_time)->format('g:i A') : '')
            : 'Date to be confirmed';

        $push->notifyUsers(
            $installer,
            'work_order_assigned',
            'Work order ' . ($wo->wo_number ? '#' . $wo->wo_number . ' ' : '') . 'assigned to you',
            $when,
            route('installer.dashboard'),
            'wo-' . $wo->id,
        );
    }

    /** "Smith Residence · Tue Dec 9 10:00 AM · Coquitlam" — shared with the reminder command. */
    public static function rfmSummary(Rfm $rfm): string
    {
        $customer = $rfm->jobSiteCustomer?->company_name ?: $rfm->jobSiteCustomer?->name
            ?: $rfm->parentCustomer?->company_name ?: $rfm->parentCustomer?->name;

        return collect([
            $customer,
            $rfm->scheduled_at ? \Carbon\Carbon::parse($rfm->scheduled_at)->format('D M j g:i A') : null,
            $rfm->site_city,
        ])->filter()->implode(' · ') ?: 'RFM #' . $rfm->id;
    }
}
