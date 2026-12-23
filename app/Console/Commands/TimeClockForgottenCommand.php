<?php

namespace App\Console\Commands;

use App\Services\TimeClockService;
use Illuminate\Console\Command;

class TimeClockForgottenCommand extends Command
{
    protected $signature = 'time-clock:forgotten {--dry-run : Report only, change nothing}';

    protected $description = 'Remind employees still clocked in after their shift, and close shifts left open overnight (flagged for review)';

    public function handle(TimeClockService $clock): int
    {
        $result = $clock->handleForgottenClockOuts((bool) $this->option('dry-run'));
        $this->info(($this->option('dry-run') ? '[dry run] ' : '') . "Reminded {$result['reminded']}, closed {$result['closed']}.");

        return self::SUCCESS;
    }
}
