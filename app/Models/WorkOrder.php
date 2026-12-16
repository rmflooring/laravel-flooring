<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class WorkOrder extends Model
{
    use SoftDeletes;

    protected $guarded = ['id', 'wo_number'];

    protected $casts = [
        'scheduled_date'      => 'date',
        'scheduled_end_date'  => 'date',
        'sent_at'             => 'datetime',
        'sms_reminder_sent_at'=> 'datetime',
        'deleted_at'          => 'datetime',
    ];

    const STATUSES = [
        'created', 'scheduled', 'in_progress', 'partial',
        'site_not_ready', 'needs_levelling', 'needs_attention',
        'completed', 'cancelled',
    ];

    const STATUS_LABELS = [
        'created'         => 'Created',
        'scheduled'       => 'Scheduled',
        'in_progress'     => 'In Progress',
        'partial'         => 'Partially Complete',
        'site_not_ready'  => 'Site Not Ready',
        'needs_levelling' => 'Needs Levelling',
        'needs_attention' => 'Needs Attention',
        'completed'       => 'Completed',
        'cancelled'       => 'Cancelled',
    ];

    // Statuses an installer can set from the mobile portal
    const INSTALLER_STATUSES = [
        'in_progress'     => 'In Progress',
        'partial'         => 'Partially Complete',
        'site_not_ready'  => 'Site Not Ready',
        'needs_levelling' => 'Needs Levelling',
        'needs_attention' => 'Needs Attention',
        'completed'       => 'Completed',
    ];

    protected static function booted(): void
    {
        static::creating(function (WorkOrder $wo) {
            $saleNumber = DB::table('sales')->where('id', $wo->sale_id)->value('sale_number');

            for ($attempt = 0; $attempt < 10; $attempt++) {
                $max = DB::table('work_orders')
                    ->selectRaw("MAX(CAST(SUBSTRING_INDEX(wo_number, '-', 1) AS UNSIGNED)) as max_num")
                    ->value('max_num');

                $nextNum   = ((int) $max) + 1 + $attempt;
                $candidate = $nextNum . ($saleNumber ? '-' . $saleNumber : '');

                if (! DB::table('work_orders')->where('wo_number', $candidate)->exists()) {
                    $wo->wo_number = $candidate;
                    break;
                }
            }

            if (empty($wo->wo_number)) {
                throw new \RuntimeException('Could not generate a unique WO number.');
            }

            if (auth()->check()) {
                $wo->created_by = $wo->created_by ?? auth()->id();
                $wo->updated_by = auth()->id();
            }
        });

        static::updating(function (WorkOrder $wo) {
            if (auth()->check()) {
                $wo->updated_by = auth()->id();
            }
        });
    }

    // ── Accessors ─────────────────────────────────────────────────

    /**
     * Why this work order can't be marked Completed, or null if it can: the install date
     * (start date) is still in the future. Pass the date being saved when it's changing
     * in the same form; with no date at all there's nothing to check against.
     */
    public function completionBlockedReason(?string $scheduledDate = null, bool $dateGiven = false): ?string
    {
        $date = $dateGiven
            ? ($scheduledDate ? \Illuminate\Support\Carbon::parse($scheduledDate) : null)
            : $this->scheduled_date;

        if (! $date || $date->copy()->startOfDay()->lte(now()->startOfDay())) {
            return null;
        }

        return 'This work order can\'t be marked Completed yet: the install date is '
            . $date->format('D M j, Y') . ', which is in the future. If the job was done early, change the start date to the day it was done.';
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUS_LABELS[$this->status] ?? ucfirst($this->status);
    }

    public function getCalendarSyncedAttribute(): bool
    {
        return ! empty($this->calendar_event_id);
    }

    public function getGrandTotalAttribute(): float
    {
        return (float) $this->items->sum('cost_total');
    }

    // ── Relationships ─────────────────────────────────────────────

    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    public function installer(): BelongsTo
    {
        return $this->belongsTo(Installer::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(WorkOrderItem::class)->orderBy('sort_order');
    }

    public function bills(): HasMany
    {
        return $this->hasMany(Bill::class)->whereNotIn('status', ['voided'])->latest();
    }

    public function calendarEvent(): BelongsTo
    {
        return $this->belongsTo(CalendarEvent::class, 'calendar_event_id');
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
