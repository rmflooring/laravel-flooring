<?php

namespace App\Jobs;

use App\Models\IncomingLead;
use App\Services\GraphMailService;
use App\Services\SmsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ProcessNewLead implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries   = 3;
    public int $timeout = 60;

    public function __construct(public readonly int $leadId) {}

    public function handle(GraphMailService $mailer, SmsService $sms): void
    {
        $lead = IncomingLead::find($this->leadId);

        if (! $lead) {
            return;
        }

        $this->sendAdminEmail($lead, $mailer);
        $this->sendAdminSms($lead, $sms);

        $this->acknowledge($lead, $sms);
    }

    /**
     * The website may supply its own confirmation text — sent to every such lead (a reply to their own request),
     * unless that number replied STOP before. Otherwise FM's default text goes only to leads that consented to texts.
     */
    protected function acknowledge(IncomingLead $lead, SmsService $sms): void
    {
        if ($lead->acknowledgment_sms) {
            if (! $this->optedOut($lead->phone)) {
                $this->sendToInbox($lead->phone, $lead->acknowledgment_sms);
            }
        } elseif ($lead->sms_consent) {
            $this->sendLeadAcknowledgment($lead, $sms);
        }
    }

    /**
     * Sent from the main line (604-299-4447, VoIP.ms) and recorded in the SMS inbox, so the customer's reply
     * lands in the same thread in FM and staff can answer from the FM app.
     */
    protected function sendToInbox(string $phone, string $body): void
    {
        if (! app(\App\Services\SmsPortalSender::class)->fromMainLine($phone, $body, 'lead_acknowledgment')) {
            Log::warning('[Leads] Confirmation text failed', ['lead_id' => $this->leadId]);
        }
    }

    protected function sendAdminEmail(IncomingLead $lead, GraphMailService $mailer): void
    {
        $to = env('ADMIN_NOTIFICATION_EMAIL');

        if (! $to) {
            Log::warning('[Leads] ADMIN_NOTIFICATION_EMAIL not set — skipping admin email.');
            return;
        }

        $subject = 'New Flooring Lead — ' . $lead->name . ($lead->service_type ? ' (' . $lead->service_type . ')' : '');

        $reviewUrl = route('pages.leads.show', $lead);

        $rows = [
            'Name'            => e($lead->name),
            'Phone'           => e($lead->phone),
            'Email'           => e($lead->email ?? '—'),
            'SMS Consent'     => $lead->sms_consent ? 'Yes' : 'No',
            'Service Type'    => e($lead->service_type ?? '—'),
            'Project Type'    => e($lead->project_type ?? '—'),
            'Area'            => e($lead->area ?? '—'),
            'City'            => e($lead->city ?? '—'),
            'Timeline'        => e($lead->timeline ?? '—'),
            'Referral Source' => e($lead->referral_source ?? '—'),
            'Source'          => e($lead->source),
            'Received'        => $lead->created_at->format('M j, Y g:i A'),
        ];

        $tableRows = '';
        foreach ($rows as $label => $value) {
            $tableRows .= "<tr><td style='padding:6px 12px;font-weight:600;white-space:nowrap;'>{$label}</td><td style='padding:6px 12px;'>{$value}</td></tr>";
        }

        $message = $lead->message ? '<p style="margin:16px 0 4px;font-weight:600;">Message:</p><p style="margin:0;white-space:pre-wrap;">' . e($lead->message) . '</p>' : '';

        $body = <<<HTML
        <div style="font-family:sans-serif;max-width:600px;">
            <h2 style="margin-bottom:16px;">New Flooring Lead</h2>
            <table style="border-collapse:collapse;width:100%;">
                {$tableRows}
            </table>
            {$message}
            <p style="margin-top:24px;">
                <a href="{$reviewUrl}" style="background:#1d4ed8;color:#fff;padding:10px 20px;text-decoration:none;border-radius:6px;display:inline-block;">
                    Review This Lead
                </a>
            </p>
        </div>
        HTML;

        $mailer->send(
            to:      $to,
            subject: $subject,
            body:    $body,
            type:    'lead_notification',
            isHtml:  true,
        );
    }

    protected function sendAdminSms(IncomingLead $lead, SmsService $sms): void
    {
        $to = env('ADMIN_SMS_NUMBER');

        if (! $to) {
            Log::warning('[Leads] ADMIN_SMS_NUMBER not set — skipping admin SMS.');
            return;
        }

        $timeline = $lead->timeline ? ', ' . $lead->timeline : '';
        $service  = $lead->service_type ?? 'General Inquiry';
        $url      = route('pages.leads.show', $lead);

        $message = "New flooring lead from {$lead->name} — {$service}{$timeline}. Review in FM: {$url}";

        $sms->send($to, $message, 'lead_notification', $lead);
    }

    protected function sendLeadAcknowledgment(IncomingLead $lead, SmsService $sms): void
    {
        $firstName = explode(' ', trim($lead->name))[0];
        $message   = "Hi {$firstName}, thanks for reaching out to RM Flooring! We've received your flooring estimate request and will be in touch within 1 business day. — The RM Flooring Team";

        $this->sendToInbox($lead->phone, $message);
    }

    /** Customer with this number replied STOP before. */
    protected function optedOut(string $phone): bool
    {
        $last10 = substr(preg_replace('/\D/', '', $phone), -10);
        if (strlen($last10) !== 10) {
            return false;
        }

        return \App\Models\Customer::where('sms_opted_out', true)
            ->where(function ($q) use ($last10) {
                $q->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(phone, '-', ''), ' ', ''), '+', ''), '(', ''), ')', ''), '.', '') LIKE ?", ["%{$last10}"])
                  ->orWhereRaw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(mobile, '-', ''), ' ', ''), '+', ''), '(', ''), ')', ''), '.', '') LIKE ?", ["%{$last10}"]);
            })
            ->exists();
    }

    public function failed(\Throwable $e): void
    {
        Log::error('[Leads] ProcessNewLead job failed permanently', [
            'lead_id' => $this->leadId,
            'message' => $e->getMessage(),
        ]);
    }
}
