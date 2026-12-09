<?php

namespace App\Console\Commands;

use App\Services\CardVault;
use Illuminate\Console\Command;

class GenerateSampleCardKey extends Command
{
    protected $signature = 'sample-cards:generate-key';

    protected $description = 'Print a new CARD_ENCRYPTION_KEY line to add to .env (does not change .env)';

    public function handle(): int
    {
        if (CardVault::isConfigured()) {
            $this->warn('A CARD_ENCRYPTION_KEY is already set. Replacing it makes every stored card unreadable.');
        }

        $this->line('CARD_ENCRYPTION_KEY=' . CardVault::generateKey());

        return self::SUCCESS;
    }
}
