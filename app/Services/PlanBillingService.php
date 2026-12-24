<?php

namespace App\Services;

use App\Models\Plan;
use App\Models\Studio;
use App\Models\PlanTrial;
use App\Models\User;
use App\Models\UserDetail;
use App\Support\FoundingPlan;
use App\Support\MoneyCurrency;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Stripe\Event;
use Stripe\Exception\ApiErrorException;
use Stripe\Exception\CardException;
use Stripe\Invoice;
use Stripe\PaymentMethod;
use Stripe\StripeClient;
use Stripe\Subscription;

/**
 * Stripe billing for artist and studio plans, on the platform Stripe account (not the artist's Connect account).
 *
 * - The card is added on our own page with Stripe Elements (SetupIntent); the card details go
 *   straight to Stripe. We keep only IDs + brand/last 4/expiry.
 * - Each paid plan is one Stripe subscription. Its price is sent as price_data: the plan's Stripe
 *   product + the admin price in the artist's currency + month/year. Stripe then invoices and
 *   charges automatically every period.
 * - Webhooks keep user_details.billing_* in sync (paid, failed, cancelled).
 *
 * Callers wrap changes in withUserLock() so two requests can't create two subscriptions.
 */
class PlanBillingService
{
    public const CARD_PURPOSE = 'plan_billing_card';

    public const SUBSCRIPTION_PURPOSE = 'plan_billing';

    /** Subscription statuses that can still be updated or cancelled. */
    private const LIVE_STATUSES = ['trialing', 'active', 'past_due', 'unpaid'];

    /** Statuses where Stripe has stopped (or will not start) billing. */
    private const ENDED_STATUSES = ['canceled', 'incomplete_expired'];

    /** applyTarget() results: a payment/proration was made, nothing changed, or a cancelled paid period renews again. */
    public const BILLED = 'billed';

    public const UNCHANGED = 'unchanged';

    public const RESUMED = 'resumed';

    private ?StripeClient $client = null;

    public function __construct(private readonly ArtistPlanService $plans) {}

    /**
     * The artist left this paid plan but its paid period hasn't ended yet, so picking it again (same
     * billing period) costs nothing now. Returns the period and when it's paid until, or null.
     *
     * @return array{period: string, until: Carbon}|null
     */
    public function paidPeriodFor(?UserDetail $detail, Plan $plan): ?array
    {
        if (! $detail
            || ! $detail->billing_cancel_at_period_end
            || $detail->billing_subscription_status !== 'active'
            || (int) $detail->billing_subscription_plan_id !== (int) $plan->id
            || ! $detail->billing_current_period_end?->isFuture()) {
            return null;
        }

        return [
            'period' => $detail->billing_subscription_period ?: ArtistPlanService::MONTHLY,
            'until' => $detail->billing_current_period_end,
        ];
    }

    /**
     * The artist's paid subscription is running normally on their current plan, so a change can wait
     * for its renewal date (what they paid for runs out first).
     */
    public function canScheduleAtRenewal(?UserDetail $detail): bool
    {
        return $detail !== null
            && $detail->plan_id
            && $detail->billing_subscription_status === 'active'
            && (int) $detail->billing_subscription_plan_id === (int) $detail->plan_id
            && ! $detail->billing_cancel_at_period_end
            && $detail->billing_current_period_end?->isFuture() === true;
    }

    /**
     * Downgrades wait for the renewal date: a cheaper paid plan, or the same plan on the other
     * billing type (monthly ↔ yearly). Upgrades happen now, with the difference for the time left charged now (see applyTarget).
     */
    public function changesAtRenewal(?UserDetail $detail, Plan $target, string $period): bool
    {
        if (! $this->canScheduleAtRenewal($detail) || ! $this->isPaid($target, $detail->currency)) {
            return false;
        }

        $current = Plan::query()->find($detail->plan_id);
        if (! $current) {
            return false;
        }

        if ((int) $current->id === (int) $target->id) {
            // Billing type change: monthly → yearly at the next billing date, yearly → monthly when the year ends.
            return $this->plans->billingPeriod($detail) !== $period;
        }

        $per = fn (Plan $plan) => $this->amountFor($detail, $plan, ArtistPlanService::MONTHLY)['amount'];

        return $per($target) < $per($current);
    }

    /**
     * The change waiting for the renewal date, if any.
     *
     * @return array{plan_id: int, period: string, on: Carbon}|null
     */
    public function pendingChange(?UserDetail $detail): ?array
    {
        if (! $detail || ! $detail->billing_pending_period || ! $detail->billing_current_period_end) {
            return null;
        }

        return [
            // 0 = Founding (a booked move to it), so only NULL falls back to the current plan.
            'plan_id' => (int) ($detail->billing_pending_plan_id ?? $detail->plan_id),
            'period' => $detail->billing_pending_period,
            'on' => $detail->billing_current_period_end,
        ];
    }

    /**
     * The booked change is a move to Free (a €0 plan) or Founding when the paid period ends: Stripe
     * stops renewing (cancel at period end) instead of following a schedule. Returns its plan ID.
     */
    public function bookedStop(?UserDetail $detail): ?int
    {
        $pending = $this->pendingChange($detail);
        if (! $pending || $detail->billing_pending_plan_id === null) {
            return null;
        }

        $planId = $pending['plan_id'];
        if (FoundingPlan::isFoundingPlanId($planId)) {
            return $planId;
        }

        $plan = Plan::query()->find($planId);

        return $plan && ! $this->isPaid($plan, $detail->currency) ? $planId : null;
    }

