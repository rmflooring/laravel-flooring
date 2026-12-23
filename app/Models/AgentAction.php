<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A record the Agent page created or changed, kept so it can be undone. */
class AgentAction extends Model
{
    protected $fillable = [
        'agent_chat_id', 'user_id', 'action', 'subject_type', 'subject_id',
        'before', 'after', 'undone_at', 'undone_by',
    ];

    protected $casts = [
        'before' => 'array',
        'after' => 'array',
        'undone_at' => 'datetime',
    ];

    public function chat(): BelongsTo
    {
        return $this->belongsTo(AgentChat::class, 'agent_chat_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function label(): string
    {
        return match ($this->action) {
            'create_customer' => 'Created customer',
            'create_opportunity' => 'Created opportunity',
            'update_opportunity' => 'Updated opportunity',
            'create_rfm' => 'Booked measure',
            'update_rfm' => 'Changed measure',
            'attach_files' => 'Attached files',
            'add_note' => 'Added note',
            'create_estimate' => 'Started estimate',
            'create_purchase_order' => 'Created purchase order',
            'allocate_inventory' => 'Allocated stock',
            'create_rfc' => 'Created RFC',
            'receive_rfc' => 'Received RFC into inventory',
            default => $this->action,
        };
    }
}
