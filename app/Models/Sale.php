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
    public const WORK_STATUSES = ['approved', 'in_progress'];

    public function isApprovedForWork(): bool
    {
        return in_array($this->status, self::WORK_STATUSES, true);
    }

    /**
     * Approved -> In Progress on the first install date: once any of its work orders
     * (not cancelled) has a start date of today or earlier. Run every morning by
     * `sales:mark-in-progress`, when a work order is saved with such a date, and after a
     * change order puts the sale back to Approved. Only ever moves an Approved job sale
     * forward; quick sales and web orders keep their own flow.
     */
    public function installHasStarted(): bool
    {
        if ($this->status !== 'approved' || $this->is_quick_sale || $this->web_order_number) {
            return false;
        }

        return $this->workOrders()
            ->where('status', '<>', 'cancelled')
            ->whereNotNull('scheduled_date')
            ->whereDate('scheduled_date', '<=', now()->toDateString())
            ->exists();
    }

    public function markInProgressIfStarted(): bool
    {
        if (! $this->installHasStarted()) {
            return false;
        }

        $this->update(['status' => 'in_progress']);

        return true;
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