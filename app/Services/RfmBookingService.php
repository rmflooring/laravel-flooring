<?php

namespace App\Services;

use App\Mail\RfmCreatedMail;
use App\Mail\RfmUpdatedMail;
use App\Models\CalendarEvent;
use App\Models\MicrosoftAccount;
use App\Models\MicrosoftCalendar;
use App\Models\Opportunity;
use App\Models\Rfm;
use App\Models\Setting;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Booking, changing and removing an RFM (request for measure), with its side effects:
 * the MS365 calendar event, email and SMS notices. Shared by the RFM form
 * (Pages\RfmController) and the Agent page, so both behave the same.
 *
 * $notify keys (all bool, default false): email_estimator, email_pm, email_installer,
 * sms_estimator, sms_pm, sms_installer, sms_customer. SMS also needs the matching
 * admin setting on, as before.
 */
class RfmBookingService
{
    /** Same group id the RFM form has always used for the "RM – RFM/Measures" calendar. */
    private const RFM_CALENDAR_GROUP_ID = 'b8483c56-fc4b-4734-8011-335b88c7e4ad';

    public function create(Opportunity $opportunity, array $data, array $notify = []): Rfm
    {
        $rfm = Rfm::create([
            'opportunity_id'       => $opportunity->id,
            'estimator_id'         => $data['estimator_id'],
            'installer_id'         => $data['installer_id'] ?? null,
            'parent_customer_id'   => $opportunity->parent_customer_id,
            'job_site_customer_id' => $opportunity->job_site_customer_id,
            'flooring_type'        => $data['flooring_type'],
            'scheduled_at'         => $data['scheduled_at'],
            'site_address'         => $data['site_address'] ?? null,
            'site_address2'        => $data['site_address2'] ?? null,
            'site_city'            => $data['site_city'] ?? null,
            'site_province'        => $data['site_province'] ?? null,
            'site_postal_code'     => $data['site_postal_code'] ?? null,
            'special_instructions' => $data['special_instructions'] ?? null,
            'status'               => 'pending',
        ]);

        // Booking an RFM means the opportunity no longer needs one queued up, and — if it's
        // still fresh — is now waiting on the site visit. Don't regress a status a user
        // already pushed further along (e.g. booking a re-measure on an in-progress job).
        $opportunity->update([
            'requires_rfm' => false,
            'status' => $opportunity->status === 'New' ? 'Awaiting Site Measure' : $opportunity->status,
        ]);

        // --- MS365 Calendar Event (best-effort, never blocks the save) ---
        $this->syncCalendarCreate($rfm, $opportunity);

        // --- Email notification (best-effort, never blocks the save) ---
        try {
            $rfm->load(['estimator', 'installer']);
            $opportunity->load(['parentCustomer', 'jobSiteCustomer', 'projectManager']);
            $includeCalendarInvite = (bool) Setting::get('rfm_email_calendar_invite', '0');
            (new RfmCreatedMail(
                $rfm,
                $opportunity,
                ! empty($notify['email_estimator']),
                ! empty($notify['email_pm']),
                $includeCalendarInvite,
                ! empty($notify['email_installer']) && $rfm->installer_id,
            ))->send();
        } catch (\Throwable $e) {
            Log::error('[RFM] Email notification failed', ['rfm_id' => $rfm->id, 'error' => $e->getMessage()]);
        }

        // --- SMS notification (best-effort, never blocks the save) ---
        if (Setting::get('sms_notify_rfm_booked')) {
            $this->sendSms($rfm, $opportunity, $notify, 'booked');
        }

        return $rfm;
    }

