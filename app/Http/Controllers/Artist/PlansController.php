<?php

namespace App\Http\Controllers\Artist;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\PlanFeature;
use App\Models\PlanTrial;
use App\Models\User;
use App\Models\UserDetail;
use App\Services\ArtistPlanService;
use App\Services\BookingCheckoutPricingService;
use App\Services\PlanBillingService;
use App\Services\StudioArtistSeats;
use App\Support\FoundingPlan;
use App\Support\MoneyCurrency;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Stripe\Exception\ApiErrorException;

/**
 * Artist Account → Plan tab (and, via Studio\PlansController, the studio's). Choosing a plan records it (user_details.plan_id), starts a free trial
 * when available, and keeps the Stripe subscription in step (PlanBillingService).
 *
 * Paid plan without a trial: the card is charged first and the plan only changes if that succeeds.
 * No card yet: the page shows a card form (Stripe Elements), then the plan is applied.
 */
class PlansController extends Controller
{
    /** Plans shown (Admin → Plans audience), route name prefix and page view. Studio\PlansController overrides these. */
    protected const AUDIENCE = 'Artist';

    protected const ROUTE_PREFIX = 'settings.plans';

    protected const VIEW = 'artist.settings.plans';

    public function __construct(
        private readonly ArtistPlanService $plans,
        private readonly PlanBillingService $billing,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        if ($user->userDetail?->billing_pending_period) {
            try {
                $this->billing->refreshIfDue($user); // renewal webhook missed: catch up with Stripe
                $user->unsetRelation('userDetail');
            } catch (\Throwable $e) {
                Log::warning('Plan billing: refresh failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }
        $detail = $user->userDetail;
        $currency = $detail?->currency;
        $planId = $detail?->plan_id;

        $isFounding = FoundingPlan::isFoundingPlanId($planId);
        $currentPlan = (! $isFounding && $planId) ? Plan::query()->find($planId) : null;
        $activeTrial = $this->plans->activeTrial($user);
        $billingPeriod = $currentPlan ? $this->plans->billingPeriod($detail) : null;

        $catalogPlans = Plan::query()
            ->catalogFor(static::AUDIENCE)
            ->get()
            ->map(fn (Plan $plan): array => $this->catalogEntry($user, $plan, $currency, $planId, $billingPeriod))
            ->values()
            ->all();

        $trialSummary = $this->trialSummary($activeTrial, $currentPlan);
        $billing = null;
        try {
            $billing = $this->billing->summary($user, $currentPlan, $activeTrial, $trialSummary['then_label'] ?? null);
        } catch (\Throwable $e) {
            Log::warning('Plan billing: summary failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
        }

        return view(static::VIEW, [
            'routePrefix' => static::ROUTE_PREFIX,
            'billing' => $billing,
            'billingCard' => [
                'has_card' => $this->billing->hasCard($detail),
                'card_label' => $billing['card_label'] ?? null,
                'has_subscription' => (bool) $detail?->billing_subscription_id && ! $detail?->billing_cancel_at_period_end,
                // A paid period still running (even if it won't renew): an upgrade charges the difference for the time left.
                'has_paid_period' => (bool) $detail?->billing_subscription_id && $detail?->billing_subscription_status === 'active',
                // Its renewal date and billing type: a new billing type chosen with an upgrade starts then.
                'paid_period_interval' => $detail?->billing_subscription_period,
                'paid_period_end' => $detail?->billing_subscription_id && $detail?->billing_subscription_status === 'active'
                    ? $detail->billing_current_period_end?->format('j M Y')
                    : null,
                'on_trial' => $trialSummary !== null,
            ],
            'artistUsage' => $this->artistUsage($user, $currentPlan),
            'isFounding' => $isFounding,
            'foundingEligible' => FoundingPlan::isEligible($user),
            'foundingBookingFee' => $this->bookingFeeTerm($detail),
            'currentPlan' => $currentPlan?->toCatalogArray($currency),
            'billingPeriod' => $billingPeriod,
            'currentTrial' => $trialSummary,
            'catalogPlans' => $catalogPlans,
            'catalogPeriod' => $billingPeriod === ArtistPlanService::ANNUAL ? 'y' : 'm',
            'catalogFeatures' => $this->catalogFeatures($catalogPlans),
        ]);
    }

    public function select(Request $request, Plan $plan): JsonResponse
    {
        $period = $request->input('period') === ArtistPlanService::ANNUAL ? ArtistPlanService::ANNUAL : ArtistPlanService::MONTHLY;
        [$status, $body] = $this->choosePlan($request->user(), $plan, $period);

        return response()->json($body, $status);
    }

    public function founding(Request $request): JsonResponse
    {
        $user = $request->user();
        $detail = $user->userDetail()->first();

        if (! FoundingPlan::isEligible($user)) {
            return response()->json(['message' => 'The Founding plan is only for '.($user->role === 'studio' ? 'studios' : 'artists').' who joined before it closed.'], 422);
        }
        if (FoundingPlan::isFoundingPlanId($detail?->plan_id)) {
            return response()->json(['message' => "You're already on Founding."], 422);
        }

        $wasBilled = (bool) $detail?->billing_subscription_id;

        $tooMany = $this->tooManyArtistsFor($user, null);
        if ($tooMany !== null) {
            return response()->json(['message' => $tooMany], 422);
        }

        // Paid period running: keep the plan until it ends, then Founding (no refund).
        $booked = $this->billing->bookedStop($detail);
        if ($booked !== null && FoundingPlan::isFoundingPlanId($booked)) {
            return response()->json(['message' => 'Your move to Founding is already booked for '.$detail->billing_current_period_end?->format('j M Y').'.'], 422);
        }
        if ($booked !== null || $this->billing->canScheduleAtRenewal($detail)) {
            try {
                $on = $this->billing->withUserLock($user->id, fn () => $this->billing->scheduleStop($user, FoundingPlan::PLAN_ID));
            } catch (LockTimeoutException) {
                return response()->json(['message' => 'Another plan change is still in progress. Please try again.'], 429);
            } catch (RuntimeException|ApiErrorException $e) {
                return response()->json(['message' => $this->friendlyError($e)], 422);
            }
            $current = Plan::query()->find($detail->plan_id);

            return response()->json([
                'message' => 'Done. You keep '.($current?->name ?? 'your plan').' until '.$on->format('j M Y').', then move to Founding. Nothing is charged or refunded.',
                'plan_id' => $detail->plan_id,
            ]);
        }

        try {
            $this->billing->withUserLock($user->id, function () use ($user): void {
                $this->billing->applyTarget($user, null, null, null); // stop paid billing
                $this->plans->switchToFounding($user);
            });
        } catch (LockTimeoutException) {
            return response()->json(['message' => 'Another plan change is still in progress. Please try again.'], 429);
        } catch (RuntimeException|ApiErrorException $e) {
            return response()->json(['message' => $this->friendlyError($e)], 422);
        }

        return response()->json([
            'message' => $wasBilled ? "You're back on Founding. Your paid plan won't renew." : "You're back on Founding.",
            'plan_id' => FoundingPlan::PLAN_ID,
        ]);
    }

    /**
     * "Add card" / "Change card", or the card step of choosing a paid plan: returns the SetupIntent
     * client secret for the card form (Stripe Elements) on our page.
     */
    public function card(Request $request): JsonResponse
    {
        $plan = ctype_digit((string) $request->input('plan_id')) ? Plan::query()->find((int) $request->input('plan_id')) : null;
        $period = $request->input('period') === ArtistPlanService::ANNUAL ? ArtistPlanService::ANNUAL : ArtistPlanService::MONTHLY;

        try {
            if ($plan) {
                $this->plans->validateSelection($request->user(), $plan, $period);
            }

            return response()->json([
                'client_secret' => $this->billing->createCardSetup($request->user(), $plan, $plan ? $period : null),
                'publishable_key' => (string) config('services.stripe.key'),
            ]);
        } catch (RuntimeException|ApiErrorException $e) {
            return response()->json(['message' => $this->friendlyError($e)], 422);
        }
    }

    /** The card form succeeded in the browser: save the card, then apply the plan they were choosing (if any). */
    public function cardConfirm(Request $request): JsonResponse
    {
        [$status, $body] = $this->finishCardSetup($request->user(), (string) $request->input('setup_intent', ''));

        return response()->json($body, $status);
    }

    /** Only used when the bank sent the artist away for a check (3D Secure redirect) and back. */
    public function cardReturn(Request $request): RedirectResponse
    {
        [$status, $body] = $this->finishCardSetup($request->user(), (string) $request->query('setup_intent', ''));

        return redirect()->route(static::ROUTE_PREFIX)->with(
            $status === 200 ? 'plans_toast' : 'plans_error',
            $body['message'] ?? 'Your card was not saved. Please try again.'
        );
    }

    /**
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function finishCardSetup(User $user, string $setupIntentId): array
    {
        if (! str_starts_with($setupIntentId, 'seti_')) {
            return [422, ['message' => 'Your card was not saved. Please try again.']];
        }

        try {
            $intent = $this->billing->withUserLock($user->id, fn () => $this->billing->completeCardSetup($user, $setupIntentId));
        } catch (LockTimeoutException) {
            return [429, ['message' => 'Another plan change is still in progress. Please try again.']];
        } catch (RuntimeException|ApiErrorException $e) {
            return [422, ['message' => $this->friendlyError($e)]];
        }

        $plan = $intent['plan_id'] ? Plan::query()->find($intent['plan_id']) : null;
        if ($plan) {
            [$status, $body] = $this->choosePlan($user, $plan, $intent['period'] ?? ArtistPlanService::MONTHLY);

            return $status === 200 && empty($body['needs_card'])
                ? [200, ['message' => 'Card saved. '.$body['message'], 'plan_id' => $body['plan_id'] ?? null]]
                : [422, ['message' => 'Card saved, but '.lcfirst($body['message'] ?? 'the plan could not be changed.'), 'card_saved' => true]];
        }

        try {
            $this->billing->withUserLock($user->id, fn () => $this->billing->syncFromDatabase($user));
        } catch (\Throwable $e) {
            return [422, ['message' => 'Card saved, but '.lcfirst($this->friendlyError($e)), 'card_saved' => true]];
        }

        return [200, ['message' => 'Card saved.']];
    }

    /**
     * Charge (when due) and switch. Returns [HTTP status, JSON body].
     *
     * @return array{0: int, 1: array<string, mixed>}
     */
    private function choosePlan(User $user, Plan $plan, string $period): array
    {
        $tooMany = $this->tooManyArtistsFor($user, $plan);
        if ($tooMany !== null) {
            return [422, ['message' => $tooMany]];
        }

        try {
            $scheduled = $this->changeAtRenewal($user, $plan, $period);
            if ($scheduled !== null) {
                return $scheduled;
            }

            $this->plans->validateSelection($user, $plan, $period);
            $detail = $user->userDetail()->first();
            $paid = $this->billing->isPaid($plan, $detail?->currency);
            if ($paid) {
                $this->billing->assertBillable($plan);
            }

            $trialEnd = $this->plans->trialEndIfSelected($user, $plan);
            $chargesNow = $paid && $trialEnd === null;

            if ($chargesNow && ! $this->billing->hasCard($detail)) {
                // The page shows the card form, then confirms; the plan is applied after that.
                return [200, ['needs_card' => true, 'plan_id' => $plan->id, 'period' => $period]];
            }

            $result = $this->billing->withUserLock($user->id, function () use ($user, $plan, $period, $trialEnd, $chargesNow): array {
                // Stripe first: if the payment fails, the plan doesn't change.
                $billed = $this->billing->applyTarget($user, $plan, $period, $trialEnd, $chargesNow);

                try {
                    return $this->plans->selectPlan($user, $plan, $period) + ['billed' => $billed];
                } catch (RuntimeException $e) {
                    // Shouldn't happen (validated above). Put Stripe back in line with the saved plan.
                    Log::critical('Plan billing: plan change failed after Stripe was updated', ['user_id' => $user->id, 'plan_id' => $plan->id, 'error' => $e->getMessage()]);
                    $this->billing->syncFromDatabase($user);

                    throw $e;
                }
            });
        } catch (LockTimeoutException) {
            return [429, ['message' => 'Another plan change is still in progress. Please try again.']];
        } catch (RuntimeException|ApiErrorException $e) {
            return [422, ['message' => $this->friendlyError($e)]];
        }

        $trial = $result['trial'];
        if (! empty($result['period_changed'])) {
            $message = $period === ArtistPlanService::ANNUAL
                ? "{$plan->name} is now billed yearly."
                : "{$plan->name} is now billed monthly.";
        } elseif (! $trial && ($result['billed'] ?? null) === PlanBillingService::RESUMED) {
            $message = "You're back on {$plan->name}. It's already paid, so nothing was charged.";
        } elseif (! $trial) {
            $message = $chargesNow && ($result['billed'] ?? null) === PlanBillingService::BILLED
                ? "You're now on {$plan->name}. Payment received."
                : "You're now on {$plan->name}.";
            // Upgrade that also changes the billing type: the new billing type starts at renewal.
            $detail = $user->userDetail()->first();
            if (($result['billed'] ?? null) === PlanBillingService::BILLED && $detail?->billing_schedule_id
                && ! $detail->billing_pending_period && $detail->billing_subscription_period !== $period
                && $detail->billing_current_period_end) {
                $amount = $this->billing->amountFor($detail, $plan, $period);
                $message .= ' '.($period === ArtistPlanService::ANNUAL ? 'Yearly' : 'Monthly').' billing ('
                    .MoneyCurrency::format($amount['amount'], $amount['currency'], true).($period === ArtistPlanService::ANNUAL ? '/year' : '/month')
                    .') starts on '.$detail->billing_current_period_end->format('j M Y').'.';
            }
        } elseif ($trial->wasRecentlyCreated) {
            $message = "Your {$trial->trial_days}-day {$plan->name} trial has started.";
        } else {
            $days = $trial->daysLeft();
            $message = "Your {$plan->name} trial is back on: {$days} ".Str::plural('day', $days).' left.';
        }

        return [200, ['message' => $message, 'plan_id' => $result['plan_id']]];
    }

    /**
     * Downgrades wait for the renewal date (what's paid runs out first): a cheaper paid plan, or the
     * same plan from yearly to monthly. Choosing the current plan again before then cancels that.
     * NULL = not this case, carry on with an immediate change.
     *
     * @return array{0: int, 1: array<string, mixed>}|null
     */
    private function changeAtRenewal(User $user, Plan $plan, string $period): ?array
    {
        $detail = $user->userDetail()->first();
        if (! $detail || ! $detail->plan_id) {
            return null;
        }

        $period = $period === ArtistPlanService::ANNUAL ? ArtistPlanService::ANNUAL : ArtistPlanService::MONTHLY;
        $pending = $this->billing->pendingChange($detail);
        $current = Plan::query()->find($detail->plan_id);
        $isCurrent = (int) $detail->plan_id === (int) $plan->id;
        $words = fn (string $p) => $p === ArtistPlanService::ANNUAL ? 'yearly' : 'monthly';

        $stop = $this->billing->bookedStop($detail);
        $targetPaid = $this->billing->isPaid($plan, $detail->currency);
        if ($stop !== null) {
            if ($stop === (int) $plan->id) {
                return [422, ['message' => "That change is already booked for {$pending['on']->format('j M Y')}."]];
            }
            if (! $targetPaid) {
                // Another free plan instead: same date, still nothing charged.
                $this->plans->validateSelection($user, $plan, $period);
                $on = $this->billing->withUserLock($user->id, fn () => $this->billing->scheduleStop($user, (int) $plan->id));

                return [200, ['message' => "Done. You keep {$current?->name} until {$on->format('j M Y')}, then move to {$plan->name}.", 'plan_id' => $detail->plan_id]];
            }
            // Choosing a paid plan cancels the booked move first (renewal is back on).
            $this->billing->withUserLock($user->id, fn () => $this->billing->cancelScheduledChange($user));
            if ($isCurrent && $period === $this->plans->billingPeriod($detail)) {
                return [200, ['message' => "You'll stay on {$plan->name}, billed {$words($period)}.", 'plan_id' => $plan->id]];
            }
            $detail = $user->userDetail()->first();
            $pending = null;
        }

        if ($pending && $pending['plan_id'] === (int) $plan->id && $pending['period'] === $period) {
            return [422, ['message' => "That change is already booked for {$pending['on']->format('j M Y')}."]];
        }

        if (! $targetPaid && $current && $this->billing->isPaid($current, $detail->currency) && $this->billing->canScheduleAtRenewal($detail)) {
            // Paid → Free: keep the paid plan until its period ends, then move (no refund).
            $this->plans->validateSelection($user, $plan, $period);
            $on = $this->billing->withUserLock($user->id, fn () => $this->billing->scheduleStop($user, (int) $plan->id));

            return [200, ['message' => "Done. You keep {$current->name} until {$on->format('j M Y')}, then move to {$plan->name}. Nothing is charged or refunded.", 'plan_id' => $detail->plan_id]];
        }

        if ($pending && $isCurrent && $period === $this->plans->billingPeriod($detail)) {
            $this->billing->withUserLock($user->id, fn () => $this->billing->cancelScheduledChange($user));

            return [200, ['message' => "You'll stay on {$plan->name}, billed {$words($period)}.", 'plan_id' => $plan->id]];
        }

        if (! $current || ! $this->billing->changesAtRenewal($detail, $plan, $period)) {
            return null;
        }

        $this->plans->validateSelection($user, $plan, $period);
        $on = $this->billing->withUserLock($user->id, fn () => $this->billing->scheduleChange($user, $plan, $period));
        $date = $on->format('j M Y');

        $message = $isCurrent
            ? ($period === ArtistPlanService::ANNUAL
                ? "Done. You stay on monthly until {$date}, then {$plan->name} is billed yearly. Nothing is charged now."
                : "Done. You stay on yearly until {$date}, then {$plan->name} is billed monthly.")
            : "Done. You keep {$current->name} until {$date}, then move to {$plan->name} ({$words($period)}). Nothing is charged now.";

        return [200, ['message' => $message, 'plan_id' => $detail->plan_id]];
    }

    /**
     * Studios: artists now (linked + pending invites), included in the plan, and extras billed.
     *
     * @return array{count: int, included: ?int, extras: int, extra_label: ?string}|null
     */
    private function artistUsage(User $user, ?Plan $plan): ?array
    {
        if ($user->role !== 'studio') {
            return null;
        }
        $seats = app(StudioArtistSeats::class);
        $studio = $seats->studioFor($user);
        if (! $studio) {
            return null;
        }
        $count = $seats->count((int) $studio->id);
        $included = $seats->includedFor($plan);
        $extras = $plan && $this->billing->isPaid($plan, $user->userDetail?->currency) ? $seats->extrasFor($plan, $count) : 0;
        $period = $this->plans->billingPeriod($user->userDetail) ?? ArtistPlanService::MONTHLY;
        $price = $extras > 0 ? $seats->extraPrice($plan, $user->userDetail?->currency, $period) : 0;

        return [
            'count' => $count,
            'included' => $included === PHP_INT_MAX ? null : $included,
            'extras' => $extras,
            'extra_label' => $price > 0
                ? MoneyCurrency::format($extras * $price, $plan->billingAmount($user->userDetail?->currency, $period)['currency'], true)
                    .($period === ArtistPlanService::ANNUAL ? '/year' : '/month')
                : null,
        ];
    }

    /**
     * A studio can't move to Free or Founding ($plan NULL) with more artists than that plan
     * includes (pending invites count). Returns the message, or NULL when the move is fine.
     */
    private function tooManyArtistsFor(User $user, ?Plan $plan): ?string
    {
        if ($user->role !== 'studio') {
            return null;
        }
        $detail = $user->userDetail()->first();
        if ($plan && $this->billing->isPaid($plan, $detail?->currency)) {
            return null;
        }

        $seats = app(StudioArtistSeats::class);
        $studio = $seats->studioFor($user);
        if (! $studio) {
            return null;
        }
        $count = $seats->count((int) $studio->id);
        $limit = $seats->includedFor($plan);
        if ($count <= $limit) {
            return null;
        }

        return ($plan?->name ?? 'Founding')." allows up to {$limit} artists and your studio has {$count} (pending invites count). Remove artists or cancel invites first.";
    }

    /** On a paid plan whose paid period runs normally: moving to Free waits for its end. */
    private function billsPaidPlanUntilRenewal(?UserDetail $detail): bool
    {
        if (! $this->billing->canScheduleAtRenewal($detail)) {
            return false;
        }
        $current = Plan::query()->find($detail->plan_id);

        return $current !== null && $this->billing->isPaid($current, $detail->currency);
    }

    private function friendlyError(\Throwable $e): string
    {
        if ($e instanceof ApiErrorException) {
            Log::error('Plan billing: Stripe error', ['error' => $e->getMessage()]);

            return 'We couldn’t reach our payment provider. Please try again.';
        }

        return $e->getMessage();
    }

    /**
     * Card data plus what the button should do for this artist: current plan, start a trial, or switch.
     *
     * @return array<string, mixed>
     */
    private function catalogEntry(User $user, Plan $plan, ?string $currency, ?int $currentPlanId, ?string $billingPeriod = null): array
    {
        $entry = $plan->toCatalogArray($currency);
        $isCurrent = $currentPlanId !== null && (int) $currentPlanId === (int) $plan->id;
        $trialDays = $isCurrent ? 0 : $this->plans->trialDaysLeft($user, $plan);
        $trialAvailable = $trialDays > 0;
        // One trial per account: a trial left early doesn't resume.
        $trialResume = false; // a trial left early doesn't resume (one trial per account)

        $entry['state'] = $isCurrent ? 'current' : ($trialAvailable ? 'trial' : 'switch');
        $entry['select_url'] = route(static::ROUTE_PREFIX.'.select', $plan);
        // Studios: what this plan would cost with its artists now (extra artists included).
        if ($user->role === 'studio' && ! $entry['is_free'] && $this->billing->extraArtistsFor($user->userDetail, $plan) > 0) {
            $m = $this->billing->amountFor($user->userDetail, $plan, ArtistPlanService::MONTHLY);
            $y = $this->billing->amountFor($user->userDetail, $plan, ArtistPlanService::ANNUAL);
            $entry['charge_m'] = MoneyCurrency::format($m['amount'], $m['currency'], true);
            $entry['charge_y'] = MoneyCurrency::format($y['amount'], $y['currency'], true);
        }
        $entry['trial_resume'] = $trialResume;
        // On this paid plan already: the button lets them change billing period when the other one is shown.
        $entry['current_period'] = $isCurrent && ! $entry['is_free'] ? ($billingPeriod ?? ArtistPlanService::MONTHLY) : null;
        // Downgrades wait for the renewal date: already booked, or would be if chosen.
        $detail = $user->userDetail;
        $pending = $this->billing->pendingChange($detail);
        $pendingPlanId = $pending['plan_id'] ?? null;
        $renewsOn = $detail?->billing_current_period_end?->format('j M Y');
        $entry['pending_period'] = null;   // current plan: monthly booked for this plan
        $entry['pending_other'] = null;    // current plan: a move to another plan is booked
        $entry['pending_target_period'] = null; // this plan is the one booked
        $entry['downgrade_on'] = null;     // choosing this plan waits for renewal
        $entry['renews_on'] = null;
        $stop = $this->billing->bookedStop($detail);
        if ($isCurrent) {
            if ($stop !== null) {
                // A move to Free/Founding is booked.
                $entry['pending_other'] = FoundingPlan::isFoundingPlanId($stop) ? 'Founding' : (Plan::query()->find($stop)?->name ?? 'a free plan');
            } elseif ($pending && $pendingPlanId === (int) $plan->id) {
                $entry['pending_period'] = $pending['period'];
            } elseif ($pending) {
                $entry['pending_other'] = (Plan::query()->find($pendingPlanId)?->name ?? 'another plan')
                    .', '.($pending['period'] === ArtistPlanService::ANNUAL ? 'yearly' : 'monthly');
            }
            // Billing type changes wait for the renewal date in both directions.
            if ($pending || $this->billing->changesAtRenewal($detail, $plan, ArtistPlanService::MONTHLY)
                || $this->billing->changesAtRenewal($detail, $plan, ArtistPlanService::ANNUAL)) {
                $entry['renews_on'] = $renewsOn;
            }
        } elseif ($entry['is_free'] && ($stop !== null || $this->billsPaidPlanUntilRenewal($detail))) {
            // Paid → Free waits for the end of the paid period.
            $entry['downgrade_on'] = $renewsOn;
            $entry['downgrade_from'] = Plan::query()->find($detail->plan_id)?->name;
            $entry['pending_target_period'] = $stop === (int) $plan->id ? 'any' : null;
            $trialDays = 0;
            $trialAvailable = false;
            $trialResume = false;
            $entry['trial_resume'] = false;
            $entry['state'] = 'switch';
        } elseif (! $entry['is_free'] && $this->billing->changesAtRenewal($detail, $plan, ArtistPlanService::MONTHLY)) {
            $entry['downgrade_on'] = $renewsOn;
            $entry['downgrade_from'] = Plan::query()->find($detail->plan_id)?->name;
            $entry['pending_target_period'] = $pendingPlanId === (int) $plan->id ? $pending['period'] : null;
            $trialDays = 0; // a downgrade starts paid at renewal, not as a trial
            $trialAvailable = false;
            $trialResume = false;
            $entry['trial_resume'] = false;
            $entry['state'] = 'switch';
        }
        // Left this paid plan, but its paid period is still running: switching back costs nothing now.
        $paid = $isCurrent ? null : $this->billing->paidPeriodFor($user->userDetail, $plan);
        $entry['paid_period'] = $paid['period'] ?? null;
        $entry['paid_until_label'] = isset($paid['until']) ? $paid['until']->format('j M Y') : null;

        if ($isCurrent) {
            $entry['button_label'] = 'Current plan';
        } elseif ($entry['downgrade_on']) {
            $entry['button_label'] = "Switch on {$entry['downgrade_on']}";
            $entry['trial_days'] = 0;
        } elseif ($trialAvailable) {
            $entry['trial_days'] = $trialDays;
            $entry['button_label'] = $trialResume
                ? 'Resume free trial · '.$trialDays.' '.Str::plural('day', $trialDays).' left'
                : "Start {$trialDays}-day free trial";
            $entry['trial_then_label'] = $this->trialThenLabel($user, $plan, $currentPlanId);
        } else {
            // Trial already used (or none): a plain switch.
            $entry['button_label'] = $plan->button_label ?: "Switch to {$plan->name}";
            $entry['trial_days'] = 0;
        }

        return $entry;
    }

    /**
     * @return array{plan_name: string, days_left: int, ends_label: string, then_label: string}|null
     */
    private function trialSummary(?PlanTrial $trial, ?Plan $currentPlan): ?array
    {
        if (! $trial || ! $currentPlan || (int) $trial->plan_id !== (int) $currentPlan->id) {
            return null;
        }

        return [
            'plan_name' => $currentPlan->name,
            'days_left' => $trial->daysLeft(),
            'ends_label' => $trial->ends_at->format('j M Y'),
            'then_label' => $this->planLabel($this->plans->fallbackPlanIdFor($trial)),
        ];
    }

    /** Where the artist would land if they started this plan's trial now and didn't upgrade. */
    private function trialThenLabel(User $user, Plan $plan, ?int $currentPlanId): string
    {
        $running = $this->plans->activeTrial($user);
        $preview = new PlanTrial([
            'plan_id' => $plan->id,
            'previous_plan_id' => $running ? $running->previous_plan_id : $currentPlanId,
        ]);
        $preview->setRelation('plan', $plan);

        return $this->planLabel($this->plans->fallbackPlanIdFor($preview));
    }

    private function planLabel(?int $planId): string
    {
        return match (true) {
            FoundingPlan::isFoundingPlanId($planId) => 'Founding',
            $planId !== null => (string) (Plan::query()->whereKey($planId)->value('name') ?? 'your previous plan'),
            default => 'a free plan',
        };
    }

    /**
     * Booking fee term for the plan card: amount from Admin → Platform fees (artist's currency),
     * and who pays it from the artist's booking fee setting.
     *
     * @return array{label: string, payer: string}|null
     */
    protected function bookingFeeTerm(?UserDetail $userDetail): ?array
    {
        if (! $userDetail) {
            return null;
        }

        $fee = app(BookingCheckoutPricingService::class)->resolveBookingFeeWithoutReferralWaiver($userDetail);
        $currency = MoneyCurrency::code($userDetail->currency);

        if ((float) $fee['base_fee'] <= 0) {
            return ['label' => 'No booking fee', 'payer' => 'Clients pay nothing extra'];
        }

        return [
            'label' => MoneyCurrency::format((float) $fee['base_fee'], $currency, true).' booking fee',
            'payer' => match ($fee['fee_type']) {
                'artist' => 'Paid by you',
                'split' => 'Split with your client',
                default => 'Paid by your client',
            },
        ];
    }

    /**
     * Features ticked on at least one plan, in the admin catalog order.
     *
     * @param  array<int, array<string, mixed>>  $catalogPlans
     * @return array<int, string>
     */
    private function catalogFeatures(array $catalogPlans): array
    {
        $usedFeatures = collect($catalogPlans)->pluck('features')->flatten()->unique()->values();

        return PlanFeature::query()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('name')
            ->filter(fn ($name): bool => $usedFeatures->contains($name))
            ->merge($usedFeatures) // features chosen on a plan but missing from the catalog table
            ->unique()
            ->values()
            ->all();
    }
}
