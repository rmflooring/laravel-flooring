<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A one-off schedule change for a date: a day off, or different hours. */
class EmployeeScheduleOverride extends Model
{
    protected $fillable = ['employee_id', 'date', 'is_off', 'start_time', 'end_time', 'break_minutes', 'note', 'created_by'];

    protected $casts = [
        'date'   => 'date',
        'is_off' => 'boolean',
    ];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