    /**
     * Saves the given fields and notifies as asked.
     *
     * @return array<string, array{from: string, to: string}> the human-readable change list
     */
    public function update(Rfm $rfm, array $data, array $notify = []): array
    {
        $opportunity = $rfm->opportunity;

        // Snapshot values before save for change detection
        $oldEstimatorName = $rfm->estimator ? trim($rfm->estimator->first_name . ' ' . $rfm->estimator->last_name) : '—';
        $oldInstallerName = $rfm->installer ? $rfm->installer->company_name : '—';
        $oldScheduled     = $rfm->scheduled_at->format('M j, Y g:i A');
        $old = [
            'site_address'     => $rfm->site_address ?? '',
            'site_city'        => $rfm->site_city ?? '',
            'site_province'    => $rfm->site_province ?? '',
            'site_postal_code' => $rfm->site_postal_code ?? '',
        ];

        $rfm->update($data);

        // If scheduled_at changed, clear the reminder stamp so it fires again for the new date
        if ($oldScheduled !== $rfm->scheduled_at->format('M j, Y g:i A')) {
            $rfm->update(['sms_reminder_sent_at' => null]);
        }

        $rfm->load(['estimator', 'installer']);

        $changes = [];

        $newEstimatorName = $rfm->estimator ? trim($rfm->estimator->first_name . ' ' . $rfm->estimator->last_name) : '—';
        if ($oldEstimatorName !== $newEstimatorName) {
            $changes['Estimator'] = ['from' => $oldEstimatorName, 'to' => $newEstimatorName];
        }

        $newInstallerName = $rfm->installer ? $rfm->installer->company_name : '—';
        if ($oldInstallerName !== $newInstallerName) {
            $changes['Installer'] = ['from' => $oldInstallerName, 'to' => $newInstallerName];
        }

        $newScheduled = $rfm->scheduled_at->format('M j, Y g:i A');
        if ($oldScheduled !== $newScheduled) {
            $changes['Scheduled'] = ['from' => $oldScheduled, 'to' => $newScheduled];
        }

        foreach (['site_address' => 'Street Address', 'site_city' => 'City', 'site_province' => 'Province', 'site_postal_code' => 'Postal Code'] as $field => $label) {
            $new = $rfm->{$field} ?? '';
            if ($old[$field] !== $new) {
                $changes[$label] = ['from' => $old[$field] ?: '—', 'to' => $new ?: '—'];
            }
        }

        // --- Email notification (best-effort, never blocks the save) ---
        $notifyInstaller = ! empty($notify['email_installer']) && $rfm->installer_id;
        if (! empty($notify['email_estimator']) || ! empty($notify['email_pm']) || $notifyInstaller) {
            try {
                $opportunity->load(['parentCustomer', 'jobSiteCustomer', 'projectManager']);
                $includeCalendarInvite = (bool) Setting::get('rfm_email_calendar_invite', '0');
                (new RfmUpdatedMail(
                    $rfm,
                    $opportunity,
                    $changes,
                    ! empty($notify['email_estimator']),
                    ! empty($notify['email_pm']),
                    $includeCalendarInvite,
                    $notifyInstaller,
                ))->send();
            } catch (\Throwable $e) {
                Log::error('[RFM] Update email notification failed', ['rfm_id' => $rfm->id, 'error' => $e->getMessage()]);
            }
        }

        // --- SMS notification (best-effort, never blocks the save) ---
        if (Setting::get('sms_notify_rfm_updated')) {
            $this->sendSms($rfm, $opportunity, $notify, 'updated');
        }

        // --- MS365 Calendar sync (best-effort, never blocks the save) ---
        $this->syncCalendarUpdate($rfm, $opportunity);

        return $changes;
    }

    /** Status change from the RFM page buttons; keeps the calendar in step. */
    public function setStatus(Rfm $rfm, string $status): void
    {
        $rfm->update(['status' => $status]);

        if (in_array($status, ['cancelled', 'completed'], true)) {
            $this->syncCalendarDelete($rfm);
        } else {
            // confirmed / pending — update the existing event (or create if missing)
            $this->syncCalendarUpdate($rfm, $rfm->opportunity);
        }
    }

    /** Removes the RFM for good, calendar event included (force delete / agent undo). */
    public function forceDelete(Rfm $rfm): void
    {
        $this->syncCalendarDelete($rfm);

        if ($rfm->calendar_event_id) {
            CalendarEvent::find($rfm->calendar_event_id)?->delete();
        }

        $rfm->forceDelete();
    }

    // ── SMS ──────────────────────────────────────────────────────────

