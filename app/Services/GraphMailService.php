<?php

namespace App\Services;

use App\Models\MailLog;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class GraphMailService
{
    private static bool $sendingFailureNotification = false;

    // =========================================================================
    // Track 1 — Shared Mailbox (app-level client credentials)
    // =========================================================================

    /**
     * Obtain an app-level access token via the client credentials grant.
     * No user is involved — uses the Azure app registration credentials only.
     */
    public function getAppToken(): string
    {
        $tenantId     = config('services.microsoft.tenant_id');
        $clientId     = config('services.microsoft.client_id');
        $clientSecret = config('services.microsoft.client_secret');

        $response = Http::asForm()->post(
            "https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/token",
            [
                'grant_type'    => 'client_credentials',
                'client_id'     => $clientId,
                'client_secret' => $clientSecret,
                'scope'         => 'https://graph.microsoft.com/.default',
            ]
        );

        if (! $response->successful()) {
            Log::error('[GraphMail] Failed to obtain app token', [
                'status' => $response->status(),
                'body'   => $response->body(),
            ]);
            throw new \RuntimeException('GraphMailService: could not obtain app access token.');
        }

        return $response->json('access_token');
    }

    /**
     * Send an email via Microsoft Graph using the shared mailbox (Track 1).
     *
     * @param  string|array  $to           Single address or array of addresses
     * @param  string        $subject
     * @param  string        $body         Plain text body
     * @param  string        $type         Log type label (rfm_notification, test, etc.)
     * @param  string|null   $fromAddress  Overrides the configured shared mailbox address
     * @param  string|null   $replyTo      Overrides the configured global Setting('mail_reply_to')
     *                                     Reply-To for this send only — use when a caller's own
     *                                     inbox (not the shared noreply default) should receive replies.
     * @return bool
     */
    public function send(
        string|array $to,
        string $subject,
        string $body,
        string $type = 'system',
        ?string $fromAddress = null,
        ?array $attachment = null,
        ?array $cc = null,
        ?string $icsContent = null,
        ?int $relatedId = null,
        ?string $relatedType = null,
        ?string $pdfUrl = null,
        bool $requestReadReceipt = false,
        ?string $trackingToken = null,
        array $extraAttachments = [],
        bool $isHtml = false,
        ?string $replyTo = null,
    ): bool {
        // Respect the global notifications toggle
        if (! Setting::get('mail_notifications_enabled', '1')) {
            Log::info('[GraphMail] Notifications disabled — skipping send', [
                'to'      => $to,
                'subject' => $subject,
            ]);
            return false;
        }

        $from     = $fromAddress
            ?? Setting::get('mail_from_address')
            ?? config('services.microsoft.mail_from_address', 'reception@rmflooring.ca');

        $fromName = Setting::get('mail_from_name', 'RM Flooring Notifications');
        $replyTo  = $replyTo ?? Setting::get('mail_reply_to', 'noreply@rmflooring.ca');

        $recipients = collect((array) $to)->map(fn ($address) => [
            'emailAddress' => ['address' => $address],
        ])->values()->all();

        try {
            $token = $this->getAppToken();

            $message = [
                'subject' => $subject,
                'body'    => $this->buildHtmlBody($body, $trackingToken, $isHtml),
                'toRecipients' => $recipients,
                'from'         => [
                    'emailAddress' => array_filter([
                        'address' => $from,
                        'name'    => $fromName,
                    ]),
                ],
                'replyTo' => [
                    ['emailAddress' => ['address' => $replyTo]],
                ],
            ];

            if ($requestReadReceipt) {
                $message['isReadReceiptRequested'] = true;
            }

            if (! empty($cc)) {
                $message['ccRecipients'] = collect($cc)->map(fn ($address) => [
                    'emailAddress' => ['address' => $address],
                ])->values()->all();
            }

            if ($icsContent) {
                // Use raw MIME so Exchange processes this as a meeting request
                // (Accept / Decline buttons). Graph API JSON sendMail never
                // triggers Exchange's meeting scheduler regardless of ICS attachment.
                $mime = $this->buildMimeWithCalendar(
                    from:               $from,
                    fromName:           $fromName,
                    to:                 (array) $to,
                    replyTo:            $replyTo,
                    subject:            $subject,
                    body:               $body,
                    icsContent:         $icsContent,
                    attachment:         $attachment,
                    cc:                 $cc ?? [],
                    requestReadReceipt: $requestReadReceipt,
                );
                $response = Http::withToken($token)
                    ->withBody(base64_encode($mime), 'text/plain')
                    ->post("https://graph.microsoft.com/v1.0/users/{$from}/sendMail");
            } else {
                $attachments = [];
                if ($attachment) {
                    $attachments[] = [
                        '@odata.type'  => '#microsoft.graph.fileAttachment',
                        'name'         => $attachment['filename'],
                        'contentType'  => 'application/pdf',
                        'contentBytes' => $attachment['content'],
                    ];
                }
                foreach ($extraAttachments as $extra) {
                    $attachments[] = [
                        '@odata.type'  => '#microsoft.graph.fileAttachment',
                        'name'         => $extra['filename'],
                        'contentType'  => $extra['mime'],
                        'contentBytes' => $extra['content'],
                    ];
                }
                if (! empty($attachments)) {
                    $message['attachments'] = $attachments;
                }
                $response = Http::withToken($token)
                    ->acceptJson()
                    ->post("https://graph.microsoft.com/v1.0/users/{$from}/sendMail", [
                        'message'         => $message,
                        'saveToSentItems' => true,
                    ]);
            }

            if ($response->successful()) {
                Log::info('[GraphMail] Track 1 email sent', [
                    'from'    => $from,
                    'to'      => $to,
                    'subject' => $subject,
                ]);

                $logBase = [
                    'subject'         => $subject,
                    'status'          => 'sent',
                    'type'            => $type,
                    'track'           => 1,
                    'sent_from'       => $from,
                    'body'            => $body,
                    'cc'              => $cc ? implode(', ', $cc) : null,
                    'attachment_name' => $attachment['filename'] ?? $attachment['name'] ?? null,
                    'pdf_url'         => $pdfUrl,
                    'related_id'      => $relatedId,
                    'related_type'    => $relatedType,
                    'tracking_token'  => $trackingToken,
                ];

                foreach ((array) $to as $address) {
                    MailLog::create(array_merge($logBase, ['to' => $address]));
                }

                return true;
            }

            $errorBody = $response->body();

            Log::error('[GraphMail] Track 1 send failed', [
                'from'    => $from,
                'to'      => $to,
                'subject' => $subject,
                'status'  => $response->status(),
                'body'    => $errorBody,
            ]);

            foreach ((array) $to as $address) {
                MailLog::create([
                    'to'        => $address,
                    'subject'   => $subject,
                    'status'    => 'failed',
                    'type'      => $type,
                    'track'     => 1,
                    'sent_from' => $from,
                    'error'     => $errorBody,
                ]);
            }

            $this->notifyAdminOfFailure(implode(', ', (array) $to), $subject, 'Track 1 — shared', $errorBody);

            return false;

        } catch (\Throwable $e) {
            Log::error('[GraphMail] Track 1 exception during send', [
                'from'    => $from ?? '?',
                'to'      => $to,
                'subject' => $subject,
                'error'   => $e->getMessage(),
            ]);

            foreach ((array) $to as $address) {
                MailLog::create([
                    'to'        => $address,
                    'subject'   => $subject,
                    'status'    => 'failed',
                    'type'      => $type,
                    'track'     => 1,
                    'sent_from' => $from ?? null,
                    'error'     => $e->getMessage(),
                ]);
            }

            $this->notifyAdminOfFailure(implode(', ', (array) $to), $subject, 'Track 1 — shared', $e->getMessage());

            return false;
        }
    }

    // =========================================================================
    // Inbox helpers (used for calendar reply detection)
    // =========================================================================

    /**
     * Fetch unread messages from a mailbox.
     * Returns an array of { id, subject, receivedDateTime }.
     *
     * $subjectStartsWith narrows it on Microsoft's side (e.g. "Accepted"), so a busy inbox
     * doesn't push the messages you want past $top.
     */
    public function getUnreadMessages(string $userEmail, int $top = 50, ?string $since = null, ?string $subjectStartsWith = null): array
    {
        $token  = $this->getAppToken();
        $filter = 'isRead eq false';
        if ($since) {
            $filter .= " and receivedDateTime ge {$since}";
        }
        if ($subjectStartsWith !== null && $subjectStartsWith !== '') {
            $filter .= " and startswith(subject,'" . str_replace("'", "''", $subjectStartsWith) . "')";
        }
        $response = Http::withToken($token)->acceptJson()->get(
            "https://graph.microsoft.com/v1.0/users/{$userEmail}/messages",
            [
                '$select'  => 'id,subject,receivedDateTime',
                '$filter'  => $filter,
                '$orderby' => 'receivedDateTime desc',
                '$top'     => $top,
            ]
        );

        if (! $response->successful()) {
            throw new \RuntimeException("GraphMailService: failed to list messages for {$userEmail}: " . $response->body());
        }

        return $response->json('value', []);
    }

    /**
     * Fetch the raw MIME content of a specific message.
     */
    public function getMessageMime(string $userEmail, string $messageId): string
    {
        $token = $this->getAppToken();
        $response = Http::withToken($token)
            ->get("https://graph.microsoft.com/v1.0/users/{$userEmail}/messages/{$messageId}/\$value");

        if (! $response->successful()) {
            throw new \RuntimeException("GraphMailService: failed to fetch MIME for message {$messageId}: " . $response->body());
        }

        return $response->body();
    }

    /**
     * Fetch a message's sender/subject/body plus its attachments in one call.
     * Each attachment includes `isInline` (true for signature logos / images
     * referenced inline in the HTML body — not real attachments) and, for file
     * attachments, base64 `contentBytes`.
     */
    public function getMessageWithAttachments(string $userEmail, string $messageId): array
    {
        $token = $this->getAppToken();
        $response = Http::withToken($token)->acceptJson()->get(
            "https://graph.microsoft.com/v1.0/users/{$userEmail}/messages/{$messageId}",
            [
                '$select' => 'from,subject,body',
                '$expand' => 'attachments',
            ]
        );

        if (! $response->successful()) {
            throw new \RuntimeException("GraphMailService: failed to fetch message {$messageId}: " . $response->body());
        }

        return $response->json();
    }

    /**
     * Mark a message as read.
     */
    public function markMessageRead(string $userEmail, string $messageId): void
    {
        $token = $this->getAppToken();
        $response = Http::withToken($token)->acceptJson()->patch(
            "https://graph.microsoft.com/v1.0/users/{$userEmail}/messages/{$messageId}",
            ['isRead' => true]
        );

        if (! $response->successful()) {
            throw new \RuntimeException("GraphMailService: failed to mark message {$messageId} read: " . $response->body());
        }
    }

    // =========================================================================
    // Helpers
    // =========================================================================

    /**
     * Build a raw RFC 2822 MIME message where the ICS is an inline
     * text/calendar part. Exchange/Outlook renders Accept / Decline buttons
     * when the calendar part is inline — a fileAttachment never triggers this.
     */
    private function buildMimeWithCalendar(
        string $from,
        string $fromName,
        array  $to,
        string $replyTo,
        string $subject,
        string $body,
        string $icsContent,
        ?array $attachment = null,
        array  $cc = [],
        bool   $requestReadReceipt = false,
    ): string {
        $boundary = 'RMF' . strtoupper(bin2hex(random_bytes(8)));

        $mime  = "MIME-Version: 1.0\r\n";
        $mime .= "From: {$fromName} <{$from}>\r\n";
        $mime .= "To: " . implode(', ', $to) . "\r\n";
        if (! empty($cc)) {
            $mime .= "Cc: " . implode(', ', $cc) . "\r\n";
        }
        $mime .= "Reply-To: {$replyTo}\r\n";
        if ($requestReadReceipt) {
            $mime .= "Disposition-Notification-To: {$from}\r\n";
        }
        $mime .= "Subject: {$subject}\r\n";
        $mime .= "Content-Type: multipart/mixed; boundary=\"{$boundary}\"\r\n";
        $mime .= "\r\n";

        // Plain-text body
        $mime .= "--{$boundary}\r\n";
        $mime .= "Content-Type: text/plain; charset=UTF-8\r\n";
        $mime .= "Content-Transfer-Encoding: base64\r\n";
        $mime .= "\r\n";
        $mime .= chunk_split(base64_encode($body), 76, "\r\n");

        // Inline calendar part — what makes Accept/Decline appear
        $mime .= "--{$boundary}\r\n";
        $mime .= "Content-Type: text/calendar; method=REQUEST; charset=UTF-8\r\n";
        $mime .= "Content-Transfer-Encoding: base64\r\n";
        $mime .= "Content-Disposition: attachment; filename=\"invite.ics\"\r\n";
        $mime .= "\r\n";
        $mime .= chunk_split(base64_encode($icsContent), 76, "\r\n");

        // Optional PDF attachment
        if ($attachment) {
            $mime .= "--{$boundary}\r\n";
            $mime .= "Content-Type: application/pdf\r\n";
            $mime .= "Content-Transfer-Encoding: base64\r\n";
            $mime .= "Content-Disposition: attachment; filename=\"{$attachment['filename']}\"\r\n";
            $mime .= "\r\n";
            $mime .= chunk_split($attachment['content'], 76, "\r\n");
        }

        $mime .= "--{$boundary}--\r\n";

        return $mime;
    }

    // =========================================================================
    // Track 2 — Per-User Delegated Token
    // =========================================================================

    /**
     * Get a valid access token for the user's personal MS365 account.
     * Refreshes automatically if expired.
     * Returns null (and marks mail_connected=false) if the token cannot be refreshed.
     */
    public function getUserToken(User $user): ?string
    {
        $account = $user->microsoftAccount;

        if (! $account || ! $account->mail_connected || ! $account->refresh_token) {
            return null;
        }

        // Token still valid
        if ($account->token_expires_at && now()->lt($account->token_expires_at)) {
            return $account->access_token;
        }

        // Token expired — attempt refresh
        $tenantId = config('services.microsoft.tenant_id');

        $response = Http::asForm()->post(
            "https://login.microsoftonline.com/{$tenantId}/oauth2/v2.0/token",
            [
                'client_id'     => config('services.microsoft.client_id'),
                'client_secret' => config('services.microsoft.client_secret'),
                'grant_type'    => 'refresh_token',
                'refresh_token' => $account->refresh_token,
                'scope'         => 'offline_access User.Read Mail.Send',
            ]
        );

        if (! $response->successful()) {
            Log::warning('[GraphMail] Track 2 token refresh failed — marking mail disconnected', [
                'user_id'    => $user->id,
                'account_id' => $account->id,
                'status'     => $response->status(),
            ]);

            $account->update(['mail_connected' => false]);
            return null;
        }

        $token = $response->json();

        $account->update([
            'access_token'      => $token['access_token'],
            'refresh_token'     => $token['refresh_token'] ?? $account->refresh_token,
            'token_expires_at'  => now()->addSeconds((int) ($token['expires_in'] ?? 3600) - 60),
        ]);

        Log::info('[GraphMail] Track 2 token refreshed', ['user_id' => $user->id]);

        return $token['access_token'];
    }

    /**
     * Send an email using the user's personal MS365 delegated token (Track 2).
     * Email appears in their personal Sent folder and arrives from their @rmflooring.ca address.
     *
     * @param  User          $user     The sending user
     * @param  string|array  $to       Single address or array of addresses
     * @param  string        $subject
     * @param  string        $body     Plain text body
     * @param  string        $type     Log type label
     * @return bool
     */
    public function sendAsUser(
        User $user,
        string|array $to,
        string $subject,
        string $body,
        string $type = 'system',
        ?array $attachment = null,
        ?array $cc = null,
        ?string $icsContent = null,
        ?int $relatedId = null,
        ?string $relatedType = null,
        ?string $pdfUrl = null,
        bool $requestReadReceipt = false,
        ?string $trackingToken = null,
        array $extraAttachments = [],
        bool $isHtml = false,
    ): bool {
        $token = $this->getUserToken($user);

        if (! $token) {
            Log::warning('[GraphMail] Track 2 sendAsUser: no valid token for user', [
                'user_id' => $user->id,
            ]);
            return false;
        }

        $senderEmail = $user->microsoftAccount?->email ?? $user->email;

        $recipients = collect((array) $to)->map(fn ($address) => [
            'emailAddress' => ['address' => $address],
        ])->values()->all();

        try {
            $message = [
                'subject' => $subject,
                'body'    => $this->buildHtmlBody($body, $trackingToken, $isHtml),
                'toRecipients' => $recipients,
            ];

            if ($requestReadReceipt) {
                $message['isReadReceiptRequested'] = true;
            }

            if (! empty($cc)) {
                $message['ccRecipients'] = collect($cc)->map(fn ($address) => [
                    'emailAddress' => ['address' => $address],
                ])->values()->all();
            }

            if ($icsContent) {
                $mime = $this->buildMimeWithCalendar(
                    from:               $senderEmail,
                    fromName:           $senderEmail,
                    to:                 (array) $to,
                    replyTo:            $senderEmail,
                    subject:            $subject,
                    body:               $body,
                    icsContent:         $icsContent,
                    attachment:         $attachment,
                    cc:                 $cc ?? [],
                    requestReadReceipt: $requestReadReceipt,
                );
                $response = Http::withToken($token)
                    ->withBody(base64_encode($mime), 'text/plain')
                    ->post('https://graph.microsoft.com/v1.0/me/sendMail');
            } else {
                $attachments = [];
                if ($attachment) {
                    $attachments[] = [
                        '@odata.type'  => '#microsoft.graph.fileAttachment',
                        'name'         => $attachment['filename'],
                        'contentType'  => 'application/pdf',
                        'contentBytes' => $attachment['content'],
                    ];
                }
                foreach ($extraAttachments as $extra) {
                    $attachments[] = [
                        '@odata.type'  => '#microsoft.graph.fileAttachment',
                        'name'         => $extra['filename'],
                        'contentType'  => $extra['mime'],
                        'contentBytes' => $extra['content'],
                    ];
                }
                if (! empty($attachments)) {
                    $message['attachments'] = $attachments;
                }
                $response = Http::withToken($token)
                    ->acceptJson()
                    ->post('https://graph.microsoft.com/v1.0/me/sendMail', [
                        'message'         => $message,
                        'saveToSentItems' => true,
                    ]);
            }

            if ($response->successful()) {
                Log::info('[GraphMail] Track 2 email sent', [
                    'user_id'  => $user->id,
                    'from'     => $senderEmail,
                    'to'       => $to,
                    'subject'  => $subject,
                ]);

                $logBase = [
                    'subject'         => $subject,
                    'status'          => 'sent',
                    'type'            => $type,
                    'track'           => 2,
                    'sent_from'       => $senderEmail,
                    'body'            => $body,
                    'cc'              => $cc ? implode(', ', $cc) : null,
                    'attachment_name' => $attachment['filename'] ?? $attachment['name'] ?? null,
                    'pdf_url'         => $pdfUrl,
                    'related_id'      => $relatedId,
                    'related_type'    => $relatedType,
                    'tracking_token'  => $trackingToken,
                ];

                foreach ((array) $to as $address) {
                    MailLog::create(array_merge($logBase, ['to' => $address]));
                }

                return true;
            }

            $errorBody = $response->body();

            Log::error('[GraphMail] Track 2 send failed', [
                'user_id' => $user->id,
                'from'    => $senderEmail,
                'to'      => $to,
                'subject' => $subject,
                'status'  => $response->status(),
                'body'    => $errorBody,
            ]);

            foreach ((array) $to as $address) {
                MailLog::create([
                    'to'        => $address,
                    'subject'   => $subject,
                    'status'    => 'failed',
                    'type'      => $type,
                    'track'     => 2,
                    'sent_from' => $senderEmail,
                    'error'     => $errorBody,
                ]);
            }

            $this->notifyAdminOfFailure(implode(', ', (array) $to), $subject, "Track 2 — {$senderEmail}", $errorBody);

            return false;

        } catch (\Throwable $e) {
            Log::error('[GraphMail] Track 2 exception during sendAsUser', [
                'user_id' => $user->id,
                'to'      => $to,
                'subject' => $subject,
                'error'   => $e->getMessage(),
            ]);

            foreach ((array) $to as $address) {
                MailLog::create([
                    'to'        => $address,
                    'subject'   => $subject,
                    'status'    => 'failed',
                    'type'      => $type,
                    'track'     => 2,
                    'sent_from' => $senderEmail ?? null,
                    'error'     => $e->getMessage(),
                ]);
            }

            $this->notifyAdminOfFailure(implode(', ', (array) $to), $subject, "Track 2 — {$senderEmail}", $e->getMessage());

            return false;
        }
    }

    // =========================================================================
    // Admin failure notification
    // =========================================================================

    private function buildHtmlBody(string $body, ?string $trackingToken = null, bool $isHtml = false): array
    {
        $pixel = $trackingToken
            ? '<img src="' . url('/t/' . $trackingToken) . '" width="1" height="1" style="display:block;width:1px;height:1px;border:0;" alt="" />'
            : '';

        if ($isHtml) {
            $html = $body . $pixel;
        } else {
            $escaped = nl2br(htmlspecialchars($body, ENT_QUOTES, 'UTF-8'));
            $html    = '<div style="font-family:sans-serif;font-size:14px;line-height:1.6;color:#222;">'
                     . $escaped
                     . $pixel
                     . '</div>';
        }

        return ['contentType' => 'HTML', 'content' => $html];
    }

    private function notifyAdminOfFailure(string $failedTo, string $subject, string $track, string $error): void
    {
        // Prevent recursion if the notification email itself fails
        if (self::$sendingFailureNotification) {
            return;
        }

        // Rate-limit: at most one notification every 5 minutes
        if (Cache::has('mail_failure_notification_sent')) {
            return;
        }

        self::$sendingFailureNotification = true;
        Cache::put('mail_failure_notification_sent', true, now()->addMinutes(5));

        try {
            $token = $this->getAppToken();

            $from     = Setting::get('mail_from_address', 'reception@rmflooring.ca');
            $fromName = Setting::get('mail_from_name', 'RM Flooring Notifications');
            $adminEmail = 'richard@rmflooring.ca';

            $body = "A Floor Manager email failed to send.\n\n"
                  . "Failed recipient: {$failedTo}\n"
                  . "Subject: {$subject}\n"
                  . "Track: {$track}\n"
                  . "Error: {$error}\n\n"
                  . "Check the email log at: " . url('/admin/settings/mail');

            Http::withToken($token)
                ->acceptJson()
                ->post("https://graph.microsoft.com/v1.0/users/{$from}/sendMail", [
                    'message' => [
                        'subject'      => '[Floor Manager] Email delivery failure',
                        'body'         => ['contentType' => 'Text', 'content' => $body],
                        'toRecipients' => [['emailAddress' => ['address' => $adminEmail]]],
                        'from'         => ['emailAddress' => ['address' => $from, 'name' => $fromName]],
                    ],
                    'saveToSentItems' => false,
                ]);
        } catch (\Throwable $e) {
            Log::warning('[GraphMail] Could not send admin failure notification', ['error' => $e->getMessage()]);
        } finally {
            self::$sendingFailureNotification = false;
        }
    }
}