    /**
     * Book a move to Free (a €0 plan) or Founding (0) for the end of the paid period: the account
     * keeps its plan until then, nothing is charged or refunded, and Stripe doesn't renew.
     */
    public function scheduleStop(User $user, int $targetPlanId): Carbon
    {
        $detail = $this->detail($user);
        $subscription = $this->liveSubscription($detail);
        if (! $subscription || $subscription->status !== 'active') {
            throw new RuntimeException('We couldn’t schedule the change. Please try again.');
        }

        $this->releaseSchedule($detail, $subscription);
        try {
            $subscription = $this->stripe()->subscriptions->update($subscription->id, ['cancel_at_period_end' => true]);
        } catch (ApiErrorException $e) {
            Log::error('Plan billing: booking a move to a free plan failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);

            throw new RuntimeException('We couldn’t schedule the change. Please try again.');
        }

        $detail->forceFill([
            'billing_pending_plan_id' => $targetPlanId,
            'billing_pending_period' => ArtistPlanService::MONTHLY, // marks a booked change; unused for a free plan
        ])->save();
        $this->storeSubscription($detail, $subscription);

        return $detail->billing_current_period_end ?? now();
    }

    /**
     * Keep what's paid until the renewal date, then move to $target on $period (Stripe subscription
     * schedule: phase 1 = current price until the period ends, phase 2 = new price, then released).
     */
    public function scheduleChange(User $user, Plan $target, string $period): Carbon
    {
        $this->assertBillable($target);
        $detail = $this->detail($user);
        $subscription = $this->liveSubscription($detail);
        if (! $subscription || $subscription->status !== 'active' || $subscription->cancel_at_period_end) {
            throw new RuntimeException('We couldn’t schedule the change. Please try again.');
        }

        $period = $period === ArtistPlanService::ANNUAL ? ArtistPlanService::ANNUAL : ArtistPlanService::MONTHLY;
        $interval = $period === ArtistPlanService::ANNUAL ? 'year' : 'month';
        $item = $subscription->items->data[0];
        $currentInterval = (string) ($item->price->recurring->interval ?? 'month');
        $amount = $this->amountFor($detail, $target, $period);
        $base = ['purpose' => self::SUBSCRIPTION_PURPOSE, 'user_id' => (string) $user->id];

        $schedule = null;
        try {
            $schedule = $subscription->schedule
                ? $this->stripe()->subscriptionSchedules->retrieve(is_string($subscription->schedule) ? $subscription->schedule : $subscription->schedule->id)
                : $this->stripe()->subscriptionSchedules->create(['from_subscription' => $subscription->id]);
            $current = $schedule->phases[0];

            $schedule = $this->stripe()->subscriptionSchedules->update($schedule->id, [
                'end_behavior' => 'release',
                'phases' => [
                    [
                        // What they have now, until it renews (rebuilt inline: inline prices can't be reused by ID).
                        'items' => [['quantity' => 1, 'price_data' => [
                            'currency' => (string) $item->price->currency,
                            'product' => is_string($item->price->product) ? $item->price->product : $item->price->product->id,
                            'unit_amount' => (int) $item->price->unit_amount,
                            'recurring' => ['interval' => $currentInterval],
                        ]]],
                        'start_date' => $current->start_date,
                        'end_date' => $current->end_date,
                        'metadata' => $base + [
                            'plan_id' => (string) ($subscription->metadata['plan_id'] ?? $detail->plan_id),
                            'period' => $currentInterval === 'year' ? ArtistPlanService::ANNUAL : ArtistPlanService::MONTHLY,
                        ],
                        'proration_behavior' => 'none',
                    ],
                    [
                        'items' => [['quantity' => 1, 'price_data' => [
                            'currency' => strtolower($amount['currency']),
                            'product' => $target->stripe_product_id,
                            'unit_amount' => MoneyCurrency::toStripeAmount($amount['amount'], $amount['currency']),
                            'recurring' => ['interval' => $interval],
                        ]]],
                        'duration' => ['interval' => $interval, 'interval_count' => 1],
                        'metadata' => $base + ['plan_id' => (string) $target->id, 'period' => $period],
                        'proration_behavior' => 'none',
                    ],
                ],
            ]);
        } catch (ApiErrorException $e) {
            Log::error('Plan billing: scheduling a change at renewal failed', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            if ($schedule && ! $subscription->schedule) {
                $this->releaseScheduleId($schedule->id);
            }

            throw new RuntimeException('We couldn’t schedule the change. Please try again.');
        }

        $switchAt = Carbon::createFromTimestamp((int) $current->end_date);
        $detail->forceFill([
            'billing_schedule_id' => $schedule->id,
            'billing_pending_plan_id' => $target->id,
            'billing_pending_period' => $period,
            'billing_current_period_end' => $switchAt,
        ])->save();

        return $switchAt;
    }

    /** Drop the change waiting for renewal: the subscription carries on as it is. */
    public function cancelScheduledChange(User $user): void
    {
        $detail = $this->detail($user);
        if ($this->bookedStop($detail) !== null && $detail->billing_subscription_id) {
            // A booked move to Free/Founding: renew again as before.
            $subscription = $this->stripe()->subscriptions->update($detail->billing_subscription_id, ['cancel_at_period_end' => false]);
            $detail->forceFill(['billing_pending_plan_id' => null, 'billing_pending_period' => null])->save();
            $this->storeSubscription($detail, $subscription);

            return;
        }
        if ($detail->billing_schedule_id) {
            $this->releaseScheduleId($detail->billing_schedule_id);
        }

        $detail->forceFill(['billing_schedule_id' => null, 'billing_pending_plan_id' => null, 'billing_pending_period' => null])->save();
    }

    /** Before changing the subscription directly: a schedule would override (or block) the change. */
    private function releaseSchedule(UserDetail $detail, Subscription $subscription): void
    {
        $scheduleId = $subscription->schedule ?? $detail->billing_schedule_id;
        $scheduleId = is_string($scheduleId) ? $scheduleId : ($scheduleId->id ?? null);
        if (! $scheduleId) {
            return;
        }

        $this->releaseScheduleId($scheduleId);
        $subscription->schedule = null;
        $detail->forceFill(['billing_schedule_id' => null, 'billing_pending_plan_id' => null, 'billing_pending_period' => null])->save();
    }

    private function releaseScheduleId(string $scheduleId): void
    {
        try {
            $this->stripe()->subscriptionSchedules->release($scheduleId);
        } catch (ApiErrorException $e) {
            // Already released / completed: nothing left to undo.
            Log::info('Plan billing: schedule release skipped', ['schedule' => $scheduleId, 'error' => $e->getMessage()]);
        }
    }

    /** Webhook missed at renewal: refresh from Stripe once the scheduled change is due. */
    public function refreshIfDue(User $user): void
    {
        $detail = $this->detail($user);
        if ($detail->billing_pending_period && $detail->billing_subscription_id && $detail->billing_customer_id
            && $detail->billing_current_period_end?->isPast()) {
            $this->syncFromStripe($detail->billing_subscription_id, $detail->billing_customer_id);
        }
    }

    public function isConfigured(): bool
    {
        return filled(config('services.stripe.secret'));
    }

    /** Run $callback while holding this artist's billing lock (one billing change at a time). */
    public function withUserLock(int $userId, callable $callback): mixed
    {
        return Cache::lock('plan-billing:'.$userId, 60)->block(30, $callback);
    }

    public function hasCard(?UserDetail $detail): bool
    {
        return $detail !== null && filled($detail->billing_payment_method_id) && filled($detail->billing_customer_id);
    }

    /** The plan costs money in this artist's currency. */
    public function isPaid(Plan $plan, ?string $currency): bool
    {
        return $plan->billingAmount($currency, ArtistPlanService::MONTHLY)['amount'] > 0;
    }

    /** Paid plans need a Stripe product before they can be billed. */
    public function assertBillable(Plan $plan): void
    {
        if (blank($plan->stripe_product_id)) {
            Log::error('Plan billing: plan has no Stripe product ID', ['plan_id' => $plan->id]);
            throw new RuntimeException("{$plan->name} can't be chosen right now. Please try again later.");
        }
    }

    /* ------------------------------------------------------------------ */
    /* Studio extra artists                                                */
    /* ------------------------------------------------------------------ */

    /**
     * What one billing period of $plan costs this account: the plan price, plus, for a studio,
     * each artist above the plan's included number at the extra-artist price
     * (price(plan, B, artists) = base + max(0, artists − included) × extra). Artists = linked +
     * pending invites, counted now.
     *
     * @return array{amount: float, currency: string}
     */
    public function amountFor(?UserDetail $detail, Plan $plan, string $period): array
    {
        $amount = $plan->billingAmount($detail?->currency, $period);
        $extras = $this->extraArtistsFor($detail, $plan);
        if ($extras > 0 && $amount['amount'] > 0) {
            $extra = $this->seats()->extraPrice($plan, $detail?->currency, $period);
            $amount['amount'] = MoneyCurrency::round($amount['amount'] + $extras * $extra, $amount['currency']);
        }

        return $amount;
    }

    /** Extra artists this studio would pay for on $plan with its artists now (0 for artists). */
    public function extraArtistsFor(?UserDetail $detail, ?Plan $plan): int
    {
        $owner = $detail?->user;
        if (! $plan || ! $owner || $owner->role !== 'studio') {
            return 0;
        }
        $studio = $this->seats()->studioFor($owner);

        return $studio ? $this->seats()->extrasFor($plan, $this->seats()->count((int) $studio->id)) : 0;
    }

    /**
     * The studio is adding an artist (an invite, or accepting a join request). Refuses when the
     * plan doesn't allow another one. Above the included number on a paid plan, the extra artist
     * is charged now for the rest of the period (extra × days left ÷ days in period) and from the
     * next renewal in the plan price. If the payment fails, nothing changes.
     *
     * @return array{amount: float, currency: string, label: string}|null the charge taken now, if any
     */
    public function reserveExtraArtist(Studio $studio, ?int $artistUserId, ?string $email, string $field = 'identifier'): ?array
    {
        $seats = $this->seats();
        $owner = $seats->owner($studio);
        if (! $owner) {
            return null;
        }

        return $this->withUserLock($owner->id, function () use ($seats, $studio, $owner, $artistUserId, $email, $field): ?array {
            $state = $seats->state($studio, $artistUserId, $email);
            $after = $state['count'] + 1;
            if ($after > $state['limit']) {
                throw ValidationException::withMessages([$field => $seats->limitMessage($state)]);
            }

            $plan = $state['plan'];
            $detail = $state['detail'];
            if (! $plan || ! $detail || ! $this->isPaid($plan, $detail->currency)) {
                return null; // Free / Founding: within the included number, nothing to bill
            }

            $needed = $seats->extrasFor($plan, $after);
            $paid = (int) $detail->billing_extra_artists;
            $subscription = $this->liveSubscription($detail);
            $charge = null;

            if ($needed > $paid && $state['extras_allowed'] && $subscription && $subscription->status === 'active'
                && ! $subscription->cancel_at_period_end) {
                $charge = $this->chargeExtraArtists($owner, $studio, $detail, $plan, $needed - $paid, $artistUserId, $email, $field);
            }

            // On a trial (or not billed yet) nothing is charged now: the first payment includes them.
            // The renewal price follows once the invite / link is saved (syncExtraArtists).
            $detail->forceFill(['billing_extra_artists' => max($paid, $needed)])->save();

            return $charge;
        });
    }

    /**
     * Keep the price billed at the next renewal in line with the studio's artists: called when an
     * artist link or invite changes. An artist who left (or an invite cancelled / declined /
     * expired) stops being billed from the next renewal, with no refund; the spot stays usable
     * until then.
     */
    public function syncExtraArtists(User $owner): void
    {
        if ($owner->role !== 'studio') {
            return;
        }
        $detail = $this->detail($owner);
        $plan = $this->seats()->plan($detail);
        if (! $plan || ! $this->isPaid($plan, $detail->currency)) {
            return;
        }
        $studio = $this->seats()->studioFor($owner);
        $count = $studio ? $this->seats()->count((int) $studio->id) : 0;
        $needed = $this->seats()->extrasFor($plan, $count);
        if ($needed === (int) $detail->billing_extra_artists_next) {
            return;
        }
        if (! $this->isConfigured()) {
            $detail->forceFill(['billing_extra_artists_next' => $needed])->save();

            return;
        }

        $this->withUserLock($owner->id, function () use ($detail, $needed, $count): void {
            $detail->forceFill(['billing_extra_artists_next' => $needed])->save();
            $this->updateRenewalPrice($detail, $count);
        });
    }

    /** After a plan change or a renewal: the extras billed in the price are the paid ones. */
    private function resetExtraArtists(UserDetail $detail, ?Plan $plan): void
    {
        $extras = $plan && $this->isPaid($plan, $detail->currency) ? $this->extraArtistsFor($detail, $plan) : 0;
        $detail->forceFill(['billing_extra_artists' => $extras, 'billing_extra_artists_next' => $extras])->save();
    }

    /**
     * Charge $spots extra artists for the rest of the current period, as its own invoice, paid
     * now with the card on file. Throws (and charges nothing) when the payment fails.
     *
     * @return array{amount: float, currency: string, label: string}
     */
    private function chargeExtraArtists(User $owner, Studio $studio, UserDetail $detail, Plan $plan, int $spots, ?int $artistUserId, ?string $email, string $field): array
    {
        if (! $this->hasCard($detail)) {
            throw ValidationException::withMessages([$field => 'Add a card on your Plan page first: an extra artist is charged when added.']);
        }

        $quote = $this->extraArtistQuote($detail, $plan, $spots);
        if ($quote['amount'] <= 0) {
            return $quote;
        }

        try {
            $invoice = $this->chargeOneOff(
                $detail,
                $quote['amount'],
                $quote['currency'],
                'Extra artist'.($spots > 1 ? 's' : '').' for the rest of the current period',
                $spots.' × extra artist ('.$plan->name.'), '.$quote['days_left'].' of '.$quote['days_in_period'].' days left',
                ['purpose' => 'extra_artist', 'user_id' => (string) $owner->id, 'studio_id' => (string) $studio->id],
            );
        } catch (ApiErrorException $e) {
            Log::warning('Plan billing: extra artist charge failed', ['user_id' => $owner->id, 'error' => $e->getMessage()]);
            $reason = $e instanceof CardException ? rtrim((string) ($e->getError()?->message ?: $e->getMessage()), '. ') : '';

            throw ValidationException::withMessages([$field => ($reason !== '' ? 'Your card was declined: '.$reason.'.' : 'We couldn’t take the payment.')
                .' The artist wasn’t added.']);
        }

        if (Schema::hasTable('studio_artist_charges')) {
            DB::table('studio_artist_charges')->insert([
                'studio_user_id' => $owner->id,
                'studio_id' => $studio->id,
                'artist_user_id' => $artistUserId,
                'artist_email' => $email,
                'plan_id' => $plan->id,
                'billing_period' => $quote['period'],
                'spots' => $spots,
                'days_left' => $quote['days_left'],
                'days_in_period' => $quote['days_in_period'],
                'amount' => $quote['amount'],
                'currency' => $quote['currency'],
                'stripe_invoice_id' => $invoice->id,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        $this->forgetInvoices($detail);

        return $quote;
    }

    /**
     * What adding $spots extra artists costs now: extra × days left ÷ days in the period, rounded
     * to the cent (the switch day counts as a full day left).
     *
     * @return array{amount: float, currency: string, label: string, per_period: float, per_period_label: string,
     *     days_left: int, days_in_period: int, period: string, renews_on: ?string}
     */
    public function extraArtistQuote(UserDetail $detail, Plan $plan, int $spots = 1): array
    {
        $period = $detail->billing_subscription_period === ArtistPlanService::ANNUAL
            ? ArtistPlanService::ANNUAL
            : ($detail->billing_subscription_period ?: ($detail->plan_billing_period === ArtistPlanService::ANNUAL ? ArtistPlanService::ANNUAL : ArtistPlanService::MONTHLY));
        $currency = $plan->billingAmount($detail->currency, $period)['currency'];
        $perPeriod = $this->seats()->extraPrice($plan, $detail->currency, $period);

        [$daysLeft, $daysInPeriod] = $this->periodShare($detail->billing_current_period_end, $period);
        $amount = $this->shareOf($spots * $perPeriod, $daysLeft, $daysInPeriod);
        $suffix = $period === ArtistPlanService::ANNUAL ? '/year' : '/month';

        return [
            'amount' => $amount,
            'currency' => $currency,
            'label' => MoneyCurrency::format($amount, $currency, false),
            'per_period' => $perPeriod,
            'per_period_label' => MoneyCurrency::format($perPeriod, $currency, true).$suffix,
            'days_left' => $daysLeft,
            'days_in_period' => $daysInPeriod,
            'period' => $period,
            'renews_on' => $detail->billing_current_period_end?->format('j M Y'),
        ];
    }

    /**
     * The part of the current period still to come, in whole days: [days_left, days_in_period].
     * The period runs from the billing date to the day before the next one; the day of the switch
     * counts as a full day left. [0, 0] when there is no current period.
     *
     * @return array{0: int, 1: int}
     */
    public function periodShare(?Carbon $periodEnd, string $period): array
    {
        $end = $periodEnd?->copy()->startOfDay();
        if (! $end || ! $periodEnd->isFuture()) {
            return [0, 0];
        }

        $start = $period === ArtistPlanService::ANNUAL ? $end->copy()->subYearNoOverflow() : $end->copy()->subMonthNoOverflow();
        $daysInPeriod = max(1, (int) round($start->diffInDays($end, true)));
        $daysLeft = min($daysInPeriod, max(1, (int) round(now()->startOfDay()->diffInDays($end, true))));

        return [$daysLeft, $daysInPeriod];
    }

    /** $amount × days_left ÷ days_in_period, rounded to the cent, half up (66.666 → 66.67). */
    private function shareOf(float $amount, int $daysLeft, int $daysInPeriod): float
    {
        if ($daysInPeriod <= 0 || $amount <= 0) {
            return 0.0;
        }

        return round($amount * $daysLeft / $daysInPeriod + 1e-9, 2, PHP_ROUND_HALF_UP);
    }

    /**
     * One invoice of its own, paid now with the card on file. On failure it is voided (nothing
     * charged) and the Stripe error is rethrown.
     *
     * @param  array<string, string>  $metadata
     */
    private function chargeOneOff(UserDetail $detail, float $amount, string $currency, string $description, string $line, array $metadata): Invoice
    {
        $stripe = $this->stripe();
        $invoice = null;
        try {
            $invoice = $stripe->invoices->create([
                'customer' => $detail->billing_customer_id,
                'collection_method' => 'charge_automatically',
                'auto_advance' => false,
                'pending_invoice_items_behavior' => 'exclude',
                'description' => $description,
                'metadata' => $metadata,
            ]);
            $stripe->invoiceItems->create([
                'customer' => $detail->billing_customer_id,
                'invoice' => $invoice->id,
                'currency' => strtolower($currency),
                'amount' => MoneyCurrency::toStripeAmount($amount, $currency),
                'description' => $line,
            ]);
            $stripe->invoices->finalizeInvoice($invoice->id, ['auto_advance' => false]);

            return $stripe->invoices->pay($invoice->id, ['payment_method' => $detail->billing_payment_method_id, 'off_session' => true]);
        } catch (ApiErrorException $e) {
            if ($invoice) {
                try {
                    $stripe->invoices->voidInvoice($invoice->id);
                } catch (ApiErrorException) {
                    // draft or already void: nothing to undo
                }
            }

            throw $e;
        }
    }

    /**
     * Upgrade during a paid period: (price(new) − price(old)) × remaining, both at the current
     * billing type and artist count. NULL when the new price isn't higher (Stripe prorates it).
     *
     * @return array{amount: float, currency: string, days_left: int, days_in_period: int}|null
     */
    private function upgradeCharge(Subscription $subscription, array $newData): ?array
    {
        $item = $subscription->items->data[0];
        $oldUnit = (int) $item->price->unit_amount;
        $newUnit = (int) $newData['unit_amount'];
        if ($newUnit <= $oldUnit
            || strtolower((string) $item->price->currency) !== strtolower((string) $newData['currency'])
            || (string) ($item->price->recurring->interval ?? 'month') !== (string) ($newData['recurring']['interval'] ?? '')) {
            return null;
        }

        $currency = strtoupper((string) $newData['currency']);
        $period = ($item->price->recurring->interval ?? 'month') === 'year' ? ArtistPlanService::ANNUAL : ArtistPlanService::MONTHLY;
        $end = (int) ($item->current_period_end ?? 0);
        [$left, $in] = $this->periodShare($end > 0 ? Carbon::createFromTimestamp($end) : null, $period);
        if ($in === 0) {
            return null;
        }

        $difference = MoneyCurrency::fromStripeAmount($newUnit - $oldUnit, $currency);

        return ['amount' => $this->shareOf($difference, $left, $in), 'currency' => $currency, 'days_left' => $left, 'days_in_period' => $in];
    }

    /** The plan change failed after its difference was paid: give the money back. */
    private function refundOneOff(UserDetail $detail, Invoice $invoice): void
    {
        try {
            $this->stripe()->creditNotes->create([
                'invoice' => $invoice->id,
                'lines' => [['type' => 'custom_line_item', 'description' => 'Plan change didn’t go through', 'quantity' => 1, 'unit_amount' => (int) $invoice->total]],
                'refund_amount' => (int) $invoice->total,
            ]);
        } catch (ApiErrorException $e) {
            Log::error('Plan billing: refunding a plan change difference failed: refund it by hand', [
                'user_id' => $detail->user_id,
                'invoice' => $invoice->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Put the artists into the price Stripe bills at the next renewal (no charge now: proration
     * off). A booked change keeps its date and gets the new amounts too.
     */
    private function updateRenewalPrice(UserDetail $detail, int $artists): void
    {
        $subscription = $this->liveSubscription($detail);
        if (! $subscription || $subscription->cancel_at_period_end) {
            return;
        }

        $item = $subscription->items->data[0];
        $interval = (string) ($item->price->recurring->interval ?? 'month');
        $period = $interval === 'year' ? ArtistPlanService::ANNUAL : ArtistPlanService::MONTHLY;
        $billedPlan = Plan::query()->find((int) ($subscription->metadata['plan_id'] ?? 0));
        if (! $billedPlan || ! $this->isPaid($billedPlan, $detail->currency)) {
            return;
        }

        $amount = $this->amountFor($detail, $billedPlan, $period);
        $unit = MoneyCurrency::toStripeAmount($amount['amount'], $amount['currency']);
        $pending = $this->pendingChange($detail);
        // A billing type change booked after an upgrade (schedule, no pending plan): its next price
        // must include the artists too. Release it, change the price, then book it again.
        $billingTypeBooked = ! $pending && ($subscription->schedule || $detail->billing_schedule_id) && $subscription->status === 'active';

        try {
            if ($billingTypeBooked) {
                $this->releaseSchedule($detail, $subscription);
            }
            if ((int) $item->price->unit_amount !== $unit) {
                $this->stripe()->subscriptions->update($subscription->id, [
                    'items' => [['id' => $item->id, 'price_data' => [
                        'currency' => (string) $item->price->currency,
                        'product' => is_string($item->price->product) ? $item->price->product : $item->price->product->id,
                        'unit_amount' => $unit,
                        'recurring' => ['interval' => $interval],
                    ]]],
                    'proration_behavior' => 'none',
                ]);
            }

            if ($billingTypeBooked) {
                $this->bookBillingTypeAgain($detail, $this->stripe()->subscriptions->retrieve($subscription->id));
            }

            // A booked downgrade / billing type change: rebuild it with the new amounts.
            if ($pending && $this->bookedStop($detail) === null) {
                $target = Plan::query()->find($pending['plan_id']);
                if ($target) {
                    $this->scheduleChange($detail->user, $target, $pending['period']);
                }
            }
        } catch (\Throwable $e) {
            Log::error('Plan billing: updating the renewal price for extra artists failed', [
                'user_id' => $detail->user_id,
                'artists' => $artists,
                'error' => $e->getMessage(),
            ]);
            if ($billingTypeBooked) {
                $this->restoreBooking($detail, ['type' => 'billing_type']);
            }
        }

        $this->forgetInvoices($detail);
    }

    /**
     * What adding one more artist costs, when it's above what the plan includes and not already
     * paid for: shown in the invite / accept step before anything is charged.
     *
     * @param  array<string, mixed>  $seat  StudioArtistSeats::state()
     * @return array{number: int, included: int, per_period: string, charge_now: ?string, renews_on: ?string, plan: string, has_card: bool}|null
     */
    public function nextArtistQuote(array $seat): ?array
    {
        if (! $seat['extras_allowed'] || $seat['count'] + 1 <= $seat['max_without_paying'] || ! $seat['detail'] || ! $seat['plan']) {
            return null;
        }

        $billing = $this;
        $detail = $seat['detail'];
        $quote = $billing->extraArtistQuote($detail, $seat['plan']);
        $chargesNow = $detail->billing_subscription_status === 'active' && ! $detail->billing_cancel_at_period_end && $quote['amount'] > 0;

        return [
            'number' => $seat['count'] + 1,
            'included' => $seat['included'],
            'plan' => $seat['plan']->name,
            'per_period' => $quote['per_period_label'],
            'charge_now' => $chargesNow ? $quote['label'] : null,
            'renews_on' => $quote['renews_on'],
            'has_card' => $billing->hasCard($detail),
        ];
    }

    private function seats(): StudioArtistSeats
    {
        return app(StudioArtistSeats::class);
    }

    /* ------------------------------------------------------------------ */
    /* Card                                                                */
    /* ------------------------------------------------------------------ */

    /**
     * Start adding or changing the card on our own page (Stripe Elements). Returns the SetupIntent
     * client secret for Stripe.js. $plan/$period: the plan the artist was choosing, applied once
     * the card is saved (kept on the SetupIntent, so the browser can't change it).
     */
    public function createCardSetup(User $user, ?Plan $plan = null, ?string $period = null): string
    {
        $detail = $this->detail($user);
        $customerId = $this->ensureCustomer($user, $detail);

        $setupIntent = $this->stripe()->setupIntents->create([
            'customer' => $customerId,
            'payment_method_types' => ['card'],
            'usage' => 'off_session', // charged later for renewals
            'metadata' => [
                'purpose' => self::CARD_PURPOSE,
                'user_id' => (string) $user->id,
                'plan_id' => $plan ? (string) $plan->id : '',
                'period' => $plan ? ($period === ArtistPlanService::ANNUAL ? ArtistPlanService::ANNUAL : ArtistPlanService::MONTHLY) : '',
            ],
        ]);

        return (string) $setupIntent->client_secret;
    }

    /**
     * Save the card from a confirmed SetupIntent as the artist's billing card.
     *
     * @return array{plan_id: ?int, period: ?string} the plan the artist was choosing, if any
     */
    public function completeCardSetup(User $user, string $setupIntentId): array
    {
        $setupIntent = $this->stripe()->setupIntents->retrieve($setupIntentId, ['expand' => ['payment_method']]);
        $detail = $this->detail($user);
        $metadata = $setupIntent->metadata;

        if (($metadata['purpose'] ?? null) !== self::CARD_PURPOSE
            || (string) ($metadata['user_id'] ?? '') !== (string) $user->id
            || (string) $setupIntent->customer !== (string) $detail->billing_customer_id) {
            throw new RuntimeException('This card does not belong to your account.');
        }

        if ($setupIntent->status !== 'succeeded') {
            throw new RuntimeException('Your card was not saved. Please try again.');
        }

        $paymentMethod = $setupIntent->payment_method;
        if (! $paymentMethod instanceof PaymentMethod) {
            $paymentMethod = $this->stripe()->paymentMethods->retrieve((string) $paymentMethod);
        }

        if ($detail->billing_payment_method_id !== $paymentMethod->id) {
            $this->saveDefaultCard($detail, $paymentMethod);
        }

        $planId = (string) ($metadata['plan_id'] ?? '');

        return [
            'plan_id' => ctype_digit($planId) ? (int) $planId : null,
            'period' => in_array($metadata['period'] ?? null, [ArtistPlanService::MONTHLY, ArtistPlanService::ANNUAL], true)
                ? $metadata['period']
                : null,
        ];
    }

    private function saveDefaultCard(UserDetail $detail, PaymentMethod $paymentMethod): void
    {
        $stripe = $this->stripe();
        $stripe->customers->update($detail->billing_customer_id, [
            'invoice_settings' => ['default_payment_method' => $paymentMethod->id],
        ]);

        if ($detail->billing_subscription_id && in_array($detail->billing_subscription_status, self::LIVE_STATUSES, true)) {
            $stripe->subscriptions->update($detail->billing_subscription_id, [
                'default_payment_method' => $paymentMethod->id,
            ]);
        }

        $card = $paymentMethod->card;
        $detail->forceFill([
            'billing_payment_method_id' => $paymentMethod->id,
            'billing_card_brand' => $card?->brand,
            'billing_card_last4' => $card?->last4,
            'billing_card_exp' => $card ? sprintf('%02d/%02d', (int) $card->exp_month, ((int) $card->exp_year) % 100) : null,
        ])->save();

        // A payment had failed: try the unpaid invoices again with the new card.
        if (in_array($detail->billing_subscription_status, ['past_due', 'unpaid'], true) || $detail->billing_payment_failed_at) {
            $this->retryOpenInvoices($detail, $paymentMethod->id);
        }
    }

    private function retryOpenInvoices(UserDetail $detail, string $paymentMethodId): void
    {
        $invoices = $this->stripe()->invoices->all([
            'customer' => $detail->billing_customer_id,
            'status' => 'open',
            'limit' => 10,
        ]);

        foreach ($invoices->data as $invoice) {
            try {
                $this->stripe()->invoices->pay($invoice->id, ['payment_method' => $paymentMethodId, 'off_session' => true]);
            } catch (ApiErrorException $e) {
                Log::warning('Plan billing: retrying an open invoice with the new card failed', [
                    'user_id' => $detail->user_id,
                    'invoice' => $invoice->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $this->forgetInvoices($detail);
    }

    /* ------------------------------------------------------------------ */
    /* Subscription                                                        */
    /* ------------------------------------------------------------------ */

    /**
     * Make Stripe bill exactly this: $plan with $period, free until $trialEnd (NULL = no trial).
     * No paid plan (Founding, €0 plan) stops billing.
     *
     * $strict: the payment due now must succeed, otherwise nothing changes and a RuntimeException
     * explains why. Used before switching to a paid plan without a trial.
     */
    public function applyTarget(User $user, ?Plan $plan, ?string $period, ?Carbon $trialEnd, bool $strict = false): string
    {
        $detail = $this->detail($user);
        $wantsPaid = $plan !== null && $this->isPaid($plan, $detail->currency);
        $subscription = $this->liveSubscription($detail);

        if (! $wantsPaid) {
            if ($subscription) {
                $this->stopSubscription($detail, $subscription);
            }

            return self::UNCHANGED;
        }

        $this->assertBillable($plan);
        if (! $this->hasCard($detail)) {
            if ($strict) {
                throw new RuntimeException('Add a card first.');
            }

            return self::UNCHANGED; // free trial without a card: nothing to bill yet
        }

        $period = $period === ArtistPlanService::ANNUAL ? ArtistPlanService::ANNUAL : ArtistPlanService::MONTHLY;
        $amount = $this->amountFor($detail, $plan, $period);
        $priceData = [
            'currency' => strtolower($amount['currency']),
            'product' => $plan->stripe_product_id,
            'unit_amount' => MoneyCurrency::toStripeAmount($amount['amount'], $amount['currency']),
            'recurring' => ['interval' => $period === ArtistPlanService::ANNUAL ? 'year' : 'month'],
        ];
        $metadata = [
            'purpose' => self::SUBSCRIPTION_PURPOSE,
            'user_id' => (string) $user->id,
            'plan_id' => (string) $plan->id,
            'period' => $period,
        ];
        $trialEndTs = $trialEnd && $trialEnd->isFuture() ? $trialEnd->getTimestamp() : null;
        $paymentBehavior = $strict ? 'error_if_incomplete' : 'allow_incomplete';

        // Stripe can't change a subscription's currency: end it and start a new one.
        if ($subscription && strtolower((string) ($subscription->items->data[0]->price->currency ?? '')) !== $priceData['currency']) {
            $this->cancelNow($detail, $subscription);
            $subscription = null;
        }

        // What's booked for the renewal date: put back if this change fails (releaseSchedule drops it).
        $booking = null;
        if ($subscription && $this->bookedStop($detail) === null) {
            $pendingBooking = $this->pendingChange($detail);
            if ($pendingBooking) {
                $booking = ['type' => 'change'] + $pendingBooking;
            } elseif ($subscription->schedule || $detail->billing_schedule_id) {
                $booking = ['type' => 'billing_type'];
            }
        }

        try {
            if ($subscription) {
                if ($this->alreadyMatches($subscription, $priceData, $metadata, $trialEndTs)) {
                    if ($subscription->cancel_at_period_end && $this->bookedStop($detail) !== null) {
                        // A move to Free/Founding is booked (e.g. only the card changed): keep it.
                        $this->storeSubscription($detail, $subscription);

                        return self::UNCHANGED;
                    }
                    if ($subscription->cancel_at_period_end) {
                        // Back on the plan they already paid for: renew again, nothing is charged now.
                        $subscription = $this->stripe()->subscriptions->update($subscription->id, [
                            'cancel_at_period_end' => false,
                            'default_payment_method' => $detail->billing_payment_method_id,
                        ]);
                        $this->storeSubscription($detail, $subscription);

                        return self::RESUMED;
                    }

                    $this->storeSubscription($detail, $subscription);

                    return self::UNCHANGED;
                }

                $currentInterval = (string) ($subscription->items->data[0]->price->recurring->interval ?? 'month');
                if (! $trialEndTs && $subscription->status === 'active' && $subscription->schedule
                    && ! $detail->billing_pending_period
                    && (string) ($subscription->metadata['plan_id'] ?? '') === (string) $plan->id
                    && $currentInterval !== $priceData['recurring']['interval']) {
                    // This plan's billing type change is already booked for the renewal date (after
                    // an upgrade): nothing to do now, e.g. when only the card changed.
                    $this->storeSubscription($detail, $subscription);

                    return self::UNCHANGED;
                }

                // Another plan and another billing type during a paid period: the plan changes now,
                // with the difference charged at the CURRENT billing type; the billing type changes
                // at the renewal date (see scheduleBillingTypeAtRenewal).
                $billingTypeLater = ! $trialEndTs
                    && $subscription->status === 'active'
                    && $currentInterval !== $priceData['recurring']['interval']
                    && (string) ($subscription->metadata['plan_id'] ?? '') !== (string) $plan->id;
                $chargeData = $priceData;
                if ($billingTypeLater) {
                    $currentPeriod = $currentInterval === 'year' ? ArtistPlanService::ANNUAL : ArtistPlanService::MONTHLY;
                    $nowAmount = $this->amountFor($detail, $plan, $currentPeriod);
                    $chargeData = [
                        'currency' => strtolower($nowAmount['currency']),
                        'product' => $plan->stripe_product_id,
                        'unit_amount' => MoneyCurrency::toStripeAmount($nowAmount['amount'], $nowAmount['currency']),
                        'recurring' => ['interval' => $currentInterval],
                    ];
                }

                $this->releaseSchedule($detail, $subscription);
                $params = [
                    'items' => [['id' => $subscription->items->data[0]->id, 'price_data' => $chargeData]],
                    'metadata' => $metadata,
                    'cancel_at_period_end' => false,
                    'default_payment_method' => $detail->billing_payment_method_id,
                    'payment_behavior' => $paymentBehavior,
                    'off_session' => true,
                    // During a trial nothing is owed. A lower price: Stripe credits the unused part.
                    'proration_behavior' => $trialEndTs ? 'none' : 'always_invoice',
                ];
                if ($trialEndTs) {
                    $params['trial_end'] = $trialEndTs;
                } elseif ($subscription->status === 'trialing') {
                    $params['trial_end'] = 'now'; // trial is over: bill the new plan now
                }

                // Upgrade in a paid period: charge (new − old) × days left ÷ days in the period,
                // rounded half up, as its own payment taken BEFORE the plan changes (Stripe's own
                // proration counts seconds, so it is off). If the payment fails nothing changes.
                $upgrade = ! $trialEndTs && $subscription->status === 'active' ? $this->upgradeCharge($subscription, $chargeData) : null;
                $paidInvoice = null;
                if ($upgrade !== null) {
                    $params['proration_behavior'] = 'none';
                    if ($upgrade['amount'] > 0) {
                        $paidInvoice = $this->chargeOneOff(
                            $detail,
                            $upgrade['amount'],
                            $upgrade['currency'],
                            'Plan change to '.$plan->name.': difference for the rest of the current period',
                            $plan->name.' minus current plan, '.$upgrade['days_left'].' of '.$upgrade['days_in_period'].' days left',
                            ['purpose' => 'plan_change', 'user_id' => (string) $user->id, 'plan_id' => (string) $plan->id,
                                'period' => $currentInterval === 'year' ? ArtistPlanService::ANNUAL : ArtistPlanService::MONTHLY],
                        );
                    }
                }

                try {
                    $subscription = $this->stripe()->subscriptions->update($subscription->id, $params);
                } catch (ApiErrorException $e) {
                    if ($paidInvoice) {
                        $this->refundOneOff($detail, $paidInvoice);
                    }

                    throw $e;
                }
                if ($billingTypeLater) {
                    $subscription = $this->scheduleBillingTypeAtRenewal($user, $subscription, $chargeData, $priceData, $metadata);
                }
            } else {
                $params = [
                    'customer' => $detail->billing_customer_id,
                    'items' => [['price_data' => $priceData]],
                    'default_payment_method' => $detail->billing_payment_method_id,
                    'metadata' => $metadata,
                    'payment_behavior' => $paymentBehavior,
                    'off_session' => true,
                ];
                if ($trialEndTs) {
                    $params['trial_end'] = $trialEndTs;
                }

                $subscription = $this->stripe()->subscriptions->create($params);
            }
        } catch (CardException $e) {
            $this->restoreBooking($detail, $booking);
            $reason = rtrim((string) ($e->getError()?->message ?: $e->getMessage()), '. ');

            throw new RuntimeException('Your card was declined'.($reason !== '' ? ': '.$reason : '').'. Try another card.');
        } catch (ApiErrorException $e) {
            $this->restoreBooking($detail, $booking);
            Log::error('Plan billing: Stripe subscription change failed', [
                'user_id' => $user->id,
                'plan_id' => $plan->id,
                'error' => $e->getMessage(),
            ]);

            throw new RuntimeException($strict
                ? 'We couldn’t take the payment. Check your card or try another one.'
                : 'We couldn’t update your billing. Please try again.');
        }

        $this->storeSubscription($detail, $subscription);
        $this->forgetInvoices($detail);
        // The new price already includes the extra artists (charged/prorated with it).
        $this->resetExtraArtists($detail, $plan);

        return self::BILLED;
    }

    /**
     * After an upgrade paid at the current billing type: keep that price until the renewal date,
     * then bill $newData (the other billing type). The payment is already taken, so a failure here
     * is logged rather than undoing the plan change; the billing type then simply stays as it is.
     */
    private function scheduleBillingTypeAtRenewal(User $user, Subscription $subscription, array $nowData, array $newData, array $metadata): Subscription
    {
        $stripe = $this->stripe();
        $schedule = null;
        try {
            $schedule = $stripe->subscriptionSchedules->create(['from_subscription' => $subscription->id]);
            $current = $schedule->phases[0];
            $stripe->subscriptionSchedules->update($schedule->id, [
                'end_behavior' => 'release',
                'phases' => [
                    [
                        'items' => [['quantity' => 1, 'price_data' => $nowData]],
                        'start_date' => $current->start_date,
                        'end_date' => $current->end_date,
                        'metadata' => $metadata,
                        'proration_behavior' => 'none',
                    ],
                    [
                        'items' => [['quantity' => 1, 'price_data' => $newData]],
                        'duration' => ['interval' => $newData['recurring']['interval'], 'interval_count' => 1],
                        'metadata' => $metadata,
                        'proration_behavior' => 'none',
                    ],
                ],
            ]);

            return $stripe->subscriptions->retrieve($subscription->id);
        } catch (ApiErrorException $e) {
            Log::error('Plan billing: upgrade paid, but scheduling the billing type change failed', [
                'user_id' => $user->id,
                'subscription' => $subscription->id,
                'error' => $e->getMessage(),
            ]);
            if ($schedule) {
                $this->releaseScheduleId($schedule->id);
            }

            return $subscription;
        }
    }

    /**
     * A change failed after the booked renewal change was released: book it again, so a declined
     * upgrade leaves things exactly as they were. Never throws (logged).
     *
     * @param  array{type: string, plan_id?: int, period?: string}|null  $booking
     */
    private function restoreBooking(UserDetail $detail, ?array $booking): void
    {
        if (! $booking) {
            return;
        }

        try {
            $detail->refresh();
            $subscription = $this->liveSubscription($detail);
            if (! $subscription || $subscription->status !== 'active' || $subscription->schedule || $subscription->cancel_at_period_end) {
                return; // still booked, or nothing to book on
            }

            if ($booking['type'] === 'change') {
                $target = Plan::query()->find($booking['plan_id']);
                if ($target) {
                    $this->scheduleChange($detail->user, $target, $booking['period']);
                }

                return;
            }

            $this->bookBillingTypeAgain($detail, $subscription);
        } catch (\Throwable $e) {
            Log::error('Plan billing: putting back the booked change after a failed change failed', [
                'user_id' => $detail->user_id,
                'booking' => $booking,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Book (again) the switch to the other billing type at the renewal date for the plan Stripe
     * bills now, with today's amounts (current price until renewal, then the other billing type).
     */
    private function bookBillingTypeAgain(UserDetail $detail, Subscription $subscription): void
    {
        $item = $subscription->items->data[0];
        $plan = Plan::query()->find((int) ($subscription->metadata['plan_id'] ?? 0));
        if (! $plan || ! $this->isPaid($plan, $detail->currency)) {
            return;
        }

        $interval = (string) ($item->price->recurring->interval ?? 'month');
        $newPeriod = $interval === 'year' ? ArtistPlanService::MONTHLY : ArtistPlanService::ANNUAL;
        $newAmount = $this->amountFor($detail, $plan, $newPeriod);
        $nowData = [
            'currency' => (string) $item->price->currency,
            'product' => is_string($item->price->product) ? $item->price->product : $item->price->product->id,
            'unit_amount' => (int) $item->price->unit_amount,
            'recurring' => ['interval' => $interval],
        ];
        $newData = [
            'currency' => strtolower($newAmount['currency']),
            'product' => $plan->stripe_product_id,
            'unit_amount' => MoneyCurrency::toStripeAmount($newAmount['amount'], $newAmount['currency']),
            'recurring' => ['interval' => $newPeriod === ArtistPlanService::ANNUAL ? 'year' : 'month'],
        ];
        $metadata = [
            'purpose' => self::SUBSCRIPTION_PURPOSE,
            'user_id' => (string) $detail->user_id,
            'plan_id' => (string) $plan->id,
            'period' => $newPeriod,
        ];

        $subscription = $this->scheduleBillingTypeAtRenewal($detail->user, $subscription, $nowData, $newData, $metadata);
        $this->storeSubscription($detail, $subscription);
    }

    /** Bring Stripe in line with the plan saved in user_details (after a card is added). */
    public function syncFromDatabase(User $user): void
    {
        $detail = $this->detail($user);
        $plan = $detail->plan_id ? Plan::query()->find($detail->plan_id) : null;
        $trial = $this->plans->activeTrial($user);
        $trialEnd = $plan && $trial && (int) $trial->plan_id === (int) $plan->id ? $trial->ends_at : null;

        $this->applyTarget($user, $plan, $this->plans->billingPeriod($detail), $trialEnd);
    }

    private function alreadyMatches(Subscription $subscription, array $priceData, array $metadata, ?int $trialEndTs): bool
    {
        $price = $subscription->items->data[0]->price ?? null;
        if (! $price || count($subscription->items->data) !== 1) {
            return false;
        }

        $sameTrial = $trialEndTs === null
            ? $subscription->status !== 'trialing'
            : abs((int) $subscription->trial_end - $trialEndTs) < 120;

        return (int) $price->unit_amount === $priceData['unit_amount']
            && strtolower((string) $price->currency) === $priceData['currency']
            && (string) ($price->recurring->interval ?? '') === $priceData['recurring']['interval']
            && (string) $price->product === $priceData['product']
            && (string) ($subscription->metadata['plan_id'] ?? '') === $metadata['plan_id']
            && $sameTrial;
    }

    /**
     * Leaving paid billing: a trial (nothing paid yet) or failed payments end now; a paid period runs
     * out and is not renewed.
     */
    private function stopSubscription(UserDetail $detail, Subscription $subscription): void
    {
        $this->releaseSchedule($detail, $subscription);

        if ($subscription->status === 'active') {
            $subscription = $this->stripe()->subscriptions->update($subscription->id, ['cancel_at_period_end' => true]);
            $this->storeSubscription($detail, $subscription);

            return;
        }

        $this->cancelNow($detail, $subscription);
    }

    private function cancelNow(UserDetail $detail, Subscription $subscription): void
    {
        $this->releaseSchedule($detail, $subscription);

        try {
            $this->stripe()->subscriptions->cancel($subscription->id);
        } catch (ApiErrorException $e) {
            Log::warning('Plan billing: cancelling subscription failed', ['subscription' => $subscription->id, 'error' => $e->getMessage()]);
        }

        $this->clearSubscription($detail);
    }

    /** The artist's current Stripe subscription if it can still be changed; tidies up dead ones. */
    private function liveSubscription(UserDetail $detail): ?Subscription
    {
        if (! $detail->billing_subscription_id) {
            return null;
        }

        try {
            $subscription = $this->stripe()->subscriptions->retrieve($detail->billing_subscription_id);
        } catch (ApiErrorException $e) {
            Log::warning('Plan billing: subscription not found', ['subscription' => $detail->billing_subscription_id, 'error' => $e->getMessage()]);
            $this->clearSubscription($detail);

            return null;
        }

        if (in_array($subscription->status, self::LIVE_STATUSES, true)) {
            return $subscription;
        }

        // incomplete / paused can't be changed: cancel them and start again.
        if (! in_array($subscription->status, self::ENDED_STATUSES, true)) {
            $this->cancelNow($detail, $subscription);
        } else {
            $this->clearSubscription($detail);
        }

        return null;
    }

    private function storeSubscription(UserDetail $detail, Subscription $subscription): void
    {
        if (in_array($subscription->status, self::ENDED_STATUSES, true)) {
            $this->clearSubscription($detail);

            return;
        }

        $item = $subscription->items->data[0] ?? null;
        $periodEnd = $subscription->status === 'trialing' && $subscription->trial_end
            ? (int) $subscription->trial_end
            : (int) ($item?->current_period_end ?? 0);
        $planId = (string) ($subscription->metadata['plan_id'] ?? '');
        $period = ($item?->price?->recurring?->interval ?? null) === 'year'
            ? ArtistPlanService::ANNUAL
            : ArtistPlanService::MONTHLY;
        $scheduleId = $subscription->schedule ?? null;
        $scheduleId = is_string($scheduleId) ? $scheduleId : ($scheduleId->id ?? null);

        // The change waiting for renewal took effect (Stripe now bills the new plan/period): apply it.
        // If the schedule is gone without that, the pending change is simply over.
        $pending = $this->pendingChange($detail);
        $pendingPlanId = $detail->billing_pending_plan_id;
        $pendingPeriod = $detail->billing_pending_period;
        if ($pending) {
            $tookEffect = ctype_digit($planId) && (int) $planId === $pending['plan_id'] && $period === $pending['period'];
            if ($tookEffect) {
                $detail->plan_id = $pending['plan_id'];
                $detail->plan_billing_period = $pending['period'];
            }
            $stopStillBooked = $this->bookedStop($detail) !== null && $subscription->cancel_at_period_end;
            if ($tookEffect || (! $scheduleId && ! $stopStillBooked)) {
                $pendingPlanId = null;
                $pendingPeriod = null;
            }
        }

        // Renewed (a new paid period started): the extra artists billed in it are now the paid ones.
        $oldEnd = $detail->billing_current_period_end;
        $renewed = $oldEnd && $periodEnd > 0 && $subscription->status === 'active'
            && $periodEnd > $oldEnd->getTimestamp() + 86400;

        $detail->forceFill([
            'billing_schedule_id' => $scheduleId,
            'billing_pending_plan_id' => $pendingPlanId,
            'billing_pending_period' => $pendingPeriod,
            'billing_subscription_id' => $subscription->id,
            'billing_subscription_status' => $subscription->status,
            'billing_subscription_plan_id' => ctype_digit($planId) ? (int) $planId : null,
            'billing_subscription_period' => $period,
            'billing_current_period_end' => $periodEnd > 0 ? Carbon::createFromTimestamp($periodEnd) : null,
            'billing_cancel_at_period_end' => (bool) $subscription->cancel_at_period_end,
        ])->save();

        if ($renewed) {
            $this->resetExtraArtists($detail, $detail->plan_id ? Plan::query()->find($detail->plan_id) : null);
        }
    }

    private function clearSubscription(UserDetail $detail): void
    {
        $detail->forceFill([
            'billing_subscription_id' => null,
            'billing_subscription_status' => null,
            'billing_subscription_plan_id' => null,
            'billing_subscription_period' => null,
            'billing_schedule_id' => null,
            'billing_pending_plan_id' => null,
            'billing_pending_period' => null,
            'billing_current_period_end' => null,
            'billing_cancel_at_period_end' => false,
        ])->save();
    }

    /* ------------------------------------------------------------------ */
    /* Webhooks                                                            */
    /* ------------------------------------------------------------------ */

    public function handleEvent(Event $event): void
    {
        $object = $event->data->object;

        switch ($event->type) {
            case 'setup_intent.succeeded':
                if (($object->metadata['purpose'] ?? null) !== self::CARD_PURPOSE) {
                    return;
                }
                $user = User::query()->find((int) ($object->metadata['user_id'] ?? 0));
                if (! $user) {
                    return;
                }
                // Backup for when the page closed before it told us: save the card and bill the
                // plan they're on. (The plan they were choosing is applied by the page only.)
                $this->withUserLock($user->id, function () use ($user, $object): void {
                    $this->completeCardSetup($user, (string) $object->id);
                    $this->syncFromDatabase($user);
                });

                return;

            case 'customer.subscription.created':
            case 'customer.subscription.updated':
            case 'customer.subscription.deleted':
                $this->syncFromStripe((string) $object->id, (string) $object->customer);

                return;

            case 'invoice.paid':
            case 'invoice.payment_failed':
            case 'invoice.payment_action_required':
                $detail = $this->detailForCustomer((string) $object->customer);
                if (! $detail) {
                    return;
                }
                $detail->forceFill([
                    'billing_payment_failed_at' => $event->type === 'invoice.paid' ? null : now(),
                ])->save();
                $this->forgetInvoices($detail);

                $subscriptionId = $object->parent?->subscription_details?->subscription;
                if ($subscriptionId) {
                    $this->syncFromStripe(is_string($subscriptionId) ? $subscriptionId : (string) $subscriptionId->id, (string) $object->customer);
                }

                return;
        }
    }

    /** Copy a subscription's state from Stripe; move the artist off a paid plan Stripe stopped billing. */
    private function syncFromStripe(string $subscriptionId, string $customerId): void
    {
        $detail = $this->detailForCustomer($customerId);
        if (! $detail || ! $detail->user) {
            return;
        }

        $this->withUserLock($detail->user_id, function () use ($detail, $subscriptionId): void {
            $detail->refresh();
            if ($detail->billing_subscription_id !== $subscriptionId) {
                return; // an older subscription we already replaced
            }

            $subscription = $this->stripe()->subscriptions->retrieve($subscriptionId);

            // "unpaid" = Stripe gave up retrying (if set to mark unpaid instead of cancel): stop it.
            if ($subscription->status === 'unpaid') {
                $subscription = $this->stripe()->subscriptions->cancel($subscriptionId);
            }

            $bookedStop = $this->bookedStop($detail);
            $this->storeSubscription($detail, $subscription);

            if (in_array($subscription->status, self::ENDED_STATUSES, true)) {
                $planId = (string) ($subscription->metadata['plan_id'] ?? '');
                if (ctype_digit($planId) && $bookedStop !== null
                    && $this->plans->applyBookedStop($detail->user, (int) $planId, $bookedStop)) {
                    Log::info('Plan billing: paid period ended, booked move applied', [
                        'user_id' => $detail->user_id,
                        'plan_id' => $bookedStop,
                    ]);
                } elseif (ctype_digit($planId) && $this->plans->moveAfterBillingEnded($detail->user, (int) $planId)) {
                    Log::info('Plan billing: subscription ended, artist moved off the paid plan', [
                        'user_id' => $detail->user_id,
                        'plan_id' => $planId,
                    ]);
                }
            }
        });
    }

    /* ------------------------------------------------------------------ */
    /* Display                                                             */
    /* ------------------------------------------------------------------ */

    /**
     * Data for the Billing card on the Plan tab. NULL when there is nothing to show (no paid plan
     * and never billed).
     *
     * @return array<string, mixed>|null
     */
    public function summary(User $user, ?Plan $currentPlan, ?PlanTrial $trial, ?string $then): ?array
    {
        $detail = $this->detail($user);
        $paid = $currentPlan && $this->isPaid($currentPlan, $detail->currency);
        if (! $paid && ! $detail->billing_customer_id) {
            return null;
        }

        $period = $this->plans->billingPeriod($detail) ?? ArtistPlanService::MONTHLY;
        $amountLabel = null;
        if ($paid) {
            $amount = $this->amountFor($detail, $currentPlan, $period);
            $amountLabel = MoneyCurrency::format($amount['amount'], $amount['currency'], true)
                .($period === ArtistPlanService::ANNUAL ? '/year' : '');
        }

        $hasCard = $this->hasCard($detail);
        $onTrial = $paid && $trial && (int) $trial->plan_id === (int) $currentPlan->id;
        $billing = $detail->billing_subscription_id && (int) $detail->billing_subscription_plan_id === (int) $currentPlan?->id;
        $periodEnd = $detail->billing_current_period_end;
        $failed = $detail->billing_payment_failed_at !== null
            || in_array($detail->billing_subscription_status, ['past_due', 'incomplete'], true);

        // A downgrade waiting for the renewal date.
        $pending = null;
        $change = $paid && $billing ? $this->pendingChange($detail) : null;
        $stopTo = $change ? $this->bookedStop($detail) : null;
        $pendingPlan = $change && ! FoundingPlan::isFoundingPlanId($change['plan_id']) ? Plan::query()->find($change['plan_id']) : null;
        if ($change && $stopTo !== null) {
            // A booked move to Free/Founding: no more payments after the paid period.
            $name = FoundingPlan::isFoundingPlanId($stopTo) ? 'Founding' : ($pendingPlan?->name ?? 'Free');
            $pending = [
                'plan_id' => $stopTo,
                'plan_name' => $name,
                'same_plan' => false,
                'stop' => true,
                'period' => null,
                'on' => $change['on']->format('j M Y'),
                'amount' => 'no payments',
                'label' => $name,
            ];
        } elseif ($change && $pendingPlan) {
            $newAmount = $this->amountFor($detail, $pendingPlan, $change['period']);
            $samePlan = (int) $pendingPlan->id === (int) $currentPlan->id;
            $pending = [
                'plan_id' => (int) $pendingPlan->id,
                'plan_name' => $pendingPlan->name,
                'same_plan' => $samePlan,
                'stop' => false,
                'period' => $change['period'],
                'on' => $change['on']->format('j M Y'),
                'amount' => MoneyCurrency::format($newAmount['amount'], $newAmount['currency'], true)
                    .($change['period'] === ArtistPlanService::ANNUAL ? '/year' : '/month'),
                // "monthly billing" / "Pro, monthly"
                'label' => $samePlan
                    ? ($change['period'] === ArtistPlanService::ANNUAL ? 'yearly' : 'monthly').' billing'
                    : $pendingPlan->name.', '.($change['period'] === ArtistPlanService::ANNUAL ? 'yearly' : 'monthly'),
            ];
        }

        // Next payment
        if (! $paid) {
            $next = ['text' => 'No upcoming payments.', 'amount' => null];
        } elseif ($onTrial) {
            $next = ['text' => 'Your first payment when the trial ends.', 'amount' => $amountLabel.' on '.$trial->ends_at->format('j M Y')];
        } elseif ($billing && $pending && $pending['stop'] && ! $failed) {
            $next = ['text' => 'Moves to '.$pending['plan_name'].' on '.$pending['on'].'.', 'amount' => 'No payments from '.$pending['on']];
        } elseif ($billing && $pending && ! $failed) {
            $next = ['text' => 'Switches to '.$pending['label'].'.', 'amount' => $pending['amount'].' from '.$pending['on']];
        } elseif ($billing && $failed) {
            $next = ['text' => 'Your last payment failed. Stripe will try again.', 'amount' => $amountLabel];
        } elseif ($billing && $periodEnd) {
            $next = ['text' => 'Renews automatically.', 'amount' => $amountLabel.' on '.$periodEnd->format('j M Y')];
        } else {
            $next = ['text' => $hasCard ? 'Your payment hasn’t started yet.' : 'Your first payment when you add a card.', 'amount' => $amountLabel];
        }

        // Small print
        if (! $paid) {
            $note = '';
        } elseif ($onTrial && ! $hasCard) {
            $note = 'Add a card before '.$trial->ends_at->format('j M Y').' to stay on '.$currentPlan->name.'. If you don’t, you move to '.($then ?: 'another plan').' automatically and nothing is charged.';
        } elseif ($onTrial) {
            $note = 'Your card is charged '.$amountLabel.' on '.$trial->ends_at->format('j M Y').' unless you switch plans before then.';
        } elseif ($billing && $pending && $pending['stop']) {
            $note = 'You keep '.$currentPlan->name.' until '.$pending['on'].' (already paid, no refund). Then you move to '.$pending['plan_name'].' and payments stop. Pick '.$currentPlan->name.' again to stay on it.';
        } elseif ($billing && $pending) {
            $note = $pending['same_plan']
                ? ($pending['period'] === ArtistPlanService::ANNUAL
                    ? 'You’re billed monthly until '.$pending['on'].'. From then you’re billed '.$pending['amount'].'. Pick monthly again to keep monthly billing.'
                    : 'Your paid year runs until '.$pending['on'].'. From then you’re billed '.$pending['amount'].'. Pick yearly again to keep yearly billing.')
                : 'You keep '.$currentPlan->name.' until '.$pending['on'].' (already paid). Then you move to '.$pending['plan_name'].' at '.$pending['amount'].'. Pick '.$currentPlan->name.' again to stay on it.';
        } elseif ($billing) {
            $note = $period === ArtistPlanService::ANNUAL ? 'Billed once a year. Cancel by switching to a free plan.' : 'Billed every month. Cancel by switching to a free plan.';
        } else {
            $note = 'Add a card to keep using '.$currentPlan->name.'.';
        }

        return [
            'has_card' => $hasCard,
            'card_label' => $hasCard ? ucfirst((string) ($detail->billing_card_brand ?: 'Card')).' •••• '.$detail->billing_card_last4 : null,
            'card_exp' => $hasCard ? $detail->billing_card_exp : null,
            'card_url' => route(($user->role === 'studio' ? 'studio.account.plans' : 'settings.plans').'.billing.card'),
            'failed' => $paid && $failed,
            'plan_name' => $currentPlan?->name,
            'next' => $next,
            'note' => $note,
            'pending' => $pending,
            // Switching to Founding now waits for the paid period to end (or is already booked).
            'founding_on' => $paid && ($this->canScheduleAtRenewal($detail) || $stopTo !== null) ? $periodEnd?->format('j M Y') : null,
            'founding_booked' => $stopTo !== null && FoundingPlan::isFoundingPlanId($stopTo),
            'invoices' => $this->invoices($detail),
            'invoice_email' => config('services.stripe.billing_receipts_emailed') ? $user->email : null,
        ];
    }

    /** Last invoices from Stripe (cached for a minute; cleared by webhooks). */
    private function invoices(UserDetail $detail): array
    {
        if (! $detail->billing_customer_id || ! $this->isConfigured()) {
            return [];
        }

        try {
            return Cache::remember($this->invoiceCacheKey($detail), 60, function () use ($detail): array {
                $list = $this->stripe()->invoices->all(['customer' => $detail->billing_customer_id, 'limit' => 24]);
                $planNames = Plan::query()->pluck('name', 'id');

                return collect($list->data)
                    ->filter(fn ($invoice) => $invoice->status !== 'draft' && (int) $invoice->total !== 0)
                    ->map(fn ($invoice): array => $this->invoiceRow($invoice, $planNames))
                    ->values()
                    ->all();
            });
        } catch (\Throwable $e) {
            Log::warning('Plan billing: could not load invoices', ['user_id' => $detail->user_id, 'error' => $e->getMessage()]);

            return [];
        }
    }

    /**
     * One row of the invoice table: plan invoices (from the subscription) say which plan and period
     * they pay for; anything else billed to this customer is listed as booking fees.
     *
     * @param  \Illuminate\Support\Collection<int|string, string>  $planNames
     * @return array<string, mixed>
     */
    private function invoiceRow(object $invoice, $planNames): array
    {
        $currency = strtoupper((string) $invoice->currency);
        $subscription = $invoice->parent->subscription_details ?? null;
        $lines = $invoice->lines->data ?? [];

        if ($subscription) {
            $meta = $subscription->metadata ?? null;
            $planId = (string) ($meta['plan_id'] ?? '');
            $period = (string) ($meta['period'] ?? '');
            // The line for the plan itself (not a proration credit/charge), else the first line.
            $main = collect($lines)->first(fn ($line) => empty($line->parent->subscription_item_details->proration ?? false)) ?? ($lines[0] ?? null);
            $interval = $main->pricing->price_details->price->recurring->interval ?? null;
            if ($period === '' && $interval) {
                $period = $interval === 'year' ? ArtistPlanService::ANNUAL : ArtistPlanService::MONTHLY;
            }

            $title = trim(($planNames[$planId] ?? 'Plan').' plan'.($period !== '' ? ', '.($period === ArtistPlanService::ANNUAL ? 'yearly' : 'monthly') : ''));
            $detail = $invoice->billing_reason === 'subscription_update'
                ? 'Plan change · difference for the rest of the period'
                : $this->periodRange($main->period->start ?? null, $main->period->end ?? null);
            $type = 'plan';
        } elseif (in_array((string) ($invoice->metadata['purpose'] ?? ''), ['plan_change', 'extra_artist'], true)) {
            // One-off plan charges: the difference of an upgrade, an extra artist.
            $meta = $invoice->metadata;
            $line = (string) ($lines[0]->description ?? '');
            if ((string) $meta['purpose'] === 'plan_change') {
                $period = (string) ($meta['period'] ?? '');
                $title = trim(($planNames[(string) ($meta['plan_id'] ?? '')] ?? 'Plan').' plan'.($period !== '' ? ', '.($period === ArtistPlanService::ANNUAL ? 'yearly' : 'monthly') : ''));
                $detail = 'Plan change · difference for the rest of the period'
                    .(preg_match('/(\d+ of \d+ days left)/', $line, $m) ? ' ('.$m[1].')' : '');
            } else {
                $title = 'Extra artist';
                $detail = $line;
            }
            $type = 'plan';
        } else {
            $title = (string) ($invoice->description ?: ($lines[0]->description ?? 'Booking fees'));
            $detail = count($lines) > 1 ? count($lines).' items' : '';
            $type = 'fees';
        }

        return [
            'type' => $type,
            'date' => Carbon::createFromTimestamp((int) $invoice->created)->format('j M Y'),
            'title' => $title,
            'detail' => $detail,
            'number' => $invoice->number,
            'amount' => MoneyCurrency::format(MoneyCurrency::fromStripeAmount((int) $invoice->total, $currency), $currency),
            'status' => match ($invoice->status) {
                'paid' => 'Paid',
                'open' => 'Due',
                'void' => 'Void',
                'uncollectible' => 'Unpaid',
                default => ucfirst((string) $invoice->status),
            },
            'url' => $invoice->hosted_invoice_url,
            'pdf' => $invoice->invoice_pdf,
        ];
    }

    /** "25 Feb to 24 Mar 2027": Stripe's end is the start of the next period, so the last day is one before. */
    private function periodRange(?int $start, ?int $end): string
    {
        if (! $start || ! $end || $end <= $start) {
            return '';
        }

        $from = Carbon::createFromTimestamp($start);
        $to = Carbon::createFromTimestamp($end)->subDay();

        return $from->format($from->year === $to->year ? 'j M' : 'j M Y').' to '.$to->format('j M Y');
    }

    private function forgetInvoices(UserDetail $detail): void
    {
        Cache::forget($this->invoiceCacheKey($detail));
    }

    private function invoiceCacheKey(UserDetail $detail): string
    {
        return 'plan-billing-invoices:v2:'.$detail->billing_customer_id;
    }

    /* ------------------------------------------------------------------ */
    /* Helpers                                                             */
    /* ------------------------------------------------------------------ */

    private function ensureCustomer(User $user, UserDetail $detail): string
    {
        if ($detail->billing_customer_id) {
            return $detail->billing_customer_id;
        }

        $customer = $this->stripe()->customers->create(array_filter([
            'email' => $user->email,
            'name' => trim(($user->first_name ?? '').' '.($user->last_name ?? '')),
            'metadata' => ['user_id' => (string) $user->id, 'purpose' => self::SUBSCRIPTION_PURPOSE],
        ], fn ($value) => $value !== '' && $value !== null), ['idempotency_key' => 'plan-billing-customer-'.$user->id]);

        $detail->forceFill(['billing_customer_id' => $customer->id])->save();

        return $customer->id;
    }

    private function detail(User $user): UserDetail
    {
        $detail = UserDetail::query()->where('user_id', $user->id)->first();
        if (! $detail) {
            throw new RuntimeException('Finish setting up your account first.');
        }

        return $detail;
    }

    private function detailForCustomer(string $customerId): ?UserDetail
    {
        return $customerId !== ''
            ? UserDetail::query()->with('user')->where('billing_customer_id', $customerId)->first()
            : null;
    }

    private function stripe(): StripeClient
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('Payments are not set up yet. Please try again later.');
        }

        return $this->client ??= new StripeClient((string) config('services.stripe.secret'));
    }
}
