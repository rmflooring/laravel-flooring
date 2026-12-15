<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * An email address allowed to send requests to the agent inbox. Managed by admins
 * on Admin → Settings → AI Agent.
 */
class AgentEmailSender extends Model
{
    protected $fillable = ['email', 'name', 'is_active', 'created_by'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        static::saving(function (self $sender) {
            $sender->email = strtolower(trim($sender->email));
        });
    }

    public static function allows(string $email): bool
    {
        return static::where('email', strtolower(trim($email)))->where('is_active', true)->exists();
    }

    /** The FM user account with the same email, if there is one. */
    public function user()
    {
        return $this->hasOne(User::class, 'email', 'email');
    }
}
