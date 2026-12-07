<?php

namespace App\Console\Commands;

use App\Services\RequestProgress;
use Illuminate\Console\Command;

// Confirms the requests whose employee did not answer "Is it fixed?" in time.
// Runs every minute through the scheduler; pages also run the same check when they load,
// so nothing is stuck even when the scheduler is not set up.
class AutoConfirmRequests extends Command
{
    protected $signature = 'ta:auto-confirm';

    protected $description = 'Confirm completed requests the employee did not answer in time';

    public function handle(RequestProgress $progress)
    {
        $count = $progress->autoConfirmDue();
        $this->info("{$count} request(s) auto-confirmed.");

        return 0;
    }
}
