<?php

namespace App\Console\Commands;

use App\Models\Rfm;
use App\Models\ShowroomVisit;
use App\Observers\PushNotificationTriggers;
use App\Services\PushNotificationService;
use Illuminate\Console\Command;

/**
 * Mobile app reminders, pushed PushNotificationService::REMINDER_MINUTES before
 * each upcoming RFM (to its estimator and installer) and showroom visit (to its
 * host). Each appointment is reminded once; rescheduling an RFM resets that.
 * Scheduled every 5 minutes in routes/console.php.
 */
class SendPushReminders extends Command
{
    protected $signature = 'push:send-reminders {--dry-run : List what would be sent without sending}';

    protected $description = 'Push mobile app reminders for upcoming RFMs and showroom visits';

    public function handle(PushNotificationService $push): int
    {
        if (! $push->isConfigured()) {
            $this->warn('Web push is not configured (VAPID keys missing) — nothing sent.');
            return self::SUCCESS;
        }

        // Window from now to the reminder lead time; anything that started already is skipped
        $from = now();
        $to   = now()->addMinutes(PushNotificationService::REMINDER_MINUTES);
        $dry  = (bool) $this->option('dry-run');
        $sent = 0;

        $rfms = Rfm::with(['jobSiteCustomer', 'parentCustomer'])
            ->whereIn('status', ['pending', 'confirmed'])
            ->whereBetween('scheduled_at', [$from, $to])
            ->whereNull('push_reminder_sent_at')
            ->get();

        foreach ($rfms as $rfm) {
            $users = array_filter([
                $push->userForEmployee($rfm->estimator_id),
                $push->userForInstaller($rfm->installer_id),
            ]);

            $this->line("RFM #{$rfm->id} at {$rfm->scheduled_at} → " . (collect($users)->pluck('name')->implode(', ') ?: 'no FM user'));

            if (! $dry) {
                $push->notifyUsers(
                    $users,
                    'rfm_reminder',
                    'RFM at ' . \Carbon\Carbon::parse($rfm->scheduled_at)->format('g:i A'),
                    PushNotificationTriggers::rfmSummary($rfm),
                    route('mobile.rfms.show', $rfm),
                    'rfm-reminder-' . $rfm->id,
                );
                $rfm->forceFill(['push_reminder_sent_at' => now()])->saveQuietly();
                $sent++;
            }
        }

        $visits = ShowroomVisit::with(['customer'])
            ->whereIn('status', ShowroomVisit::ACTIVE_STATUSES)
            ->whereBetween('scheduled_at', [$from, $to])
            ->whereNull('push_reminder_sent_at')
            ->get();

        foreach ($visits as $visit) {
            $host = $push->userForEmployee($visit->host_employee_id);
            $who  = $visit->contact_name ?: ($visit->customer?->company_name ?: $visit->customer?->name) ?: 'a customer';

            $this->line("Showroom visit #{$visit->id} at {$visit->scheduled_at} → " . ($host?->name ?? 'no FM user'));

            if (! $dry) {
                $push->notifyUsers(
                    array_filter([$host]),
                    'showroom_reminder',
                    'Showroom visit at ' . \Carbon\Carbon::parse($visit->scheduled_at)->format('g:i A'),
                    'With ' . $who,
                    url('/m'),
                    'showroom-reminder-' . $visit->id,
                );
                $visit->forceFill(['push_reminder_sent_at' => now()])->saveQuietly();
                $sent++;
            }
        }

        $this->info($dry ? 'Dry run — nothing sent.' : "Reminders processed: {$sent}.");

        return self::SUCCESS;
    }
}