    /** $kind: booked | updated — picks the templates and recipient setting. */
    private function sendSms(Rfm $rfm, Opportunity $opportunity, array $notify, string $kind): void
    {
        try {
            $rfm->loadMissing(['estimator', 'installer']);
            $opportunity->loadMissing(['parentCustomer', 'jobSiteCustomer', 'projectManager']);

            $estimator       = $rfm->estimator;
            $pm              = $opportunity->projectManager;
            $jobSiteCustomer = $opportunity->jobSiteCustomer;
            $customerName    = $opportunity->jobSiteOrParentName() ?: 'Customer';
            $estimatorName   = $estimator ? trim($estimator->first_name . ' ' . $estimator->last_name) : '';
            $installer       = $rfm->installer;
            $installerName   = $installer ? ($installer->contact_name ?: $installer->company_name ?: '') : '';
            $fullAddress     = implode(', ', array_filter([
                $rfm->site_address, $rfm->site_address2, $rfm->site_city, $rfm->site_province, $rfm->site_postal_code,
            ]));
            $scheduled = Carbon::parse($rfm->scheduled_at);

            $vars = [
                'customer_name'        => $customerName,
                'rfm_date'             => $scheduled->format('M j, Y'),
                'rfm_time'             => $scheduled->format('g:ia'),
                'site_address'         => $fullAddress,
                'special_instructions' => $rfm->special_instructions ?? '',
                'estimator_name'       => $estimatorName,
                'estimator_first_name' => explode(' ', trim($estimatorName))[0],
                'pm_name'              => $pm?->name ?? '',
                'pm_first_name'        => explode(' ', trim($pm?->name ?? ''))[0],
                'installer_name'       => $installerName,
                'installer_first_name' => explode(' ', trim($installerName))[0],
                'rfm_link'             => route('mobile.rfms.show', $rfm->id),
            ];

            $recipients   = array_filter(explode(',', Setting::get("sms_rfm_{$kind}_to", 'estimator,pm,installer')));
            $sms          = new SmsService();
            $tpl          = new SmsTemplateService();
            $body         = $tpl->renderTemplate("rfm_{$kind}", $vars);
            $bodyCustomer = $tpl->renderTemplate("rfm_{$kind}_customer", $vars);

            if (! empty($notify['sms_estimator']) && in_array('estimator', $recipients) && $estimator?->phone) {
                $sms->send($estimator->phone, $body, "rfm_{$kind}", $rfm);
            }

            if (! empty($notify['sms_pm']) && in_array('pm', $recipients) && $pm?->mobile) {
                $sms->send($pm->mobile, $body, "rfm_{$kind}", $rfm);
            }

            $installerPhone = $installer?->mobile ?: $installer?->phone;
            if (! empty($notify['sms_installer']) && in_array('installer', $recipients) && $installerPhone) {
                $sms->send($installerPhone, $tpl->renderTemplate("rfm_{$kind}_installer", $vars), "rfm_{$kind}_installer", $rfm);
            }

            if (! empty($notify['sms_customer']) && in_array('customer', $recipients) && ! $jobSiteCustomer?->sms_opted_out) {
                $phone = $jobSiteCustomer?->mobile ?? $jobSiteCustomer?->phone ?? null;
                if ($phone) {
                    $sms->send($phone, $bodyCustomer, "rfm_{$kind}_customer", $rfm);
                }
            }
        } catch (\Throwable $e) {
            Log::error("[RFM SMS] {$kind} send failed", ['rfm_id' => $rfm->id, 'error' => $e->getMessage()]);
        }
    }

    // ── Calendar ─────────────────────────────────────────────────────

    private function buildRfmEventData(Rfm $rfm, Opportunity $opportunity): array
    {
        $rfm->loadMissing(['estimator', 'installer']);
        $opportunity->loadMissing(['parentCustomer', 'jobSiteCustomer', 'projectManager']);

        $customerName  = $opportunity->jobSiteOrParentName() ?: 'Unknown Customer';
        $parentName    = $opportunity->parentCustomer?->company_name ?: $opportunity->parentCustomer?->name ?: '';
        $estimatorName = $rfm->estimator ? trim($rfm->estimator->first_name . ' ' . $rfm->estimator->last_name) : null;
        $flooringLabel = implode(' / ', (array) $rfm->flooring_type);
        $fullAddress   = implode(', ', array_filter([
            $rfm->site_address, $rfm->site_address2, $rfm->site_city, $rfm->site_province, $rfm->site_postal_code,
        ]));
        $pmName = $opportunity->projectManager?->name ?? '';

        $vars = [
            'customer_name'        => $customerName,
            'parent_customer_name' => $parentName,
            'estimator_name'       => $estimatorName ?? '',
            'job_number'           => $opportunity->job_no ?? '',
            'flooring_type'        => $flooringLabel,
            'site_address'         => $fullAddress,
            'special_instructions' => $rfm->special_instructions ?? '',
            'pm_name'              => $pmName,
            'pm_first_name'        => explode(' ', trim($pmName))[0],
        ];

        $start    = Carbon::parse($rfm->scheduled_at);
        $rendered = app(CalendarTemplateService::class)->renderTemplate('rfm_calendar', $vars);

        $attendees = [];
        if ($rfm->estimator && ! empty($rfm->estimator->email)) {
            $attendees[] = ['name' => $estimatorName, 'email' => $rfm->estimator->email];
        }
        if ($rfm->installer && ! empty($rfm->installer->email)) {
            $attendees[] = [
                'name'  => $rfm->installer->contact_name ?: $rfm->installer->company_name,
                'email' => $rfm->installer->email,
            ];
        }

        return [
            'title'     => $rendered['title'],
            'start'     => $start,
            'end'       => $start->copy()->addHours(2),
            'location'  => $fullAddress ?: null,
            'notes'     => $rendered['notes'],
            'attendees' => $attendees,
        ];
    }

