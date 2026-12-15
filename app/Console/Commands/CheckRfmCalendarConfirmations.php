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
 *      the estimator's response on that event (only RFMs that have a calendar event);
 *   2. the emailed .ics invite from reception@ (when "RFM email calendar invite" is on) —
 *      the "Accepted:" reply lands in reception@, matched by our UID rfm-{id}@rmflooring.ca.
 *      Works for every pending RFM, calendar event or not.
 *
 * Gotcha (fixed 2026-12-15): Outlook sends the reply's calendar part base64-encoded, so
 * the UID / PARTSTAT must be read from the DECODED text/calendar part — searching the raw
 * MIME never matched, and no reply had ever been picked up.
 */
class CheckRfmCalendarConfirmations extends Command
{
    protected $signature   = 'rfm:check-confirmations {--dry-run : Report what would be confirmed without changing anything}';
    protected $description = 'Mark RFMs as confirmed when the estimator has accepted the calendar invite.';

    /** How far back to look for "Accepted:" replies. */
    private const INBOX_LOOKBACK_DAYS = 60;

    public function handle(): void
    {
        $pendingRfms = Rfm::with(['estimator', 'calendarEvent.externalLink'])
            ->where('status', 'pending')
            ->get();

        if ($pendingRfms->isEmpty()) {
            $this->info('No pending RFMs — nothing to check.');
            return;
        }

        $confirmed = $this->checkCalendarResponses($pendingRfms);

        $stillPending = $pendingRfms->filter(fn (Rfm $rfm) => $rfm->status === 'pending');
        if ($stillPending->isNotEmpty()) {
            $confirmed += $this->checkInboxReplies($stillPending);
        }

        $this->info(($this->option('dry-run') ? '[dry run] Would confirm' : 'Done —') . " {$confirmed} RFM(s).");
    }

    /**
     * 1. Ask Microsoft for the estimator's response on the calendar meeting. Only measures
     * that haven't happened yet (or happen today) — old pending ones aren't worth a call
     * every ten minutes.
     */
    private function checkCalendarResponses(Collection $pendingRfms): int
    {
        $calendar  = app(GraphCalendarService::class);
        $accounts  = [];
        $confirmed = 0;

        $upcoming = $pendingRfms->filter(fn (Rfm $rfm) => $rfm->calendar_event_id
            && $rfm->scheduled_at && $rfm->scheduled_at->gte(now()->startOfDay()));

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

            $this->markConfirmed($rfm, 'estimator accepted the calendar meeting');
            $confirmed++;
        }

