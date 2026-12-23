<?php

namespace App\Services;

use App\Jobs\SendPushNotification;
use App\Models\Employee;
use App\Models\Installer;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

/**
 * Push notifications for the mobile app (/m).
 *
 * Each user turns notifications on per phone (push_subscriptions) and picks which
 * types they want on the mobile Notifications page (users.push_preferences; a type
 * missing from the preferences counts as on). A type with permissions only goes to
 * users who have one of them (or the admin role); the "assigned to me" and reminder
 * types only ever go to the person involved, so they need no permission.
 */
class PushNotificationService
{
    public const TYPES = [
        'sms' => [
            'label'       => 'New SMS messages',
            'help'        => 'A customer texts the SMS inbox.',
            'permissions' => ['use sms on mobile'], // tapping it opens the mobile SMS inbox, which needs this
        ],
        'leads' => [
            'label'       => 'New leads',
            'help'        => 'A new lead comes in from the website.',
            'permissions' => ['view leads', 'manage leads'],
        ],
        'messages' => [
            'label'       => 'Messages to me',
            'help'        => 'Someone sends you an internal message or replies in one of your conversations.',
            'permissions' => null,
        ],
        'rfm_assigned' => [
            'label'       => 'RFMs assigned to me',
            'help'        => 'A new or reassigned RFM where you are the estimator or installer.',
            'permissions' => null,
        ],
        'work_order_assigned' => [
            'label'       => 'Work orders assigned to me',
            'help'        => 'A work order is assigned to your installer account.',
            'permissions' => null,
        ],
        'rfm_reminder' => [
            'label'       => 'RFM reminders',
            'help'        => 'One hour before an RFM you are on.',
            'permissions' => null,
        ],
        'pick_requested' => [
            'label'         => 'Pick tickets to pick',
            'help'          => 'An admin requests material for an installer pickup or a delivery.',
            'permissions'   => ['view pick tickets'],
            // On by default only for warehouse staff; anyone else with access can turn it on.
            'default_roles' => ['Warehouse'],
        ],
        'showroom_reminder' => [
            'label'       => 'Showroom visit reminders',
            'help'        => 'One hour before a showroom visit you are hosting.',
            'permissions' => null,
        ],
        'time_clock' => [
            'label'       => 'Clock-out reminders',
            'help'        => 'You are still clocked in an hour after your scheduled end.',
            'permissions' => null,
        ],
    ];

    /** Minutes before an RFM / showroom visit that its reminder is pushed */
    public const REMINDER_MINUTES = 60;

    public function isConfigured(): bool
    {
        return (bool) (config('services.webpush.public_key') && config('services.webpush.private_key'));
    }

    // ── Who gets what ────────────────────────────────────────────────────────

    /** Types this user can see and turn on (has the permission, or the type needs none). */
    public function availableTypes(User $user): array
    {
        return array_keys(array_filter(self::TYPES, fn ($def) => $this->hasAccess($user, $def['permissions'])));
    }

    public function wants(User $user, string $type): bool
    {
        if (! isset(self::TYPES[$type]) || ! $this->hasAccess($user, self::TYPES[$type]['permissions'])) {
            return false;
        }

        $default = isset(self::TYPES[$type]['default_roles'])
            ? $user->hasAnyRole(self::TYPES[$type]['default_roles'])
            : true;

        return (bool) (($user->push_preferences ?? [])[$type] ?? $default);
    }

    private function hasAccess(User $user, ?array $permissions): bool
    {
        if (! $permissions || $user->hasRole('admin')) {
            return true;
        }

        foreach ($permissions as $permission) {
            // can() rather than hasPermissionTo(): it is false (not an exception) for an unknown permission
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }

    /** The FM user for an employee (estimator, showroom host): matched on email, since employees have no user link. */
    public function userForEmployee(?int $employeeId): ?User
    {
        $email = $employeeId ? Employee::whereKey($employeeId)->value('email') : null;

        return $email ? User::whereRaw('LOWER(email) = ?', [mb_strtolower(trim($email))])->first() : null;
    }

    public function userForInstaller(?int $installerId): ?User
    {
        $userId = $installerId ? Installer::whereKey($installerId)->value('user_id') : null;

        return $userId ? User::find($userId) : null;
    }

    // ── Sending ──────────────────────────────────────────────────────────────

    /**
     * Queue a notification to the given users (ids or models), skipping anyone who
     * doesn't want this type or has no phone set up. Sent after the current DB
     * transaction commits, through the queue, so the request isn't slowed down.
     */
    public function notifyUsers(iterable $users, string $type, string $title, string $body, ?string $url = null, ?string $tag = null): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        $ids = collect($users)
            ->map(fn ($u) => $u instanceof User ? $u : User::find($u))
            ->filter()
            ->unique('id')
            ->filter(fn (User $u) => $this->wants($u, $type))
            ->pluck('id')
            ->values()
            ->all();

        if (! $ids) {
            return;
        }

        $ids = PushSubscription::whereIn('user_id', $ids)->distinct()->pluck('user_id')->all();

        if ($ids) {
            SendPushNotification::dispatch($ids, $this->payload($title, $body, $url, $tag ?? $type))->afterCommit();
        }
    }

    /** Queue a notification to everyone who has access to this type and wants it (e.g. new SMS, new lead). */
    public function notifyEveryone(string $type, string $title, string $body, ?string $url = null, ?string $tag = null): void
    {
        if (! $this->isConfigured()) {
            return;
        }

        $users = User::whereHas('pushSubscriptions')->get();

        $this->notifyUsers($users, $type, $title, $body, $url, $tag);
    }

    public function payload(string $title, string $body, ?string $url = null, ?string $tag = null): array
    {
        return [
            'title' => mb_strimwidth($title, 0, 80, '…'),
            'body'  => mb_strimwidth($body, 0, 180, '…'),
            'url'   => $url ?: url('/m'),
            'tag'   => $tag,
        ];
    }

    /**
     * Send now (used by the queued job and the Test button). Removes subscriptions
     * the push service says are gone (phone unsubscribed or app removed).
     *
     * @return int number of phones it was delivered to
     */
    public function sendNow(Collection $subscriptions, array $payload): int
    {
        if (! $this->isConfigured() || $subscriptions->isEmpty()) {
            return 0;
        }

        $webPush = new WebPush([
            'VAPID' => [
                'subject'    => config('services.webpush.subject'),
                'publicKey'  => config('services.webpush.public_key'),
                'privateKey' => config('services.webpush.private_key'),
            ],
        ], ['TTL' => 3600, 'urgency' => 'high']);

        $byEndpoint = $subscriptions->keyBy('endpoint');
        $json       = json_encode($payload);

        foreach ($subscriptions as $sub) {
            $webPush->queueNotification(Subscription::create([
                'endpoint'        => $sub->endpoint,
                'publicKey'       => $sub->public_key,
                'authToken'       => $sub->auth_token,
                'contentEncoding' => 'aes128gcm',
            ]), $json);
        }

        $delivered = 0;
        foreach ($webPush->flush() as $report) {
            $sub = $byEndpoint->get($report->getEndpoint());

            if ($report->isSuccess()) {
                $delivered++;
                $sub?->update(['last_used_at' => now()]);
            } elseif ($report->isSubscriptionExpired()) {
                $sub?->delete();
            } else {
                Log::warning('[Push] Delivery failed', [
                    'subscription_id' => $sub?->id,
                    'reason'          => $report->getReason(),
                ]);
            }
        }

        return $delivered;
    }
}
