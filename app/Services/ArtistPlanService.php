<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\PlanTrial;
use App\Models\User;
use App\Models\UserDetail;
use App\Support\FoundingPlan;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Plan switching for artists and studios (each sees the admin plans for its audience).
 *
 * user_details.plan_id: 0 = Founding, NULL = none, otherwise plans.id.
 * plan_trials: one row per trial started. One free trial per account, ever (any plan; length
 * and which plans have one are set by the admin), only when moving up from a free plan.
 */
class ArtistPlanService
{
    /** Plan audience (Admin → Plans) for each account role. */
    private const AUDIENCES = ['artist' => 'Artist', 'studio' => 'Studio'];

    private const PREVIOUS_PLAN = 'Previous plan';

    public const MONTHLY = 'monthly';

    public const ANNUAL = 'annual';

    /** 'Artist' or 'Studio': the admin plans this account can choose (NULL: none). */
    public function audienceFor(?User $user): ?string
    {
        return self::AUDIENCES[$user?->role] ?? null;
    }

    public function activeTrial(User $user): ?PlanTrial
    {
        return PlanTrial::query()
            ->where('user_id', $user->id)
            ->active()
            ->latest('started_at')
            ->first();
    }

    /** Plan has a trial and this account hasn't used all of it yet. */
    public function trialAvailable(User $user, Plan $plan): bool
    {
        return $this->trialDaysLeft($user, $plan) > 0;
    }

    /**
     * Free-trial days the account would get by choosing this plan now: the plan's full trial
     * (as the admin set it) if the account never had a trial and is on a free plan (or none).
     * No trial from Founding or from a paid plan, and a trial left early doesn't resume.
     */
    public function trialDaysLeft(User $user, Plan $plan): int
    {
        if ((int) $plan->trial_days <= 0 || $this->trialUsed($user)) {
            return 0;
        }

        $detail = UserDetail::query()->where('user_id', $user->id)->first();

        return $this->onFreePlan($detail) ? (int) $plan->trial_days : 0;
    }

    /** The account has had a free trial (of any plan): no other one. */
    public function trialUsed(User $user): bool
    {
        return PlanTrial::query()->where('user_id', $user->id)->exists();
    }

    /** On a €0 plan or no plan yet (not Founding, not a paid plan): where a trial can start from. */
    private function onFreePlan(?UserDetail $detail): bool
    {
        if (! $detail || $detail->plan_id === null) {
            return true;
        }
        if (FoundingPlan::isFoundingPlanId($detail->plan_id)) {
            return false;
        }

        $current = Plan::query()->find($detail->plan_id);

        return $current === null || $current->billingAmount($detail->currency, self::MONTHLY)['amount'] <= 0;
    }

    /** The account's earlier trial of this plan, if any. */
    public function existingTrial(User $user, Plan $plan): ?PlanTrial
    {
        return PlanTrial::query()->where('user_id', $user->id)->where('plan_id', $plan->id)->first();
    }

    /**
     * The checks selectPlan() makes, without changing anything. Run before charging a card so a
     * charge never happens for a choice that would then be refused.
     */
    public function validateSelection(User $user, Plan $plan, string $period = self::MONTHLY): void
    {
        $this->assertSelectable($user, $plan);
        $period = $this->periodFor($plan, $period);

        $detail = UserDetail::query()->where('user_id', $user->id)->first();
        if (! $detail) {
            throw new RuntimeException('Finish setting up your account before choosing a plan.');
        }

        if ((int) $detail->plan_id === (int) $plan->id && $detail->plan_id !== null
            && ($period === null || $period === $this->billingPeriod($detail))) {
            throw new RuntimeException("You're already on {$plan->name}.");
        }
    }

    /**
     * When the free trial would end if the artist chose this plan now (NULL = no trial, so a paid
     * plan is charged straight away). Matches what selectPlan() does.
     */
    public function trialEndIfSelected(User $user, Plan $plan): ?Carbon
    {
        $detail = UserDetail::query()->where('user_id', $user->id)->first();

        // Changing only the billing period of the current plan: a running trial carries on.
        if ($detail && (int) $detail->plan_id === (int) $plan->id && $detail->plan_id !== null) {
            $trial = $this->activeTrial($user);

            return $trial && (int) $trial->plan_id === (int) $plan->id && $trial->ends_at?->isFuture()
                ? $trial->ends_at->copy()
                : null;
        }

        $days = $this->trialDaysLeft($user, $plan);

        return $days > 0 ? now()->addDays($days) : null;
    }

