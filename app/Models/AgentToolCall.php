<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Audit log: one row per tool an agent called, with its input and outcome. */
class AgentToolCall extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = [
        'input' => 'array',
        'is_error' => 'boolean',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function task()
    {
        return $this->belongsTo(AgentTask::class, 'agent_task_id');
    }
}
