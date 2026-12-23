<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An admin's decision on one day's overtime for one employee. */
class TimeOvertimeDecision extends Model
{
    protected $fillable = ['employee_id', 'work_date', 'reviewed_minutes', 'approved_minutes', 'reviewed_by', 'note'];

    protected $casts = ['work_date' => 'date'];

    public function reviewer()
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