    /**
     * Stripe stopped billing a paid plan (every payment retry failed, or it was cancelled in Stripe):
     * move the artist to Founding if they're eligible, otherwise to the €0/month plan.
     */
    /**
     * The paid period ended and a move to Free (a €0 plan) or Founding (0) was booked for then:
     * apply it. FALSE when they're no longer on that paid plan.
     */
    public function applyBookedStop(User $user, int $paidPlanId, int $targetPlanId): bool
    {
        return DB::transaction(function () use ($user, $paidPlanId, $targetPlanId): bool {
            $detail = UserDetail::query()->where('user_id', $user->id)->lockForUpdate()->first();
            if (! $detail || (int) $detail->plan_id !== $paidPlanId) {
                return false;
            }

            $target = $targetPlanId;
            if (FoundingPlan::isFoundingPlanId($target) ? ! FoundingPlan::isEligible($user) : ! Plan::query()->whereKey($target)->exists()) {
                $target = Plan::zeroFeePlanFor($this->audienceFor($user) ?? 'Artist')?->id;
            }

            $this->endActiveTrials($user, PlanTrial::STATUS_CANCELLED);
            $this->setPlanId($detail, $target);

            return true;
        });
    }

    public function moveAfterBillingEnded(User $user, int $paidPlanId): bool
    {
        return DB::transaction(function () use ($user, $paidPlanId): bool {
            $detail = UserDetail::query()->where('user_id', $user->id)->lockForUpdate()->first();
            if (! $detail || (int) $detail->plan_id !== $paidPlanId) {
                return false; // already moved (e.g. they switched to Free themselves)
            }

            $this->endActiveTrials($user, PlanTrial::STATUS_CANCELLED);
            $target = FoundingPlan::isEligible($user)
                ? FoundingPlan::PLAN_ID
                : Plan::zeroFeePlanFor($this->audienceFor($user) ?? 'Artist')?->id;

            $this->setPlanId($detail, $target);

            return true;
        });
    }

    /**
     * Switch to an admin plan. Starts its free trial if it has one the artist hasn't used.
     *
     * @return array{plan_id: int, trial: ?PlanTrial}
     */
    public function selectPlan(User $user, Plan $plan, string $period = self::MONTHLY): array
    {
        $this->assertSelectable($user, $plan);
        $period = $this->periodFor($plan, $period);

        return DB::transaction(function () use ($user, $plan, $period): array {
            $detail = $this->lockedDetail($user);

            if ((int) $detail->plan_id === (int) $plan->id && $detail->plan_id !== null) {
                if ($period === null || $period === $this->billingPeriod($detail)) {
                    throw new RuntimeException("You're already on {$plan->name}.");
                }

                // Same plan, other billing period: change only the period (a running trial carries on).
                $detail->forceFill(['plan_billing_period' => $period])->save();

                return ['plan_id' => (int) $plan->id, 'trial' => null, 'period_changed' => true];
            }

            // Leaving a trial ends it for good (one trial per account, no resume).
            $trialDays = $this->trialDaysLeft($user, $plan);
            $previousPlanId = $detail->plan_id;
            $this->endActiveTrials($user, PlanTrial::STATUS_CANCELLED);

            $trial = null;
            if ($trialDays > 0) {
                $trial = PlanTrial::query()->create([
                    'user_id' => $user->id,
                    'plan_id' => $plan->id,
                    'previous_plan_id' => $previousPlanId,
                    'trial_days' => $trialDays,
                    'started_at' => now(),
                    'ends_at' => now()->addDays($trialDays),
                    'status' => PlanTrial::STATUS_ACTIVE,
                ]);
            }

            $this->setPlanId($detail, (int) $plan->id, $period);

            return ['plan_id' => (int) $plan->id, 'trial' => $trial, 'period_changed' => false];
        });
    }

    /** Founding members can always go back to Founding (plan_id = 0). */
    public function switchToFounding(User $user): void
    {
        if (! FoundingPlan::isEligible($user)) {
            throw new RuntimeException('The Founding plan is only for '.($user->role === 'studio' ? 'studios' : 'artists').' who joined before it closed.');
        }

        DB::transaction(function () use ($user): void {
            $detail = $this->lockedDetail($user);
            if (FoundingPlan::isFoundingPlanId($detail->plan_id)) {
                throw new RuntimeException("You're already on Founding.");
            }

            $this->endActiveTrials($user, PlanTrial::STATUS_CANCELLED);
            $this->setPlanId($detail, FoundingPlan::PLAN_ID);
        });
    }

    /**
     * Expire trials whose period has ended and move each account to the plan the admin chose
     * ("If they don't upgrade, move them to"). Returns how many trials were expired.
     */
    public function expireDueTrials(): int
    {
        $expired = 0;

        PlanTrial::query()->due()->orderBy('id')->chunkById(100, function ($trials) use (&$expired): void {
            foreach ($trials as $trial) {
                try {
                    if ($this->expireTrial($trial)) {
                        $expired++;
                    }
                } catch (\Throwable $e) {
                    Log::error('Plan trial expiry failed', ['plan_trial_id' => $trial->id, 'error' => $e->getMessage()]);
                }
            }
        });

        return $expired;
    }

