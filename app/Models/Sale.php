<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use OwenIt\Auditing\Contracts\Auditable;

class Sale extends Model implements Auditable
{
    use SoftDeletes, \OwenIt\Auditing\Auditable;

    protected array $auditExclude = ['condition_body'];

    // Protect sale_number from mass assignment (non-editable)
    public const WEB_STATUSES = [
        'new'       => 'New',
        'confirmed' => 'Confirmed',
        'ready'     => 'Ready for pickup',
        'picked_up' => 'Picked up',
        'refunded'  => 'Refunded',
    ];

    protected $guarded = ['id', 'sale_number'];

    protected $casts = [
        'web_status_at'        => 'datetime',
        'web_ready_at'         => 'datetime',
        'web_reminder_sent_at' => 'datetime',
        'web_order_data'       => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (Sale $sale) {
            // If set internally, keep it
            if (!empty($sale->sale_number)) {
                return;
            }

            for ($attempt = 0; $attempt < 10; $attempt++) {
                $max = DB::table('sales')
                    ->selectRaw("MAX(CAST(sale_number AS UNSIGNED)) as max_num")
                    ->value('max_num');

                $nextNum   = ((int) $max) + 1 + $attempt;
                $candidate = (string) $nextNum;

                if (! DB::table('sales')->where('sale_number', $candidate)->exists()) {
                    $sale->sale_number = $candidate;
                    return;
                }
            }

            throw new \RuntimeException('Could not generate a unique sale number.');
        });

        // While a change order is open (draft/sent) the sale stays Change In Progress.
        // Saving the sale form, emailing the sale or invoicing used to knock it back to
        // Open/Sent/Approved, which reopened POs and work orders for unapproved changes.
        // Approving or cancelling the CO closes it first, so those still move the sale on.
        static::updating(function (Sale $sale) {
            if ($sale->isDirty('status')
                && $sale->status !== 'change_in_progress'
                && $sale->hasOpenChangeOrder()) {
                \Illuminate\Support\Facades\Log::info('[Sale] kept Change In Progress while a change order is open', [
                    'sale_id'   => $sale->id,
                    'attempted' => $sale->status,
                ]);
                $sale->status = 'change_in_progress';
            }
        });
    }

    /** A draft or sent change order exists, so the sale's items hold unapproved changes. */
    public function hasOpenChangeOrder(): bool
    {
        return SaleChangeOrder::where('sale_id', $this->id)->whereIn('status', ['draft', 'sent'])->exists();
    }

    /** Change In Progress, or an open change order: no new POs or work orders. */
    public function hasActiveChangeOrder(): bool
    {
        return $this->status === 'change_in_progress' || $this->hasOpenChangeOrder();
    }

    public function deposits(): HasMany
    {
        return $this->hasMany(SalePayment::class)->orderBy('payment_date');
    }

    public function creditApplications(): HasMany
    {
        return $this->hasMany(CustomerCreditApplication::class);
    }

    public function getAmountPaidAttribute(): float
    {
        return round((float) $this->deposits->sum('amount'), 2);
    }

    public function getBalanceDueAttribute(): float
    {
        return round(
            (float) $this->grand_total - $this->amount_paid - (float) $this->creditApplications->sum('amount'),
            2
        );
    }

    public function getIsOverpaidAttribute(): bool
    {
        return $this->balance_due < -0.005;
    }

    /**
     * The customer credits/deposits/payments are attributed to — mirrors
     * QboSyncService::pushInvoice()'s bill-to resolution (job site -> parent -> the
     * sale's own free-text customer link).
     */
    public function getBillToCustomerAttribute(): ?Customer
    {
        $this->loadMissing(['opportunity.jobSiteCustomer.parent', 'opportunity.parentCustomer', 'customer']);

        $opportunity = $this->opportunity;
        $jobSite     = $opportunity?->jobSiteCustomer;
        $parent      = $jobSite?->parent ?? $opportunity?->parentCustomer;

        return $jobSite ?? $parent ?? $this->customer;
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->orderByDesc('created_at');
    }

    public function activeInvoices(): HasMany
    {
        return $this->hasMany(Invoice::class)->whereNotIn('status', ['voided']);
    }

    /**
     * Statuses where the job is go-ahead: POs, work orders and change orders can be made.
     * In Progress is Approved with work started, so it counts too.
     */
    public const WORK_STATUSES = ['approved', 'scheduled', 'in_progress'];

    public function isApprovedForWork(): bool
    {
        return in_array($this->status, self::WORK_STATUSES, true);
    }

    /**
     * Where an Approved / Scheduled job sale should be, from its work orders (not cancelled):
     *   any install date today or earlier -> in_progress
     *   any install date in the future    -> scheduled
     *   no dated work orders              -> approved
     * Returns that status only when it differs from the current one, else null. Never
     * touches In Progress (it doesn't go backwards), On Hold, Change In Progress, invoiced,
     * cancelled, quick sales or web orders.
     */
    public function scheduleStatusChange(): ?string
    {
        if (! in_array($this->status, ['approved', 'scheduled'], true) || $this->is_quick_sale || $this->web_order_number) {
            return null;
        }

        $dated = $this->workOrders()
            ->where('status', '<>', 'cancelled')
            ->whereNotNull('scheduled_date');

        $target = match (true) {
            (clone $dated)->whereDate('scheduled_date', '<=', now()->toDateString())->exists() => 'in_progress',
            (clone $dated)->exists() => 'scheduled',
            default => 'approved',
        };

        return $target !== $this->status ? $target : null;
    }

    /**
     * Apply scheduleStatusChange(). Runs when a work order is saved or deleted, every
     * night (`sales:sync-work-status`, for install dates arriving), and after a change
     * order or a full void puts the sale back to Approved. Returns the new status, if any.
     */
    public function syncScheduleStatus(): ?string
    {
        $target = $this->scheduleStatusChange();

        if ($target) {
            $this->update(['status' => $target]);
        }

        return $target;
    }

    public function changeOrders(): HasMany
    {
        return $this->hasMany(SaleChangeOrder::class)->orderByDesc('created_at');
    }

    public function activeChangeOrder(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(SaleChangeOrder::class)->whereIn('status', ['draft', 'sent'])->latest();
    }

    public function purchaseOrders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class)->orderByDesc('created_at');
    }

    public function workOrders(): HasMany
    {
        return $this->hasMany(WorkOrder::class)->orderByDesc('created_at');
    }

    public function customerReturns(): HasMany
    {
        return $this->hasMany(CustomerReturn::class);
    }

    public function quickReturns(): HasMany
    {
        return $this->hasMany(QuickReturn::class)->orderByDesc('created_at');
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(SaleRoom::class)->orderBy('sort_order');
    }

    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    public function sourceEstimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class, 'source_estimate_id');
    }

    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
	
	public function salesperson1Employee(): BelongsTo
	{
		return $this->belongsTo(\App\Models\Employee::class, 'salesperson_1_employee_id');
	}

	public function salesperson2Employee(): BelongsTo
	{
		return $this->belongsTo(\App\Models\Employee::class, 'salesperson_2_employee_id');
	}

	public function creator(): BelongsTo
	{
		return $this->belongsTo(\App\Models\User::class, 'created_by');
	}

	public function updater(): BelongsTo
	{
		return $this->belongsTo(\App\Models\User::class, 'updated_by');
	}
}