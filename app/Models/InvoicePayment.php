<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use OwenIt\Auditing\Contracts\Auditable;

class InvoicePayment extends Model implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    protected $guarded = ['id'];

    protected $casts = [
        'amount'         => 'decimal:2',
        'payment_date'   => 'date',
        'qbo_synced_at'  => 'datetime',
    ];

    public const PAYMENT_METHODS = [
        'cash'         => 'Cash',
        'cheque'       => 'Cheque',
        'e-transfer'   => 'E-Transfer',
        'visa'         => 'Visa',
        'mastercard'   => 'Mastercard',
        'online'       => 'Online (Stripe)',
        'other'        => 'Other',
    ];

    /**
     * Payments on a QBO-synced, non-voided invoice that QBO doesn't have: a plain
     * payment with no qbo_id, or a piece of a split customer payment whose QBO push
     * never happened or last failed. Used to warn instead of failing silently.
     */
    public function scopeMissingFromQbo($query)
    {
        return $query
            ->whereHas('invoice', fn ($q) => $q->whereNotNull('qbo_id')->where('status', '<>', 'voided'))
            ->where(fn ($q) => $q
                ->where(fn ($q) => $q->whereNull('customer_payment_id')->whereNull('qbo_id'))
                ->orWhereHas('customerPayment', fn ($c) => $c->whereNull('qbo_id')->orWhereNotNull('qbo_last_error')));
    }

    /** Last QBO push error for this payment, if any (customer payment error for split pieces). */
    public function lastQboError(): ?string
    {
        if ($this->customer_payment_id) {
            return $this->customerPayment?->qbo_last_error;
        }

        $log = QboSyncLog::where('entity_type', 'payment')
            ->where('entity_id', $this->id)
            ->where('direction', 'push')
            ->orderByDesc('id')
            ->first();

        return $log && $log->status === 'error' ? $log->message : null;
    }

    public function customerPayment(): BelongsTo
    {
        return $this->belongsTo(CustomerPayment::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function salePayment(): BelongsTo
    {
        return $this->belongsTo(SalePayment::class);
    }

    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function getMethodLabelAttribute(): string
    {
        return self::PAYMENT_METHODS[$this->payment_method]
            ?? ucwords(str_replace('_', ' ', $this->payment_method));
    }
}