    public function expireTrial(PlanTrial $trial): bool
    {
        return DB::transaction(function () use ($trial): bool {
            /** @var PlanTrial|null $locked */
            $locked = PlanTrial::query()->whereKey($trial->id)->lockForUpdate()->first();
            if (! $locked || $locked->status !== PlanTrial::STATUS_ACTIVE || $locked->ends_at->isFuture()) {
                return false;
            }

            $detail = UserDetail::query()->where('user_id', $locked->user_id)->lockForUpdate()->first();

            // A card is on file and Stripe is billing this plan: the trial turns into the paid plan.
            if ($detail
                && $detail->billing_subscription_id
                && in_array($detail->billing_subscription_status, ['trialing', 'active', 'past_due'], true)
                && (int) $detail->billing_subscription_plan_id === (int) $locked->plan_id) {
                $locked->update(['status' => PlanTrial::STATUS_CONVERTED, 'ended_at' => now()]);

                return true;
            }

            $locked->update(['status' => PlanTrial::STATUS_EXPIRED, 'ended_at' => now()]);
            // Only move them if they're still on the trial plan (they may have switched already).
            if ($detail && $locked->plan_id !== null && (int) $detail->plan_id === (int) $locked->plan_id) {
                $this->setPlanId($detail, $this->fallbackPlanIdFor($locked));
            }

            return true;
        });
    }

    /**
     * Where to move an account when its trial ends:
     *  1. the specific plan the admin picked, if it still exists;
     *  2. "Previous plan" → the plan before the trial (0 = Founding);
     *  3. no previous plan → the €0/month plan (never Founding).
     */
    public function fallbackPlanIdFor(PlanTrial $trial): ?int
    {
        $setting = (string) ($trial->plan?->trial_fallback_plan ?? self::PREVIOUS_PLAN);

        if ($setting !== self::PREVIOUS_PLAN && ctype_digit($setting) && Plan::query()->whereKey((int) $setting)->exists()) {
            return (int) $setting;
        }

        if ($trial->previousWasFounding()) {
            return FoundingPlan::PLAN_ID;
        }

        if ($trial->previous_plan_id && Plan::query()->whereKey($trial->previous_plan_id)->exists()) {
            return (int) $trial->previous_plan_id;
        }

        $audience = $trial->plan?->audience ?: 'Artist';
        $zeroFee = Plan::zeroFeePlanFor($audience);
        if (! $zeroFee) {
            Log::warning('Plan trial ended but no €0/month '.strtolower($audience).' plan exists to move the account to', [
                'plan_trial_id' => $trial->id,
                'user_id' => $trial->user_id,
            ]);
        }

        return $zeroFee?->id;
    }

    private function assertSelectable(User $user, Plan $plan): void
    {
        $audience = $this->audienceFor($user);
        if ($audience === null || $plan->audience !== $audience || $plan->status !== 'On' || $plan->visibility !== 'Public') {
            throw new RuntimeException('This plan is not available.');
        }
    }

    private function lockedDetail(User $user): UserDetail
    {
        $detail = UserDetail::query()->where('user_id', $user->id)->lockForUpdate()->first();
        if (! $detail) {
            throw new RuntimeException('Finish setting up your account before choosing a plan.');
        }

        return $detail;
    }

    private function endActiveTrials(User $user, string $status): void
    {
        PlanTrial::query()
            ->where('user_id', $user->id)
            ->active()
            ->update(['status' => $status, 'ended_at' => now(), 'updated_at' => now()]);
    }

    /** 'monthly' or 'annual' for a paid plan; NULL when nothing is billed (Founding, €0 plan, none). */
    public function billingPeriod(?UserDetail $detail): ?string
    {
        if (! $detail || ! $detail->plan_id) {
            return null;
        }

        return $detail->plan_billing_period === self::ANNUAL ? self::ANNUAL : self::MONTHLY;
    }

    private function periodFor(?Plan $plan, ?string $period): ?string
    {
        if (! $plan || $plan->isZeroFee()) {
            return null;
        }

        return $period === self::ANNUAL ? self::ANNUAL : self::MONTHLY;
    }

    /**
     * Set the plan and its billing period. Leave $period out to keep the current period
     * (used when a trial ends and the account moves to its fallback plan).
     */
    private function setPlanId(UserDetail $detail, ?int $planId, string|false|null $period = false): void
    {
        $plan = ($planId && ! FoundingPlan::isFoundingPlanId($planId)) ? Plan::query()->find($planId) : null;
        $period = $period === false ? $this->periodFor($plan, $detail->plan_billing_period) : $period;

        $detail->forceFill([
            'plan_id' => $planId,
            'plan_billing_period' => $plan ? $period : null,
        ])->save();
    }
}
