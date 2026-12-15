<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One message in an Agent page chat — the user's prompt or the agent's reply. */
class AgentChatMessage extends Model
{
    protected $fillable = ['agent_chat_id', 'role', 'content', 'cards', 'context', 'is_error'];

    protected $casts = [
        'cards' => 'array',
        'is_error' => 'boolean',
    ];

    public function chat(): BelongsTo
    {
        return $this->belongsTo(AgentChat::class, 'agent_chat_id');
    }
}
