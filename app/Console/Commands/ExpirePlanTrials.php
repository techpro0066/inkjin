<?php

namespace App\Console\Commands;

use App\Services\ArtistPlanService;
use Illuminate\Console\Command;

class ExpirePlanTrials extends Command
{
    protected $signature = 'plans:expire-trials';

    protected $description = 'End free trials whose period is over and move each account to the plan set by the admin.';

    public function handle(ArtistPlanService $plans): int
    {
        $count = $plans->expireDueTrials();
        $this->info("Expired {$count} plan trial(s).");

        return self::SUCCESS;
    }
}
