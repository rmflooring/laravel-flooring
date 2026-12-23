<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A locked (approved) pay period. A period with no row is open. */
class TimePayPeriod extends Model
{
    protected $fillable = ['start_date', 'end_date', 'locked_by', 'locked_at'];

    protected $casts = [
        'start_date' => 'date',
        'end_date'   => 'date',
        'locked_at'  => 'datetime',
    ];

    public function locker()
    {
        return $this->belongsTo(User::class, 'locked_by');
    }
}
