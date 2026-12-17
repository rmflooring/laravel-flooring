<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

class SampleCheckout extends Model
{
    protected $guarded = ['id'];

    /**
     * Generate the next sequential checkout number (CO-0001). Call once per checkout
     * event (not per row) and share it across every row created in that event —
     * mirrors Sample::sample_id / Invoice::invoice_number generation.
     */
    public static function generateCheckoutNumber(): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $max = DB::table('sample_checkouts')
                ->selectRaw("MAX(CAST(SUBSTRING(checkout_number, 4) AS UNSIGNED)) as max_num")
                ->value('max_num');

            $candidate = 'CO-' . str_pad(((int) $max) + 1 + $attempt, 4, '0', STR_PAD_LEFT);

            if (! DB::table('sample_checkouts')->where('checkout_number', $candidate)->exists()) {
                return $candidate;
            }
        }

        throw new \RuntimeException('Could not generate a unique checkout number.');
    }

    protected $casts = [
        'checked_out_at'  => 'datetime',
        'due_back_at'     => 'date',
        'returned_at'     => 'datetime',
        'last_reminder_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::creating(function (SampleCheckout $checkout) {
            if (empty($checkout->checked_out_at)) {
                $checkout->checked_out_at = now();
            }
            if (empty($checkout->checked_out_by)) {
                $checkout->checked_out_by = auth()->id();
            }

            // Default due_back_at from app setting
            if (empty($checkout->due_back_at)) {
                $days = (int) Setting::get('sample_checkout_days', 5);
                $checkout->due_back_at = now()->addDays($days)->toDateString();
            }
        });

        // A card held as security is deleted as soon as the last item on its checkout
        // comes back (or the checkout's rows are removed).
        static::saved(function (SampleCheckout $checkout) {
            if ($checkout->returned_at !== null && $checkout->wasChanged('returned_at')) {
                app(\App\Services\CardVault::class)->purgeIfFullyReturned($checkout->checkout_number);
            }
        });

        static::deleted(function (SampleCheckout $checkout) {
            app(\App\Services\CardVault::class)->purgeIfFullyReturned($checkout->checkout_number);
        });
    }

    // --- Relationships ---

    public function sample(): BelongsTo
    {
        return $this->belongsTo(Sample::class);
    }

    public function sampleSet(): BelongsTo
    {
        return $this->belongsTo(SampleSet::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function checkedOutBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_out_by');
    }

    /**
     * Check this line back in: stamp it returned and, if nothing else is still out,
     * put its sample or set back to Active. No-op if it's already returned.
     */
    public function markReturned(?string $notes = null): bool
    {
        if ($this->returned_at) {
            return false;
        }

        $this->update(['returned_at' => now(), 'return_notes' => $notes]);

        $sample = $this->sample;
        if ($sample && $sample->status === 'checked_out' && $sample->activeCheckouts()->doesntExist()) {
            $sample->update(['status' => 'active']);
        }

        $set = $this->sampleSet;
        if ($set && $set->status === 'checked_out' && $set->activeCheckout()->doesntExist()) {
            $set->update(['status' => 'active']);
        }

        return true;
    }

    // --- Accessors ---

    public function getIsReturnedAttribute(): bool
    {
        return $this->returned_at !== null;
    }

    public function getIsOverdueAttribute(): bool
    {
        return ! $this->is_returned
            && $this->due_back_at !== null
            && $this->due_back_at->isPast();
    }

    public function getDaysOverdueAttribute(): int
    {
        if (! $this->is_overdue) {
            return 0;
        }
        return (int) $this->due_back_at->diffInDays(now());
    }

    /**
     * Display label for the checked-out item (sample ID or set ID).
     */
    public function getSubjectLabelAttribute(): string
    {
        if ($this->sampleSet) {
            return $this->sampleSet->set_id;
        }
        if ($this->is_manual) {
            return 'Manual entry';
        }
        return $this->sample?->sample_id ?? '—';
    }

    /**
     * A typed-in line for a sample that isn't in the system yet.
     */
    public function getIsManualAttribute(): bool
    {
        return $this->sample_id === null
            && $this->sample_set_id === null
            && filled($this->manual_description);
    }

    /**
     * Human-readable "manufacturer + style" description of the item, whatever
     * kind of line it is (sample, set, or manual entry).
     */
    public function getItemDescriptionAttribute(): string
    {
        if ($this->is_manual) {
            return trim($this->manual_description . ($this->manual_details ? ' — ' . $this->manual_details : ''));
        }

        if ($this->sampleSet) {
            return trim(($this->sampleSet->productLine?->manufacturer ?? '') . ' ' . ($this->sampleSet->name ?? ''));
        }

        $style = $this->sample?->productStyle;

        return trim(($style?->productLine?->manufacturer ?? '') . ' ' . ($style?->name ?? ''));
    }

    /**
     * Resolved display name for the borrower (customer or staff).
     */
    public function getBorrowerNameAttribute(): string
    {
        if ($this->checkout_type === 'staff') {
            return $this->user?->name ?? 'Staff';
        }

        return $this->customer?->company_name
            ?? $this->customer_name
            ?? 'Unknown';
    }
}
