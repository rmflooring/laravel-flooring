<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AgentSetting extends Model
{
    protected $fillable = [
        'admin_notification_email',
        'allowed_sender_domains',
        'allowed_sender_addresses',
        'rate_limit_per_sender_per_hour',
        'daily_messages_per_user',
    ];

    protected $casts = [
        'allowed_sender_domains' => 'array',
        'allowed_sender_addresses' => 'array',
    ];

    /**
     * agent_settings is a single-row config table — fetch (or lazily create) that row.
     */
    public static function current(): self
    {
        return static::query()->firstOrCreate([]);
    }

    /**
     * Who may email the agent is now the admin-managed AgentEmailSender list. The old
     * allowed_sender_domains / allowed_sender_addresses columns were migrated into it
     * and are no longer read.
     */
    public function isSenderAllowed(string $email): bool
    {
        return AgentEmailSender::allows($email);
    }
}
