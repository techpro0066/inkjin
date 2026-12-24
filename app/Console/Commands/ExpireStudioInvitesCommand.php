<?php

namespace App\Console\Commands;

use App\Models\StudioInvite;
use Illuminate\Console\Command;

/**
 * Mark studio invites whose 30 days are over as expired. Saving each one frees its artist seat,
 * so the studio's renewal price drops before Stripe bills it (StudioInvite saved hook).
 */
class ExpireStudioInvitesCommand extends Command
{
    protected $signature = 'studio-invites:expire';

    protected $description = 'Expire studio artist invites that are past their date and update studio renewal prices.';

    public function handle(): int
    {
        if (! StudioInvite::tableReady()) {
            return self::SUCCESS;
        }

        $count = 0;
        StudioInvite::query()
            ->where('status', StudioInvite::STATUS_PENDING)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->each(function (StudioInvite $invite) use (&$count): void {
                $invite->markExpiredIfNeeded();
                $count++;
            });

        $this->info("Expired {$count} studio invite(s).");

        return self::SUCCESS;
    }
}
