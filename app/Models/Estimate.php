<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

class Estimate extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;

    protected array $auditExclude = ['condition_body'];
    protected $fillable = [
		'opportunity_id',
        'parent_estimate_id',
        'estimate_number',
        'revision_no',
        'status',
        'customer_po',

        'customer_name',
        'job_name',
        'job_no',
        'job_address',
        'pm_name',
		'salesperson_1_employee_id',
		'salesperson_2_employee_id',
		
		'homeowner_name',
		'homeowner_phone',
		'homeowner_mobile',
		'homeowner_email',

        'notes',
        'condition_id',
        'condition_body',

        'subtotal_materials',
        'subtotal_labour',
        'subtotal_freight',
        'pretax_total',

        'tax_group_id',
        'tax_rate_percent',
        'tax_amount',

        'grand_total',

        'created_by',
        'updated_by',

        'first_sent_at',
        'follow_up_stage',
        'follow_up_closed',
    ];

    protected $casts = [
        'first_sent_at'   => 'datetime',
        'follow_up_closed' => 'boolean',
    ];

    public function getRevisionLabelAttribute(): ?string
    {
        if (!$this->revision_no) return null;
        return 'Rev' . str_pad($this->revision_no, 2, '0', STR_PAD_LEFT);
    }

    public function parentEstimate(): BelongsTo
    {
        return $this->belongsTo(Estimate::class, 'parent_estimate_id');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(Estimate::class, 'parent_estimate_id');
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(EstimateRoom::class)->orderBy('sort_order');
    }

    public function items(): HasMany
    {
        return $this->hasMany(EstimateItem::class);
    }
	
    public function condition(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(\App\Models\Condition::class, 'condition_id');
    }

	public function opportunity()
{
    return $this->belongsTo(\App\Models\Opportunity::class);
}

	public function sale()
{
    return $this->hasOne(\App\Models\Sale::class, 'source_estimate_id');
}

	public function salesperson1()
{
    return $this->belongsTo(\App\Models\User::class, 'salesperson_1_id');
}
		public function salesperson2()
{
    return $this->belongsTo(\App\Models\User::class, 'salesperson_2_id');
}

	public function salesperson1Employee(): BelongsTo
{
    return $this->belongsTo(\App\Models\Employee::class, 'salesperson_1_employee_id');
}

public function salesperson2Employee(): BelongsTo
{
    return $this->belongsTo(\App\Models\Employee::class, 'salesperson_2_employee_id');
}
	public function creator()
{
    return $this->belongsTo(\App\Models\User::class, 'created_by');
}

public function updater()
{
    return $this->belongsTo(\App\Models\User::class, 'updated_by');
}

public function followUps(): HasMany
{
    return $this->hasMany(EstimateFollowUp::class)->orderBy('created_at');
}


    /**
     * A sent estimate is what the customer has in hand, so it can't be changed in
     * the editor: mark it approved or rejected, make a revision, or have an admin
     * override the lock.
     */
    public function isSentLocked(): bool
    {
        return $this->status === 'sent';
    }
}
