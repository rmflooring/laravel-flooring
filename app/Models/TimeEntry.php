<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One clock-in → clock-out shift. counted_minutes is time inside the approved schedule
 * (after rounding); extra_minutes is time outside it, which only counts once an admin
 * approves it (extra_approved_minutes).
 */
class TimeEntry extends Model
{
    protected $fillable = [
        'employee_id', 'user_id', 'work_date', 'clock_in_at', 'clock_out_at',
        'sched_start', 'sched_end', 'sched_break_minutes',
        'counted_minutes', 'extra_minutes', 'extra_approved_minutes', 'extra_status',
        'reviewed_by', 'reviewed_at', 'review_note', 'status', 'source', 'note', 'reminded_at', 'auto_closed',
    ];

    protected $casts = [
        'work_date'    => 'date',
        'clock_in_at'  => 'datetime',
        'clock_out_at' => 'datetime',
        'sched_start'  => 'datetime',
        'sched_end'    => 'datetime',
        'reviewed_at'  => 'datetime',
        'reminded_at'  => 'datetime',
        'auto_closed'  => 'boolean',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isOpen(): bool
    {
        return $this->clock_out_at === null;
    }

    /** Extra minutes that count right now (approved only). */
    public function approvedExtraMinutes(): int
    {
        return $this->extra_status === 'approved' ? (int) $this->extra_approved_minutes : 0;
    }

    public function pendingExtraMinutes(): int
    {
        return $this->extra_status === 'pending' ? (int) $this->extra_minutes : 0;
    }
}
