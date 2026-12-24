<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Studio;
use App\Models\StudioInvite;
use App\Models\User;
use App\Models\UserDetail;
use App\Models\UserStudio;
use App\Support\FoundingPlan;
use App\Support\MoneyCurrency;

/**
 * How many artists a studio has and may have, from its plan (Admin → Plans):
 *  - artists = active linked artists + pending invites (guests don't count);
 *  - included = the plan's "artists included" (Founding / no plan: 6; empty = no limit);
 *  - above that, a paid plan with an extra-artist price lets the studio add more, each one
 *    charged when added (see PlanBillingService::reserveExtraArtist);
 *  - Free / Founding / a booked move to them: no extras.
 * Counting only: no Stripe calls here.
 */
class StudioArtistSeats
{
    public const DEFAULT_INCLUDED = 6;

    public function owner(?Studio $studio): ?User
    {
        if (! $studio || ! $studio->user_id) {
            return null;
        }

        return User::query()->whereKey($studio->user_id)->where('role', 'studio')->first();
    }

    public function studioFor(User $owner): ?Studio
    {
        return Studio::query()->where('user_id', $owner->id)->orderBy('id')->first();
    }

    /** The studio's current plan (NULL: Founding or none). */
    public function plan(?UserDetail $detail): ?Plan
    {
        if (! $detail || $detail->plan_id === null || FoundingPlan::isFoundingPlanId($detail->plan_id)) {
            return null;
        }

        return Plan::query()->find($detail->plan_id);
    }

    /** Artists included in a plan (NULL plan = Founding or none: 6). PHP_INT_MAX = no limit. */
    public function includedFor(?Plan $plan): int
    {
        if (! $plan) {
            return self::DEFAULT_INCLUDED;
        }

        return $plan->included_artist_count === null ? PHP_INT_MAX : max(0, (int) $plan->included_artist_count);
    }

    /** Price of one extra artist for a billing period (annual: × 12 × 0.7). 0 = not offered. */
    public function extraPrice(?Plan $plan, ?string $currency, string $period): float
    {
        $monthly = (float) ($plan?->extra_artist_monthly_price ?? 0);
        if ($monthly <= 0) {
            return 0.0;
        }

        $code = $plan->billingAmount($currency, ArtistPlanService::MONTHLY)['currency'];
        $amount = $period === ArtistPlanService::ANNUAL ? $monthly * 12 * Plan::ANNUAL_FACTOR : $monthly;

        return MoneyCurrency::round($amount, $code);
    }

    /** Extra artists to bill for $artists on $plan. */
    public function extrasFor(?Plan $plan, int $artists): int
    {
        $included = $this->includedFor($plan);

        return $included === PHP_INT_MAX ? 0 : max(0, $artists - $included);
    }