        return $confirmed;
    }

    /** 2. "Accepted:" replies to the emailed invite, in reception@'s unread mail. */
    private function checkInboxReplies(Collection $pendingRfms): int
    {
        $fromEmail = Setting::get('mail_from_address', 'reception@rmflooring.ca');
        $mailer    = app(GraphMailService::class);

        $oldest = $pendingRfms->min('created_at');
        $floor  = now()->subDays(self::INBOX_LOOKBACK_DAYS);
        $since  = ($oldest && $oldest->gt($floor) ? $oldest->copy()->subDay() : $floor)->utc()->format('Y-m-d\TH:i:s\Z');

        try {
            $messages = $mailer->getUnreadMessages($fromEmail, 200, $since, 'Accepted');
        } catch (\Throwable $e) {
            Log::error('[RFM Confirmations] Failed to fetch inbox', ['error' => $e->getMessage()]);
            $this->error('Could not read inbox: ' . $e->getMessage());
            return 0;
        }

        if (empty($messages)) {
            $this->info('No accepted calendar replies in inbox.');
            return 0;
        }

        $rfmMap    = $pendingRfms->keyBy('id');
        $confirmed = 0;
        $done      = [];

        foreach ($messages as $message) {
            try {
                $reply = $this->readCalendarReply($mailer->getMessageMime($fromEmail, $message['id']));

                if (! $reply) {
                    continue; // not one of our RFM invites
                }

                $rfm = $rfmMap->get($reply['rfm_id']);
                if (! $rfm || $rfm->status !== 'pending' || isset($done[$rfm->id])) {
                    // A repeat reply, or one for an RFM that's already been dealt with: file it
                    // away. One naming an RFM we don't have stays unread for a person to look at.
                    if (! $this->option('dry-run') && ($rfm || Rfm::withTrashed()->whereKey($reply['rfm_id'])->exists())) {
                        $mailer->markMessageRead($fromEmail, $message['id']);
                    }
                    continue;
                }

                // The acceptance has to be the estimator's, not another attendee's
                $estimatorEmail = strtolower(trim((string) $rfm->estimator?->email));
                if ($estimatorEmail !== '' && ! in_array($estimatorEmail, $reply['accepted_by'], true)) {
                    continue;
                }

                $this->markConfirmed($rfm, 'estimator accepted the emailed invite', $message['subject'] ?? null);
                $done[$rfm->id] = true;
                if (! $this->option('dry-run')) {
                    $mailer->markMessageRead($fromEmail, $message['id']);
                }
                $confirmed++;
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

    /**
     * Pulls our RFM id and who accepted out of a calendar reply email.
     *
     * @return array{rfm_id: int, accepted_by: string[]}|null
     */
    private function readCalendarReply(string $mime): ?array
    {
        foreach ($this->calendarParts($mime) as $ics) {
            // iCalendar uses CRLF line endings; normalise, then unfold continuation lines
            $ics = str_replace(["\r\n", "\r"], "\n", $ics);
            $ics = preg_replace('/\n[ \t]/', '', $ics);

            if (! preg_match('/^UID:\s*rfm-(\d+)@rmflooring\.ca\s*$/mi', $ics, $uid)) {
                continue;
            }

            $acceptedBy = [];
            if (preg_match_all('/^ATTENDEE[^\r\n]*$/mi', $ics, $attendees)) {
                foreach ($attendees[0] as $line) {
                    if (stripos($line, 'PARTSTAT=ACCEPTED') !== false && preg_match('/mailto:([^\s;:]+)/i', $line, $mail)) {
                        $acceptedBy[] = strtolower(trim($mail[1]));
                    }
                }
            }

            if (! $acceptedBy) {
                return null; // a reply, but not an acceptance (tentative/declined)
            }

            return ['rfm_id' => (int) $uid[1], 'accepted_by' => $acceptedBy];
        }

        return null;
    }

    /** The decoded text of every text/calendar part in a MIME message. */
    private function calendarParts(string $mime): array
    {
        $parts = [];

        // Each part: its headers, a blank line, then the body up to the next boundary
        if (preg_match_all('/Content-Type:\s*text\/calendar[^\r\n]*(?:\r?\n[^\r\n]+)*\r?\n\r?\n(.*?)(?=\r?\n--|\z)/is', $mime, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $headers = $m[0];
                $body    = $m[1];

                if (preg_match('/Content-Transfer-Encoding:\s*base64/i', $headers)) {
                    $body = (string) base64_decode(preg_replace('/\s+/', '', $body), true);
                } elseif (preg_match('/Content-Transfer-Encoding:\s*quoted-printable/i', $headers)) {
                    $body = quoted_printable_decode($body);
                }

                $parts[] = $body;
            }
        }

        // A plain, unencoded invite pasted straight into the message
        if (! $parts && stripos($mime, 'BEGIN:VCALENDAR') !== false) {
            $parts[] = $mime;
        }

        return $parts;
    }

    private function markConfirmed(Rfm $rfm, string $how, ?string $subject = null): void
    {
        if ($this->option('dry-run')) {
            $this->info("[dry run] RFM #{$rfm->id} would be confirmed ({$how}).");
            return;
        }

        $rfm->update(['status' => 'confirmed']);

        Log::info("[RFM Confirmations] RFM confirmed — {$how}", array_filter([
            'rfm_id'  => $rfm->id,
            'subject' => $subject,
        ]));
        $this->info("RFM #{$rfm->id} confirmed ({$how}).");
    }
}
