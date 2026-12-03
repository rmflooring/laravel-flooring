<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One line of a per-delivery packing list: a snapshot of what went out on that trip.
 */
class PackingListItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'quantity'             => 'decimal:2',
        'previously_delivered' => 'decimal:2',
        'ordered_qty'          => 'decimal:2',
    ];

    public function packingList(): BelongsTo
    {
        return $this->belongsTo(PackingList::class);
    }

    public function pickTicketItem(): BelongsTo
    {
        return $this->belongsTo(PickTicketItem::class);
    }
}