    /**
     * Artists counted for the studio: active artist links + pending invites, each person once.
     * $exceptUserId / $exceptEmail leave one artist out (the one being added).
     */
    public function count(int $studioId, ?int $exceptUserId = null, ?string $exceptEmail = null, ?int $exceptLinkId = null): int
    {
        $people = [];

        if (UserStudio::tableReady()) {
            UserStudio::query()
                ->where('studio_id', $studioId)
                ->where('status', UserStudio::STATUS_ACTIVE)
                ->whereHas('user', fn ($q) => $q->where('role', 'artist'))
                ->when($exceptLinkId !== null, fn ($q) => $q->where('id', '!=', $exceptLinkId))
                ->with('user:id,email')
                ->get(['id', 'user_id'])
                ->each(function (UserStudio $link) use (&$people): void {
                    $people['u'.$link->user_id] = strtolower(trim((string) $link->user?->email));
                });
        }

        if (StudioInvite::tableReady()) {
            StudioInvite::query()
                ->where('studio_id', $studioId)
                ->where('status', StudioInvite::STATUS_PENDING)
                ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))
                ->get(['id', 'user_id', 'email'])
                ->each(function (StudioInvite $invite) use (&$people): void {
                    $email = strtolower(trim((string) $invite->email));
                    if ($invite->user_id && isset($people['u'.$invite->user_id])) {
                        return;
                    }
                    if ($email !== '' && in_array($email, $people, true)) {
                        return;
                    }
                    $people[$invite->user_id ? 'u'.$invite->user_id : 'e'.$email] = $email;
                });
        }

        $exceptEmail = $exceptEmail !== null ? strtolower(trim($exceptEmail)) : null;
        foreach ($people as $key => $email) {
            if (($exceptUserId !== null && $key === 'u'.$exceptUserId) || ($exceptEmail && $email === $exceptEmail)) {
                unset($people[$key]);
            }
        }

        return count($people);
    }

    /**
     * What the studio can do about artists now.
     *
     * @return array{count: int, included: int, limit: int, extras_allowed: bool, extra_price: float,
     *     currency: string, period: string, plan: ?Plan, detail: ?UserDetail, stop_booked: bool, max_without_paying: int}
     */
    public function state(Studio $studio, ?int $exceptUserId = null, ?string $exceptEmail = null, ?int $exceptLinkId = null): array
    {
        $owner = $this->owner($studio);
        $detail = $owner ? UserDetail::query()->where('user_id', $owner->id)->first() : null;
        $plan = $this->plan($detail);
        $period = $detail?->plan_billing_period === ArtistPlanService::ANNUAL ? ArtistPlanService::ANNUAL : ArtistPlanService::MONTHLY;
        $billing = app(PlanBillingService::class);
        $paid = $plan && $billing->isPaid($plan, $detail?->currency);
        $included = $this->includedFor($plan);

        // A move to Free / Founding is booked: the studio can't go above what that plan allows.
        $stopTo = $billing->bookedStop($detail);
        $stopLimit = null;
        if ($stopTo !== null) {
            $stopLimit = $this->includedFor(FoundingPlan::isFoundingPlanId($stopTo) ? null : Plan::query()->find($stopTo));
        }

        $extraPrice = $paid ? $this->extraPrice($plan, $detail?->currency, $period) : 0.0;
        $extrasAllowed = $paid && $extraPrice > 0 && $included !== PHP_INT_MAX && $stopLimit === null;
        $covered = $paid ? max((int) ($detail?->billing_extra_artists ?? 0), (int) ($detail?->billing_extra_artists_next ?? 0)) : 0;
        $maxWithoutPaying = $included === PHP_INT_MAX ? PHP_INT_MAX : $included + $covered;
        $limit = $extrasAllowed ? PHP_INT_MAX : $maxWithoutPaying;
        if ($stopLimit !== null) {
            $limit = min($limit, $stopLimit);
            $maxWithoutPaying = min($maxWithoutPaying, $stopLimit);
        }

        return [
            'count' => $this->count((int) $studio->id, $exceptUserId, $exceptEmail, $exceptLinkId),
            'included' => $included,
            'limit' => $limit,
            'max_without_paying' => $maxWithoutPaying,
            'extras_allowed' => $extrasAllowed,
            'extra_price' => $extraPrice,
            'currency' => $plan ? $plan->billingAmount($detail?->currency, $period)['currency'] : MoneyCurrency::code($detail?->currency),
            'period' => $period,
            'plan' => $plan,
            'detail' => $detail,
            'stop_booked' => $stopLimit !== null,
        ];
    }

    /**
     * An artist link or invite of these studios changed: keep each studio's renewal price in line
     * with its artists. Never breaks the change itself (errors are logged).
     *
     * @param  array<int, mixed>  $studioIds
     */
    public static function syncStudios(array $studioIds): void
    {
        foreach (array_unique(array_filter(array_map('intval', $studioIds))) as $studioId) {
            try {
                $owner = app(self::class)->owner(Studio::query()->find($studioId));
                if ($owner) {
                    app(PlanBillingService::class)->syncExtraArtists($owner);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::error('Studio artists: renewal price sync failed', ['studio_id' => $studioId, 'error' => $e->getMessage()]);
            }
        }
    }

    /** One more artist fits (paid for or not). */
    public function canAdd(Studio $studio): bool
    {
        $state = $this->state($studio);

        return $state['count'] < $state['limit'];
    }

    /** Message when the studio can't take another artist. */
    public function limitMessage(array $state): string
    {
        $name = $state['plan']?->name ?? 'Founding';
        if ($state['stop_booked']) {
            return "Your move to a free plan is booked, so your studio can't have more than {$state['limit']} artists. Pending invites count.";
        }

        return "{$name} includes up to {$state['limit']} artists, and pending invites count. Move to a paid studio plan to add more. Guest artists don't count.";
    }
}
