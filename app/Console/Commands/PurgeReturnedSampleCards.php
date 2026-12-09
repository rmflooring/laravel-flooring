<?php

namespace App\Console\Commands;

use App\Models\SampleCheckout;
use App\Models\SampleCheckoutCard;
use App\Services\CardVault;
use Illuminate\Console\Command;

/**
 * Safety net: cards are normally deleted the moment the last item on a checkout is
 * returned. This catches anything that slipped past (e.g. rows changed directly in
 * the database, or a checkout whose rows were deleted).
 */
class PurgeReturnedSampleCards extends Command
{
    protected $signature = 'sample-cards:purge {--dry-run}';

    protected $description = 'Delete stored sample-checkout cards whose samples have all been returned';

    public function handle(CardVault $vault): int
    {
        $count = 0;

        foreach (SampleCheckoutCard::all() as $card) {
            $stillOut = SampleCheckout::where('checkout_number', $card->checkout_number)->whereNull('returned_at')->exists();
            if ($stillOut) {
                continue;
            }

            $this->line("{$card->checkout_number}: {$card->masked}" . ($this->option('dry-run') ? ' (would delete)' : ' deleted'));
            if (! $this->option('dry-run')) {
                $vault->remove($card, 'purged', null);
            }
            $count++;
        }

        $this->info($count ? "{$count} card(s) " . ($this->option('dry-run') ? 'to delete.' : 'deleted.') : 'Nothing to delete.');

        return self::SUCCESS;
    }
}
