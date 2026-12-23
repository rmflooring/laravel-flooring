<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Log of admin corrections and approvals to time, with the reason. */
class TimeEntryChange extends Model
{
    protected $fillable = ['employee_id', 'time_entry_id', 'work_date', 'action', 'before', 'after', 'reason', 'user_id'];

    protected $casts = [
        'work_date' => 'date',
        'before'    => 'array',
        'after'     => 'array',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
