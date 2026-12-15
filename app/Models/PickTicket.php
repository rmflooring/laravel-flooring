<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class PickTicket extends Model
{
    protected $guarded = ['id', 'pt_number'];

    protected $casts = [
        'delivery_date' => 'date',
        'ready_at'      => 'datetime',
        'picked_at'     => 'datetime',
        'staged_at'     => 'datetime',
        'delivered_at'  => 'datetime',
        'returned_at'   => 'datetime',
        'unstaged_at'   => 'datetime',
    ];

    const FULFILLMENT_TYPES = [
        'pickup'   => 'Pickup',
        'delivery' => 'Delivery',
    ];

    /*
     * Flow (see the 2026_12_15 pick-ticket migration):
     *   pending "Stock In"      — system: stock arrived for the job, not requested yet
     *   ready   "Ready to Pick" — admin requested it; on the warehouse to-do list
     *   picked  "Picked"        — warehouse pulled it off the shelves
     *   staged  "Staged"        — warehouse set it in a staging spot (staging_location)
     *   partially_delivered / delivered — "Picked Up" for pickups, "Delivered" for deliveries
     */
    const ACTIVE_STATUSES = ['pending', 'ready', 'picked', 'staged', 'partially_delivered'];

    /** Requested by an admin and not finished — what the warehouse works from. */
    const WAREHOUSE_STATUSES = ['ready', 'picked', 'staged', 'partially_delivered'];

    /** Requested but nothing has left the building yet — the request can still be changed or cancelled. */
    const REQUEST_OPEN_STATUSES = ['ready', 'picked', 'staged'];

    const STATUSES = ['pending', 'ready', 'picked', 'staged', 'partially_delivered', 'delivered', 'returned', 'cancelled'];

    const STATUS_LABELS = [
        'pending'             => 'Stock In',
        'ready'               => 'Ready to Pick',
        'picked'              => 'Picked',
        'staged'              => 'Staged',
        'partially_delivered' => 'Partial',
        'delivered'           => 'Delivered',
        'returned'            => 'Returned',
        'cancelled'           => 'Cancelled',
    ];

    /** Badge colours, shared by every page that shows a pick ticket status. */
    const STATUS_COLORS = [
        'pending'             => '#6b7280', // gray
        'ready'               => '#2563eb', // blue
        'picked'              => '#7c3aed', // purple
        'staged'              => '#ea580c', // orange
        'partially_delivered' => '#ca8a04', // yellow-600
        'delivered'           => '#16a34a', // green
        'returned'            => '#d97706', // amber
        'cancelled'           => '#9ca3af', // light gray
    ];

    /** Status label for a given status + fulfillment type ("Picked Up" vs "Delivered"). */
    public static function labelFor(string $status, ?string $fulfillmentType = null): string
    {
        if ($fulfillmentType === 'pickup') {
            if ($status === 'delivered') {
                return 'Picked Up';
            }
            if ($status === 'partially_delivered') {
                return 'Partly Picked Up';
            }
        }
        if ($fulfillmentType === 'delivery' && $status === 'partially_delivered') {
            return 'Partly Delivered';
        }

        return self::STATUS_LABELS[$status] ?? ucfirst($status);
    }

    protected static function booted(): void
    {
        static::creating(function (PickTicket $pt) {
            // Generate pt_number: {seq}-{sale_number} or just {seq} for non-sale tickets
            $saleSuffix = '';
            if (! empty($pt->sale_id)) {
                $saleNumber = DB::table('sales')->where('id', $pt->sale_id)->value('sale_number');
                if ($saleNumber) {
                    $saleSuffix = '-' . $saleNumber;
                }
            }

            for ($attempt = 0; $attempt < 10; $attempt++) {
                $max = DB::table('pick_tickets')
                    ->selectRaw("MAX(CAST(SUBSTRING_INDEX(pt_number, '-', 1) AS UNSIGNED)) as max_num")
                    ->value('max_num');

                $nextNum   = ((int) $max) + 1 + $attempt;
                $candidate = $nextNum . $saleSuffix;

                if (! DB::table('pick_tickets')->where('pt_number', $candidate)->exists()) {
                    $pt->pt_number = $candidate;
                    break;
                }
            }

            if (empty($pt->pt_number)) {
                throw new \RuntimeException('Could not generate a unique PT number.');
            }

            if (auth()->check()) {
                $pt->created_by ??= auth()->id();
                $pt->updated_by  = auth()->id();
            }
        });

        static::updating(function (PickTicket $pt) {
            if (auth()->check()) {
                $pt->updated_by = auth()->id();
            }
        });
    }

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function workOrder(): BelongsTo
    {
        return $this->belongsTo(WorkOrder::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(PickTicketItem::class)->orderBy('sort_order');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function unstagedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'unstaged_by');
    }

    public function calendarEvent(): BelongsTo
    {
        return $this->belongsTo(\App\Models\CalendarEvent::class, 'calendar_event_id');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::labelFor($this->status, $this->fulfillment_type);
    }

    public function getStatusColorAttribute(): string
    {
        return self::STATUS_COLORS[$this->status] ?? '#6b7280';
    }

    /** "Record Pickup" / "Record Delivery" — the last step's wording. */
    public function getHandoffLabelAttribute(): string
    {
        return $this->fulfillment_type === 'pickup' ? 'Pickup' : 'Delivery';
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function pickedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'picked_by');
    }

    public function stagedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staged_by');
    }

    public function getFulfillmentTypeLabelAttribute(): ?string
    {
        return self::FULFILLMENT_TYPES[$this->fulfillment_type] ?? null;
    }
}