    public function syncCalendarUpdate(Rfm $rfm, Opportunity $opportunity): void
    {
        if (empty($rfm->calendar_event_id)) {
            // No existing event — try to create one now
            $this->syncCalendarCreate($rfm, $opportunity);

            return;
        }

        try {
            $rfm->loadMissing(['calendarEvent.externalLink']);

            $link = $rfm->calendarEvent?->externalLink;
            if (! $link) {
                Log::warning('[RFM] No ExternalEventLink found — creating a fresh calendar event', ['rfm_id' => $rfm->id]);
                $this->syncCalendarCreate($rfm, $opportunity);

                return;
            }

            $account = MicrosoftAccount::find($link->microsoft_account_id);
            if (! $account) {
                Log::warning('[RFM] Microsoft account not found for calendar update', ['rfm_id' => $rfm->id, 'account_id' => $link->microsoft_account_id]);
                session()->flash('warning', 'RFM saved, but the Microsoft account linked to this calendar event could not be found.');

                return;
            }

            $eventData = $this->buildRfmEventData($rfm, $opportunity);
            (new GraphCalendarService())->updateEvent($account, $link, $eventData);

            $rfm->calendarEvent?->update([
                'title'       => $eventData['title'],
                'starts_at'   => $eventData['start'],
                'ends_at'     => $eventData['end'],
                'location'    => $eventData['location'],
                'description' => $eventData['notes'],
            ]);

            Log::info('[RFM] Calendar event updated', ['rfm_id' => $rfm->id]);
        } catch (\Throwable $e) {
            Log::error('[RFM] Calendar event update failed', ['rfm_id' => $rfm->id, 'error' => $e->getMessage()]);
            session()->flash('warning', 'RFM saved, but the calendar event could not be updated. Your Microsoft 365 connection may have expired — check Settings → Integrations to reconnect.');
        }
    }

    public function syncCalendarDelete(Rfm $rfm): void
    {
        if (empty($rfm->calendar_event_id)) {
            return;
        }

        try {
            $rfm->loadMissing(['calendarEvent.externalLink']);

            $link = $rfm->calendarEvent?->externalLink;
            if (! $link) {
                return;
            }

            $account = MicrosoftAccount::find($link->microsoft_account_id);
            if (! $account) {
                return;
            }

            (new GraphCalendarService())->deleteEvent($account, $link);

            Log::info('[RFM] Calendar event deleted', ['rfm_id' => $rfm->id]);
        } catch (\Throwable $e) {
            Log::error('[RFM] Calendar event deletion failed', ['rfm_id' => $rfm->id, 'error' => $e->getMessage()]);
        }
    }

    public function syncCalendarCreate(Rfm $rfm, Opportunity $opportunity): void
    {
        try {
            $account = MicrosoftAccount::where('user_id', auth()->id())
                ->where('is_connected', true)
                ->first();

            if (! $account) {
                Log::info('[RFM] No connected Microsoft account for user — skipping calendar event', [
                    'rfm_id'  => $rfm->id,
                    'user_id' => auth()->id(),
                ]);

                return;
            }

            $calendar = MicrosoftCalendar::where('microsoft_account_id', $account->id)
                ->where('group_id', self::RFM_CALENDAR_GROUP_ID)
                ->first();

            if (! $calendar) {
                Log::warning('[RFM] RM–RFM/Measures calendar not found for account', ['rfm_id' => $rfm->id, 'account_id' => $account->id]);

                return;
            }

            $eventData  = $this->buildRfmEventData($rfm, $opportunity);
            $service    = new GraphCalendarService();
            $externalId = $service->createEvent($account, $calendar, $eventData);
            $localEvent = $service->persistLocalEvent($account, $calendar, $externalId, $eventData, Rfm::class, $rfm->id);

            $rfm->update([
                'microsoft_calendar_id' => $calendar->id,
                'calendar_event_id'     => $localEvent->id,
            ]);

            Log::info('[RFM] Calendar event created', ['rfm_id' => $rfm->id]);
        } catch (\Throwable $e) {
            Log::error('[RFM] Calendar event creation failed', ['rfm_id' => $rfm->id, 'error' => $e->getMessage()]);
            session()->flash('warning', 'RFM saved, but the calendar event could not be created. Your Microsoft 365 connection may have expired — check Settings → Integrations to reconnect.');
        }
    }
}
