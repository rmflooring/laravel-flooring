<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An employee's approved hours for one weekday (0 = Sunday). No row = day off. */
class EmployeeSchedule extends Model
{
    public const WEEKDAYS = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];

    protected $fillable = ['employee_id', 'weekday', 'start_time', 'end_time', 'break_minutes'];

    public function employee()
    {
        return $this->belongsTo(Employee::class);
    }
}
