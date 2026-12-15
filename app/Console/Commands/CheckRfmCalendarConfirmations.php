<?php

namespace App\Console\Commands;

use App\Models\MicrosoftAccount;
use App\Models\Rfm;
use App\Models\Setting;
use App\Services\GraphCalendarService;
use App\Services\GraphMailService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Marks pending RFMs confirmed once the estimator has accepted.
 *
 * The estimator gets two invites for one RFM, and accepting either counts:
 *   1. the Outlook meeting on the "RM – RFM/Measures" calendar — we ask Microsoft for
 *      the estimator's response on that event (works however he replies, and whether or
 *      not anyone has read the reply email);
 *   2. the emailed .ics invite from reception@ (when "RFM email calendar invite" is on) —
 *      the "Accepted:" reply lands in reception@, matched by our UID rfm-{id}@rmflooring.ca.
 *      Only unread replies are seen, as before.
 */
class CheckRfmCalendarConfirmations extends Command
{
    protected $signature   = 'rfm:check-confirmations';
    protected $description = 'Mark RFMs as confirmed when the estimator has accepted the calendar invite.';

    public function handle(): void
    {
        $pendingRfms = Rfm::with(['estimator', 'calendarEvent.externalLink'])
            ->where('status', 'pending')
            ->whereNotNull('calendar_event_id')
            ->get();

        if ($pendingRfms->isEmpty()) {
            $this->info('No pending RFMs with calendar events — nothing to check.');
            return;
        }

        $confirmed = $this->checkCalendarResponses($pendingRfms);

        $stillPending = $pendingRfms->filter(fn (Rfm $rfm) => $rfm->status === 'pending');
        if ($stillPending->isNotEmpty()) {
            $confirmed += $this->checkInboxReplies($stillPending);
        }

        $this->info("Done — {$confirmed} RFM(s) confirmed.");
    }

    /**
     * 1. Ask Microsoft for the estimator's response on the calendar meeting. Only measures
     * that haven't happened yet (or happened today) — old pending ones aren't worth a call
     * every ten minutes.
     */
    private function checkCalendarResponses(Collection $pendingRfms): int
    {
        $calendar  = app(GraphCalendarService::class);
        $accounts  = [];
        $confirmed = 0;

        $upcoming = $pendingRfms->filter(fn (Rfm $rfm) => $rfm->scheduled_at && $rfm->scheduled_at->gte(now()->startOfDay()));

        foreach ($upcoming as $rfm) {
            $email = strtolower(trim((string) $rfm->estimator?->email));
            $link  = $rfm->calendarEvent?->externalLink;

            if ($email === '' || ! $link) {
                continue;
            }

            $account = $accounts[$link->microsoft_account_id] ??= MicrosoftAccount::find($link->microsoft_account_id);
            if (! $account) {
                continue;
            }

            try {
                $responses = $calendar->getEventAttendees($account, $link);
            } catch (\Throwable $e) {
                Log::warning('[RFM Confirmations] Could not read calendar responses', [
                    'rfm_id' => $rfm->id,
                    'error'  => $e->getMessage(),
                ]);
                continue;
            }

            if (($responses[$email] ?? null) !== 'accepted') {
                continue;
            }

            $rfm->update(['status' => 'confirmed']);
            $confirmed++;

            Log::info('[RFM Confirmations] RFM confirmed — estimator accepted the calendar meeting', [
                'rfm_id'    => $rfm->id,
                'estimator' => $email,
            ]);
            $this->info("RFM #{$rfm->id} confirmed (estimator accepted the calendar meeting).");
        }

        return $confirmed;
    }

    /** 2. "Accepted:" replies to the emailed invite, in reception@'s unread mail. */
    private function checkInboxReplies(Collection $pendingRfms): int
    {
        $fromEmail = Setting::get('mail_from_address', 'reception@rmflooring.ca');
        $mailer    = app(GraphMailService::class);

        // Only look at messages received since the earliest pending RFM was created
        $since = $pendingRfms->min('created_at')?->subDay()->utc()->format('Y-m-d\TH:i:s\Z');

        try {
            $messages = $mailer->getUnreadMessages($fromEmail, 100, $since);
        } catch (\Throwable $e) {
            Log::error('[RFM Confirmations] Failed to fetch inbox', ['error' => $e->getMessage()]);
            $this->error('Could not read inbox: ' . $e->getMessage());
            return 0;
        }

        // Only bother fetching MIME for messages that look like calendar accepts
        $candidates = array_filter(
            $messages,
            fn ($m) => stripos($m['subject'] ?? '', 'accepted') !== false
        );

        if (empty($candidates)) {
            $this->info('No accepted calendar replies in inbox.');
            return 0;
        }

        // Index pending RFMs by ID for quick lookup
        $rfmMap    = $pendingRfms->keyBy('id');
        $confirmed = 0;

        foreach ($candidates as $message) {
            try {
                $mime = $mailer->getMessageMime($fromEmail, $message['id']);

                // Find our RFM UID — e.g. "rfm-4@rmflooring.ca"
                if (! preg_match('/UID[;:][^\r\n]*rfm-(\d+)@rmflooring\.ca/i', $mime, $uidMatch)) {
                    continue;
                }

                $rfmId = (int) $uidMatch[1];
                $rfm   = $rfmMap->get($rfmId);

                if (! $rfm || $rfm->status !== 'pending') {
                    continue; // Already confirmed/cancelled, or not a pending RFM we manage
                }

                // Verify the reply actually says ACCEPTED (not tentative/declined)
                if (! preg_match('/PARTSTAT=ACCEPTED/i', $mime)) {
                    continue;
                }

                $rfm->update(['status' => 'confirmed']);
                $mailer->markMessageRead($fromEmail, $message['id']);

                $confirmed++;

                Log::info('[RFM Confirmations] RFM confirmed via inbox reply', [
                    'rfm_id'  => $rfmId,
                    'subject' => $message['subject'],
                ]);

                $this->info("RFM #{$rfmId} confirmed (estimator accepted the emailed invite).");
            } catch (\Throwable $e) {
                Log::warning('[RFM Confirmations] Error processing message', [
                    'message_id' => $message['id'] ?? '?',
                    'error'      => $e->getMessage(),
                ]);
                $this->warn('Skipped message: ' . $e->getMessage());
            }
        }

        return $confirmed;
    }
}
