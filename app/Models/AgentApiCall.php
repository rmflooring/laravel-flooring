<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One Claude API request made by an agent — model and token usage, for cost tracking. */
class AgentApiCall extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
