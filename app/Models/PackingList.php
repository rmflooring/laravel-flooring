<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class PackingList extends Model
{
    protected $guarded = ['id', 'pl_number'];

    protected $casts = [
        'received_date' => 'date',
        'delivered_at'  => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (PackingList $pl) {
            // Generate pl_number: PL-{pt_number}
            $ptNumber = PickTicket::find($pl->pick_ticket_id)?->pt_number ?? 'X';
            $base     = 'PL-' . $ptNumber;
            $candidate = $base;
            $attempt   = 0;

            while (DB::table('packing_lists')->where('pl_number', $candidate)->exists()) {
                $attempt++;
                $candidate = $base . '-' . $attempt;
            }

            $pl->pl_number = $candidate;
        });

        static::creating(function (PackingList $pl) {
            if (auth()->check()) {
                $pl->created_by = $pl->created_by ?? auth()->id();
                $pl->updated_by = auth()->id();
            }
        });

        static::updating(function (PackingList $pl) {
            if (auth()->check()) {
                $pl->updated_by = auth()->id();
            }
        });
    }

    public function pickTicket(): BelongsTo
    {
        return $this->belongsTo(PickTicket::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PackingListItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Per-delivery packing lists (created when a delivery is recorded) carry their
     * own item snapshot. Older ones have none and show the pick ticket's running
     * delivered totals instead.
     */
    public function isPerDelivery(): bool
    {
        return $this->items->isNotEmpty();
    }

    /**
     * The lines to show on screen and on the PDF, grouped by room name ('' = none).
     * Each line: name, unit, this (qty on this list), and for per-delivery lists
     * previous (earlier trips), ordered and remaining.
     *
     * Expects items.pickTicketItem.saleItem.room (per-delivery) or
     * pickTicket.items.saleItem.room (older lists) to be loaded.
     */
    public function linesByRoom(): \Illuminate\Support\Collection
    {
        if ($this->isPerDelivery()) {
            $lines = $this->items->map(fn (PackingListItem $item) => (object) [
                'room'      => $item->pickTicketItem?->saleItem?->room?->room_name ?? '',
                'name'      => $item->item_name,
                'unit'      => $item->unit,
                'this'      => (float) $item->quantity,
                'previous'  => (float) $item->previously_delivered,
                'ordered'   => (float) $item->ordered_qty,
                'remaining' => max(0, round((float) $item->ordered_qty - (float) $item->previously_delivered - (float) $item->quantity, 2)),
            ]);
        } else {
            $lines = $this->pickTicket->items
                ->filter(fn ($item) => (float) $item->delivered_qty > 0)
                ->map(fn ($item) => (object) [
                    'room'      => $item->saleItem?->room?->room_name ?? '',
                    'name'      => $item->item_name,
                    'unit'      => $item->unit,
                    'this'      => (float) $item->delivered_qty,
                    'previous'  => null,
                    'ordered'   => null,
                    'remaining' => null,
                ]);
        }

        return $lines->groupBy('room');
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
