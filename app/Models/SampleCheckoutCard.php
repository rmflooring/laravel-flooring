<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Card held as security on a sample checkout. Only brand + last four are readable;
 * everything else is in `encrypted_data` and only CardVault can open it.
 */
class SampleCheckoutCard extends Model
{
    /** Form field names, kept out of flashed old input and logs. */
    public const FORM_FIELDS = ['card_number', 'card_expiry', 'card_name', 'card_cvc'];

    protected $guarded = ['id'];

    protected $hidden = ['encrypted_data'];

    public function enteredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    public function getMaskedAttribute(): string
    {
        return trim(($this->card_brand ?? 'Card') . ' •••• ' . $this->card_last_four);
    }
}
