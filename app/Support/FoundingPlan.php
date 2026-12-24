<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * The Founding plan is not a row in `plans`: it is stored as user_details.plan_id = 0.
 * Artists who signed up before the cutoff are Founding members and can always return to it.
 */
final class FoundingPlan
{
    public const PLAN_ID = 0;

    public const CUTOFF = '2027-01-01 00:00:00';

    public static function cutoff(): CarbonInterface
    {
        return Carbon::parse(self::CUTOFF);
    }

    /** Whether this account signed up early enough to be (or return to being) Founding. */
    public static function isEligible(?User $user): bool
    {
        if (! $user || ! in_array($user->role, ['artist', 'studio'], true)) {
            return false;
        }

        $joinedAt = $user->created_at ?? now();

        return $joinedAt->lt(self::cutoff());
    }

    public static function isFoundingPlanId(mixed $planId): bool
    {
        return $planId !== null && (int) $planId === self::PLAN_ID;
    }
}
