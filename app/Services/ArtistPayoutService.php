<?php

namespace App\Services;

use App\Exceptions\InsufficientPlatformBalanceException;
use App\Mail\ArtistPayoutSentMail;
use App\Models\ArtistPayout;
use App\Models\BalanceCollection;
use App\Models\Booking;
use App\Models\UserDetail;
use App\Models\UserPayout;
use App\Support\ArtistNotificationPreferences;
use App\Support\MoneyCurrency;
use App\Support\StripeConnectCountries;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;

class ArtistPayoutService
{
    /**
     * Request-scoped cache of per-artist fee allocation
     * (own fee + carry-forward of unpaid artist-fee shortfalls).
     *
     * @var array<string, array{outstanding: float, nets: array<int, float>, details: array<int, array{gross: float, fee: float, fee_applied: float, debt_recovered: float, net: float}>}>
     */
    private array $artistFeeAllocationCache = [];

    public function __construct(
        private readonly CancellationService $cancellationService,
        private readonly StripeConnectService $stripeConnect,
        private readonly BookingStripeFundsService $bookingStripeFunds,
        private readonly BookingCheckoutPricingService $pricing,
        private readonly PlatformPayoutAlertService $payoutAlert,
    ) {}

    /**
     * @return array{processed: int, skipped: int, failed: int}
     */
    public function processEligibleBookings(): array
    {
        $stats = ['processed' => 0, 'skipped' => 0, 'failed' => 0];

        Booking::query()
            ->where('payment_status', 'paid')
            ->where(function ($q) {
                // Still open, or closed after deposit but balance may have been collected later.
                $q->where('pay_artist', false)
                    ->orWhere('full_amount_paid', true);
            })
            ->whereNotNull('deposit_amount')
            ->where('deposit_amount', '>', 0)
            ->where(function ($q) {
                $q->whereNull('refunded_at')
                    ->where(function ($q2) {
                        $q2->whereNull('refund_amount')
                            ->orWhere('refund_amount', '<=', 0);
                    });
            })
            ->whereNotIn('status', ['declined'])
            ->with(['artist.userDetail.studio', 'artistPayout', 'balanceCollections'])
            ->orderBy('id')
            ->chunkById(100, function ($bookings) use (&$stats) {
                foreach ($bookings as $booking) {
                    try {
                        if ($this->shouldSkipBookingForStripeFunds($booking)) {
                            $stats['skipped']++;

                            continue;
                        }

                        // Manual artist mode still auto-pays the studio share.
                        // Automatic mode pays artist + studio together.
                        if ($this->processBooking($booking)) {
                            $stats['processed']++;
                        } else {
                            $stats['skipped']++;
                        }
                    } catch (InsufficientPlatformBalanceException $e) {
                        $stats['failed']++;
                        Log::warning('Artist payout skipped: insufficient platform Stripe balance', [
                            'booking_id' => $booking->id,
                            'error' => $e->getMessage(),
                        ]);
                    } catch (\Throwable $e) {
                        $stats['failed']++;
                        Log::error('Artist payout processing failed', [
                            'booking_id' => $booking->id,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }
            });

        return $stats;
    }

    public function processBooking(Booking $booking, bool $allowManualRequest = false): bool
    {
        $booking->loadMissing(['artist.userDetail.studio', 'artistPayout', 'balanceCollections']);

        if (! $this->isBookingPayoutEligible($booking)) {
            $skipReason = 'not_eligible';
            if (
                $this->hasPassedCancellationDeadline($booking)
                && $this->bookingStripeFunds->gateAppliesToBooking($booking)
            ) {
                $this->bookingStripeFunds->syncBooking($booking);
                $booking->refresh();
                if (! $this->bookingStripeFunds->bookingPayoutFundsReady($booking)) {
                    $skipReason = 'stripe_funds_incoming';
                    $this->bookingStripeFunds->recordPayoutFundsSnapshot($booking, 'stripe_funds_incoming');
                }
            }

            $this->logPayoutSkip($booking, $skipReason, [
                'payment_status' => $booking->payment_status,
                'status' => $booking->status,
                'passed_cancellation_window' => $this->hasPassedCancellationDeadline($booking),
                'refunded' => $this->isBookingRefundedForPayout($booking),
                'payout_funds_summary' => $booking->payout_funds_summary ?? null,
            ]);

            return false;
        }

        $userDetail = $booking->artist?->userDetail;
        if (! $userDetail) {
            $this->logPayoutSkip($booking, 'missing_artist_user_detail');

            return false;
        }

        // Deposit may have been marked paid out before a later payment-link balance arrived.
        $this->reopenPayoutIfNewPlatformFunds($booking, $userDetail);

        if ($booking->pay_artist) {
            $this->logPayoutSkip($booking, 'already_paid_out');

            return false;
        }

        // Nothing left for artist or studio (e.g. fee consumed the pot) — settle without a transfer.
        if ($this->markSettledIfNothingOwed($booking, $userDetail)) {
            $this->logPayoutSuccess($booking, 'settled_nothing_owed', [
                'artist_user_id' => $booking->artist_user_id,
            ]);

            return true;
        }

        $manual = $this->isManualPayoutMode($userDetail);

        // Scheduler / auto: always release studio share; hold artist share when mode is manual.
        if (! $allowManualRequest && $manual) {
            $ok = $this->processStudioAutoPayout($booking, $userDetail);
            if ($ok) {
                $this->logPayoutSuccess($booking, 'studio_auto_while_artist_manual', [
                    'artist_user_id' => $booking->artist_user_id,
                    'studio_remaining' => $this->remainingStudioPayoutAmount($booking, $userDetail),
                ]);
            } else {
                $this->logPayoutSkip($booking, 'manual_mode_artist_held', [
                    'artist_user_id' => $booking->artist_user_id,
                    'studio_remaining' => $this->remainingStudioPayoutAmount($booking, $userDetail),
                    'studio_ready' => $this->isStudioSharePayoutReady($userDetail, $booking),
                ]);
            }

            return $ok;
        }

        if (! $this->isArtistPaymentReady($userDetail, $booking)) {
            $this->logPayoutSkip($booking, 'artist_payment_not_ready', [
                'artist_user_id' => $booking->artist_user_id,
                'payment_type' => $this->resolvePayoutPaymentType($booking, $userDetail),
                'artist_percent' => $this->resolvePayoutArtistPercent($booking, $userDetail),
                'stripe_needs_requirement' => $this->artistStripeNeedsRequirement($userDetail),
                'stripe_account_id' => $this->artistStripeAccountId($userDetail),
            ]);

            return false;
        }

        $amount = $this->remainingPayoutAmount($booking, $userDetail);
        if ($amount > 0) {
            $ok = $this->transferBookingPayout($booking, $userDetail, $amount, $allowManualRequest);
            if ($ok) {
                $this->logPayoutSuccess($booking, 'artist_transfer', [
                    'artist_user_id' => $booking->artist_user_id,
                    'amount' => $amount,
                    'currency' => MoneyCurrency::code($booking->currency ?: $userDetail->currency),
                    'manual_request' => $allowManualRequest,
                ]);
            } else {
                $this->logPayoutSkip($booking, 'artist_transfer_returned_false', [
                    'artist_user_id' => $booking->artist_user_id,
                    'amount' => $amount,
                    'currency' => MoneyCurrency::code($booking->currency ?: $userDetail->currency),
                    'manual_request' => $allowManualRequest,
                ]);
            }

            return $ok;
        }

        // Studio-only remainder (artist already paid, or 0% artist).
        $studioRemaining = $this->remainingStudioPayoutAmount($booking, $userDetail);
        if ($studioRemaining > 0) {
            $ok = $this->transferBookingPayout(
                $booking,
                $userDetail,
                0.0,
                $allowManualRequest,
                studioOnly: true,
            );
            if ($ok) {
                $this->logPayoutSuccess($booking, 'studio_only_transfer', [
                    'artist_user_id' => $booking->artist_user_id,
                    'studio_amount' => $studioRemaining,
                    'currency' => MoneyCurrency::code($booking->currency ?: $userDetail->currency),
                ]);
            } else {
                $this->logPayoutSkip($booking, 'studio_only_transfer_returned_false', [
                    'artist_user_id' => $booking->artist_user_id,
                    'studio_amount' => $studioRemaining,
                    'currency' => MoneyCurrency::code($booking->currency ?: $userDetail->currency),
                ]);
            }

            return $ok;
        }

        $this->logPayoutSkip($booking, 'nothing_remaining_to_pay', [
            'artist_user_id' => $booking->artist_user_id,
            'artist_remaining' => $amount,
            'studio_remaining' => $studioRemaining,
        ]);

            return false;
        }

    /**
     * @param  array<string, mixed>  $context
     */
    private function logPayoutSkip(Booking $booking, string $reason, array $context = []): void
    {
        Log::info('Artist payout skipped', [
            'booking_id' => $booking->id,
            'reason' => $reason,
            ...$context,
        ]);
    }

    private function shouldSkipBookingForStripeFunds(Booking $booking): bool
    {
        if (! $this->bookingStripeFunds->gateAppliesToBooking($booking)) {
            return false;
        }

        if (! $this->hasPassedCancellationDeadline($booking)) {
            return false;
        }

        $booking->loadMissing('balanceCollections', 'artistPayout');

        if ($this->bookingStripeFunds->allPaidStripeLegsAvailableOnStripe($booking)) {
            $this->bookingStripeFunds->syncBooking($booking);
            $booking->refresh();

            return false;
        }

        $this->bookingStripeFunds->syncBooking($booking);
        $booking->refresh();

        $this->logPayoutSkip($booking, 'stripe_funds_incoming', [
            'payout_funds_summary' => $booking->payout_funds_summary,
            'stripe_funds_status' => $booking->stripe_funds_status,
            'gate_applies' => true,
        ]);
        $this->bookingStripeFunds->recordPayoutFundsSnapshot($booking, 'stripe_funds_incoming');

        return true;
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function logPayoutSuccess(Booking $booking, string $outcome, array $context = []): void
    {
        Log::info('Artist payout succeeded', [
            'booking_id' => $booking->id,
            'outcome' => $outcome,
            ...$context,
        ]);
    }

    /**
     * Auto-release the studio share even when the artist is on manual payout mode.
     */
    private function processStudioAutoPayout(Booking $booking, UserDetail $userDetail): bool
    {
        if ($this->markSettledIfNothingOwed($booking, $userDetail)) {
            return true;
        }

        $studioRemaining = $this->remainingStudioPayoutAmount($booking, $userDetail);
        if ($studioRemaining < 0.01) {
            return false;
        }

        if (! $this->isStudioSharePayoutReady($userDetail, $booking)) {
            return false;
        }

        return $this->transferBookingPayout(
            $booking,
            $userDetail,
            0.0,
            allowManualRequest: false,
            studioOnly: true,
        );
    }

    /**
     * When platform net left for both sides is €0, mark the booking paid out so it
     * leaves the payout queue (no Stripe transfer needed).
     */
    private function markSettledIfNothingOwed(Booking $booking, UserDetail $userDetail): bool
    {
        $artistRemaining = $this->remainingPayoutAmount($booking, $userDetail);
        $studioRemaining = $this->remainingStudioPayoutAmount($booking, $userDetail);
        if ($artistRemaining >= 0.01 || $studioRemaining >= 0.01) {
            return false;
        }

        return DB::transaction(function () use ($booking, $userDetail) {
            $locked = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->first();

            if (! $locked || $locked->pay_artist) {
            return false;
        }

            // Re-check under lock — another worker may have released funds.
            if (
                $this->remainingPayoutAmount($locked, $userDetail) >= 0.01
                || $this->remainingStudioPayoutAmount($locked, $userDetail) >= 0.01
            ) {
            return false;
        }

            // More platform money may still arrive (payment-link balance) — keep the booking open.
            if ($this->mayReceiveMorePlatformFunds($locked)) {
                return false;
            }

            $releasedArtist = $this->releasedArtistAmount($locked);
            $releasedStudio = $this->releasedStudioAmount($locked);
            $payout = $locked->artistPayout()->first();
            $payload = [
                'amount' => $releasedArtist,
                'artist_amount' => $releasedArtist,
                'studio_amount' => $releasedStudio,
                'currency' => strtoupper((string) ($locked->currency ?: 'EUR')),
                'status' => ArtistPayout::STATUS_COMPLETED,
                'failure_reason' => null,
            ];

            if ($payout) {
                $payout->update($payload);
            } else {
                ArtistPayout::create([
                    'booking_id' => $locked->id,
                    ...$payload,
                ]);
            }

            $locked->update([
                'pay_artist' => true,
                'deposit_released' => true,
                'deposit_released_at' => $locked->deposit_released_at ?: now(),
            ]);

            return true;
        });
    }

    /**
     * Manual payout request: transfer up to $amount from eligible booking balances (FIFO).
     *
     * @return array{amount: float, currency: string, bookings: int}
     */
    public function requestManualPayout(UserDetail $userDetail, float $amount): array
    {
        $userDetail->loadMissing(['user', 'studio']);

        if (! $this->isManualPayoutMode($userDetail)) {
            throw ValidationException::withMessages([
                'amount' => ['Manual payout requests are only available when payout mode is set to manual.'],
            ]);
        }

        if (! $this->isArtistPaymentReady($userDetail)) {
            throw ValidationException::withMessages([
                'amount' => ['Complete payout setup before requesting a payout.'],
            ]);
        }

        $currency = MoneyCurrency::code($userDetail->currency);
        $amount = MoneyCurrency::round($amount, $currency);
        if ($amount < 0.01) {
            throw ValidationException::withMessages([
                'amount' => ['Enter an amount greater than zero.'],
            ]);
        }

        $artistUserId = (int) $userDetail->user_id;
        $available = $this->availableBalanceForArtist($artistUserId, $userDetail);
        if ($amount > $available + 0.001) {
            throw ValidationException::withMessages([
                'amount' => ['Amount cannot exceed your available balance of '.number_format($available, 2).'.'],
            ]);
        }

        if (! $this->payoutAlert->hasSufficientPlatformBalance($amount, $currency)) {
            $this->notifyLowPlatformBalance(
                amount: $amount,
                currency: $currency,
                source: 'manual_request',
                userDetail: $userDetail,
            );

            throw ValidationException::withMessages([
                'amount' => ['Withdraw is unavailable right now. Please contact support.'],
            ]);
        }

        $eligible = $this->eligibleBookingsForArtist($artistUserId);
        $remaining = $amount;
        $paidTotal = 0.0;
        $bookingsPaid = 0;

        foreach ($eligible as $booking) {
            if ($remaining < 0.01) {
                break;
            }

            $booking->loadMissing(['artist.userDetail.studio', 'artistPayout']);
            $slice = min($remaining, $this->remainingPayoutAmount($booking, $userDetail));
            if ($slice < 0.01) {
                continue;
            }

            if ($this->transferBookingPayout($booking, $userDetail, $slice, allowManualRequest: true)) {
                $paidTotal = round($paidTotal + $slice, 2);
                $remaining = round($remaining - $slice, 2);
                $bookingsPaid++;
                $currency = strtoupper((string) ($booking->currency ?: $currency));
            }
        }

        if ($paidTotal < 0.01) {
            throw ValidationException::withMessages([
                'amount' => ['No eligible balance could be paid out right now. Please try again later.'],
            ]);
        }

        return [
            'amount' => $paidTotal,
            'currency' => $currency,
            'bookings' => $bookingsPaid,
        ];
    }

    public function isManualPayoutMode(?UserDetail $userDetail): bool
    {
        if (! $userDetail) {
            return false;
        }

        $mode = (string) ($userDetail->activePayout()?->payout_mode ?? 'automatic');

        return $mode !== 'automatic';
    }

    public function availableBalanceForArtist(int $artistUserId, ?UserDetail $userDetail = null): float
    {
        if (! $userDetail) {
            $userDetail = UserDetail::query()->where('user_id', $artistUserId)->first();
        }
        if (! $userDetail) {
            return 0.0;
        }

        $payoutCurrency = MoneyCurrency::code($userDetail->currency);
        $total = 0.0;
        foreach ($this->eligibleBookingsForArtist($artistUserId) as $booking) {
            if (MoneyCurrency::code($booking->currency ?: $userDetail->currency) !== $payoutCurrency) {
                continue;
            }
            $total += $this->remainingPayoutAmount($booking, $userDetail);
        }

        return round($total, 2);
    }

    /**
     * @return \Illuminate\Support\Collection<int, Booking>
     */
    public function eligibleBookingsForArtist(int $artistUserId)
    {
        return Booking::query()
            ->where('artist_user_id', $artistUserId)
            ->where('payment_status', 'paid')
            ->where(function ($q) {
                $q->where('pay_artist', false)
                    ->orWhere('full_amount_paid', true);
            })
            ->whereNotNull('deposit_amount')
            ->where('deposit_amount', '>', 0)
            ->where(function ($q) {
                $q->whereNull('refunded_at')
                    ->where(function ($q2) {
                        $q2->whereNull('refund_amount')
                            ->orWhere('refund_amount', '<=', 0);
                    });
            })
            ->whereNotIn('status', ['declined'])
            ->with(['artistPayout', 'balanceCollections', 'user', 'tattoo', 'artist.userDetail'])
            ->orderBy('id')
            ->get()
            ->filter(function (Booking $booking) {
                if (! $this->isBookingPayoutEligible($booking)) {
                    return false;
                }

                $userDetail = $booking->artist?->userDetail
                    ?? UserDetail::query()->where('user_id', $booking->artist_user_id)->first();
                if (! $userDetail) {
                    return false;
                }

                $this->reopenPayoutIfNewPlatformFunds($booking, $userDetail);

                return ! $booking->pay_artist
                    && (
                        $this->remainingPayoutAmount($booking, $userDetail) >= 0.01
                        || $this->remainingStudioPayoutAmount($booking, $userDetail) >= 0.01
                    );
            })
            ->values();
    }

    /**
     * Whether a paid booking's artist share can be withdrawn or auto-paid out.
     * Requires the cancellation window to have passed (completion is not required).
     * Later payment-link balances increase remaining and can be paid on a later run.
     */
    public function isBookingPayoutEligible(Booking $booking): bool
    {
        if (($booking->payment_status ?? '') !== 'paid') {
            return false;
        }

        if ($this->isBookingRefundedForPayout($booking)) {
            return false;
        }

        if (strtolower((string) ($booking->status ?? '')) === 'declined') {
            return false;
        }

        if (! $this->hasPassedCancellationDeadline($booking)) {
            return false;
        }

        if ($this->bookingStripeFunds->gateAppliesToBooking($booking)) {
            if (! $this->bookingStripeFunds->allPaidStripeLegsAvailableOnStripe($booking)) {
                $this->bookingStripeFunds->syncBooking($booking);
                $booking->refresh();

                return false;
            }

            $this->bookingStripeFunds->syncBooking($booking);
            $booking->refresh();
        }

        return true;
    }

    /**
     * True when more platform-collected money may still arrive (e.g. payment-link balance).
     * In that case we must not close the booking with pay_artist after the deposit payout.
     */
    public function mayReceiveMorePlatformFunds(Booking $booking): bool
    {
        if ($this->pendingPlatformBalanceAmount($booking) >= 0.01) {
            return true;
        }

        if ($booking->full_amount_paid || $booking->remaining_amount_released) {
            return false;
        }

        // Quote balance still outstanding — may be collected via payment link later.
        return max(0, round((float) $booking->remainingBalanceAmount(), 2)) >= 0.01;
    }

    /**
     * If deposit was marked paid out and a later payment-link balance increased the ledger,
     * reopen so the remaining share can transfer.
     */
    public function reopenPayoutIfNewPlatformFunds(Booking $booking, UserDetail $userDetail): bool
    {
        if (! $booking->pay_artist) {
            return false;
        }

        $artistRemaining = $this->remainingPayoutAmount($booking, $userDetail);
        $studioRemaining = $this->remainingStudioPayoutAmount($booking, $userDetail);
        if ($artistRemaining < 0.01 && $studioRemaining < 0.01) {
            return false;
        }

        $booking->forceFill(['pay_artist' => false])->saveQuietly();
        $booking->pay_artist = false;

        return true;
    }

    private function pendingPlatformBalanceAmount(Booking $booking): float
    {
        $total = 0.0;

        foreach ($this->balanceCollectionsForBooking($booking) as $collection) {
            if ($collection->collection_type !== BalanceCollection::TYPE_PAYMENT_LINK) {
                continue;
            }
            if ($collection->isPaid()) {
                continue;
            }
            $total += max(0, round((float) $collection->amount, 2));
        }

        return round($total, 2);
    }

    /**
     * Skip payouts when the client was refunded (deposit no longer held for the artist).
     */
    private function isBookingRefundedForPayout(Booking $booking): bool
    {
        if (strtolower((string) ($booking->payment_status ?? '')) === 'refunded') {
            return true;
        }

        if ($booking->refunded_at !== null) {
            return true;
        }

        return (float) ($booking->refund_amount ?? 0) > 0.009;
    }

    public function remainingPayoutAmount(Booking $booking, UserDetail $userDetail): float
    {
        // Ledger-based: ignore pay_artist so later payment-link balances can still pay out.
        return $this->remainingPayoutAmountIgnoringSettledFlag($booking, $userDetail);
    }

    public function remainingStudioPayoutAmount(Booking $booking, UserDetail $userDetail): float
    {
        return $this->remainingStudioPayoutAmountIgnoringSettledFlag($booking, $userDetail);
    }

    private function remainingPayoutAmountIgnoringSettledFlag(Booking $booking, UserDetail $userDetail): float
    {
        // Studio not connected yet: artist can receive the full remaining platform net.
        if ($this->shouldFallbackStudioShareToArtist($userDetail, $booking)) {
            $platformNet = $this->computePlatformNetPayoutAmount($booking, $userDetail);
            $releasedTotal = round(
                $this->releasedArtistAmount($booking) + $this->releasedStudioAmount($booking),
                2
            );

            return max(0, round($platformNet - $releasedTotal, 2));
        }

        $net = $this->computeArtistPayoutAmount($booking, $userDetail);
        $released = $this->releasedArtistAmount($booking);

        return max(0, round($net - $released, 2));
    }

    private function remainingStudioPayoutAmountIgnoringSettledFlag(Booking $booking, UserDetail $userDetail): float
    {
        // Studio share is paid to the artist until the studio Connect account is ready.
        if ($this->shouldFallbackStudioShareToArtist($userDetail, $booking)) {
            return 0.0;
        }

        $net = $this->computeStudioPayoutAmount($booking, $userDetail);
        $released = $this->releasedStudioAmount($booking);
        // Anything already paid to the artist above their split counts against the studio share.
        $artistOverpay = max(
            0,
            round($this->releasedArtistAmount($booking) - $this->computeArtistPayoutAmount($booking, $userDetail), 2)
        );

        return max(0, round($net - $released - $artistOverpay, 2));
    }

    /**
     * Transfer a specific artist-share amount for a booking (and the proportional studio share).
     * Pass $amount = 0 with $studioOnly = true to release the full remaining studio share only.
     */
    public function transferBookingPayout(
        Booking $booking,
        UserDetail $userDetail,
        float $amount,
        bool $allowManualRequest = true,
        bool $studioOnly = false,
    ): bool {
        $booking->loadMissing(['artist.userDetail.studio', 'artistPayout', 'balanceCollections']);
        $userDetail->loadMissing(['studio']);

        if (! $this->isBookingPayoutEligible($booking)) {
            return false;
        }

        $this->reopenPayoutIfNewPlatformFunds($booking, $userDetail);

        if ($booking->pay_artist) {
            return false;
        }

        $fallbackStudioToArtist = $this->shouldFallbackStudioShareToArtist($userDetail, $booking);

        if ($studioOnly) {
            // Never send a studio-only transfer while falling back to the artist.
            if ($fallbackStudioToArtist || ! $this->isStudioSharePayoutReady($userDetail, $booking)) {
                return false;
            }
        } elseif (! $this->isArtistPaymentReady($userDetail, $booking)) {
            return false;
        }

        // Auto path must not send artist funds when the artist is on manual mode.
        if (! $studioOnly && ! $allowManualRequest && $this->isManualPayoutMode($userDetail)) {
            return false;
        }

        $amount = round($amount, 2);
        $artistRemaining = $this->remainingPayoutAmount($booking, $userDetail);
        $studioRemaining = $this->remainingStudioPayoutAmount($booking, $userDetail);

        if ($studioOnly) {
            $artistSlice = 0.0;
            $studioSlice = round($studioRemaining, 2);
        } elseif ($fallbackStudioToArtist) {
            if ($amount < 0) {
                return false;
            }

            if ($amount > $artistRemaining + 0.001) {
                return false;
            }

            // Full remaining platform net goes to the artist; studio gets nothing for this booking slice.
            $artistSlice = min($amount, $artistRemaining);
            $studioSlice = 0.0;
        } else {
            if ($amount < 0) {
                return false;
            }

            if ($amount > $artistRemaining + 0.001) {
                return false;
            }

            $artistSlice = min($amount, $artistRemaining);
            $studioSlice = $this->proportionalStudioSlice(
                $booking,
                $userDetail,
                $artistSlice,
                $studioRemaining,
            );
        }

        if ($artistSlice < 0.01 && $studioSlice < 0.01) {
            // Nothing to send — still settle if the booking owes €0 overall.
            return $this->markSettledIfNothingOwed($booking, $userDetail);
        }

        // Booking currency is the ledger; Stripe transfer currency may differ when the
        // platform settles charges into another currency (e.g. GBP charge → EUR balance).
        $bookingCurrency = MoneyCurrency::code($booking->currency ?: $userDetail->currency);
        $currency = $bookingCurrency;
        $transferArtistSlice = $artistSlice;
        $transferStudioSlice = $studioSlice;

        $locked = DB::transaction(function () use ($booking, $userDetail, $artistSlice, $studioSlice) {
            $lockedBooking = Booking::query()
                ->whereKey($booking->id)
                ->lockForUpdate()
                ->first();

            if (! $lockedBooking || $lockedBooking->pay_artist) {
                return null;
            }

            $lockedBooking->load('artistPayout');
            if ($artistSlice >= 0.01 && $this->remainingPayoutAmount($lockedBooking, $userDetail) < $artistSlice - 0.001) {
                return null;
            }
            if ($studioSlice >= 0.01 && $this->remainingStudioPayoutAmount($lockedBooking, $userDetail) < $studioSlice - 0.001) {
                return null;
            }

            return $lockedBooking;
        });

        if (! $locked) {
            return false;
        }

        $locked->loadMissing('balanceCollections', 'artistPayout');
        if (! $this->bookingStripeFunds->canProceedWithTransfer($locked)) {
            $this->logPayoutSkip($locked, 'stripe_funds_incoming', [
                'payout_funds_summary' => $locked->payout_funds_summary,
                'stripe_funds_status' => $locked->stripe_funds_status,
            ]);

            return false;
        }

        $alreadyReleasedArtist = $this->releasedArtistAmount($locked);
        $alreadyReleasedStudio = $this->releasedStudioAmount($locked);
        $newArtistTotal = round($alreadyReleasedArtist + $artistSlice, 2);
        $newStudioTotal = round($alreadyReleasedStudio + $studioSlice, 2);
        $platformNet = $this->computePlatformNetPayoutAmount($locked, $userDetail);
        // Fully paid once the whole platform net has been released (artist and/or studio),
        // including the fallback case where the artist received the studio share.
        // Do not close while a payment-link balance may still arrive.
        $fullyPaid = round($newArtistTotal + $newStudioTotal, 2) >= round($platformNet, 2) - 0.001
            && ! $this->mayReceiveMorePlatformFunds($locked);

        $artistTransfer = null;
        $studioTransfer = null;
        $artistAccountId = null;
        $studioAccountId = null;
        $sourceChargeId = null;
        $artistCents = 0;
        $studioCents = 0;
        $totalTransferAmount = 0.0;

        try {
            [
                'source_charge_id' => $sourceChargeId,
                'transfer_currency' => $currency,
                'artist_slice' => $transferArtistSlice,
                'studio_slice' => $transferStudioSlice,
            ] = $this->resolveTransferSettlement(
                booking: $locked,
                bookingCurrency: $bookingCurrency,
                artistSlice: $artistSlice,
                studioSlice: $studioSlice,
                fullyPaid: $fullyPaid,
                alreadyReleasedArtist: $alreadyReleasedArtist,
                alreadyReleasedStudio: $alreadyReleasedStudio,
            );

            // Prefer the Connect account that matches the booking currency (account used when booked).
            if ($artistSlice >= 0.01) {
                $artistAccountId = $this->resolveArtistConnectedAccountId($userDetail, $bookingCurrency);
                if (! $artistAccountId) {
                    $this->logPayoutSkip($locked, 'no_artist_connect_account_for_currency', [
                        'artist_user_id' => $locked->artist_user_id,
                        'booking_currency' => $bookingCurrency,
                        'artist_slice' => $artistSlice,
                    ]);

                    return false;
                }
            }
            if ($studioSlice >= 0.01) {
                $studioAccountId = $this->resolveStudioConnectedAccountId($userDetail);
                if (! $studioAccountId) {
                    $this->logPayoutSkip($locked, 'no_studio_connect_account', [
                        'artist_user_id' => $locked->artist_user_id,
                        'studio_slice' => $studioSlice,
                    ]);

                    return false;
                }
            }

            $artistCents = MoneyCurrency::toStripeAmount($transferArtistSlice, $currency);
            $studioCents = MoneyCurrency::toStripeAmount($transferStudioSlice, $currency);
            $totalTransferAmount = MoneyCurrency::round($transferArtistSlice + $transferStudioSlice, $currency);

            $this->guardPlatformBalanceForTransfer(
                amount: $totalTransferAmount,
                currency: $currency,
                sourceChargeId: $sourceChargeId,
                allowManualRequest: $allowManualRequest,
                booking: $locked,
                userDetail: $userDetail,
            );

            if ($this->bookingStripeFunds->gateAppliesToBooking($locked)) {
                $this->bookingStripeFunds->recordPayoutFundsSnapshot($locked, null);
            }

            $idempotencyBase = 'payout_booking_'.$locked->id
                .'_a'.MoneyCurrency::toStripeAmount($newArtistTotal, $bookingCurrency)
                .'_s'.MoneyCurrency::toStripeAmount($newStudioTotal, $bookingCurrency)
                .'_'.$currency;

            if ($artistCents >= 1 && $artistAccountId) {
                $artistTransfer = $this->stripeConnect->transferToConnectedAccount(
                    destinationAccountId: $artistAccountId,
                    amountCents: $artistCents,
                    currency: $currency,
                    sourceChargeId: $sourceChargeId,
                metadata: [
                    'booking_id' => (string) $locked->id,
                    'artist_user_id' => (string) $locked->artist_user_id,
                    'payment_intent_id' => (string) ($locked->payment_intent_id ?? ''),
                        'payment_provider' => (string) ($locked->payment_provider ?? 'stripe'),
                        'payout_role' => 'artist',
                        'payout_slice' => (string) $artistSlice,
                        'fully_paid' => $fullyPaid ? '1' : '0',
                        'studio_share_fallback' => ! empty($fallbackStudioToArtist) ? '1' : '0',
                    ],
                    idempotencyKey: $idempotencyBase.'_artist',
                );
            }

            if ($studioCents >= 1 && $studioAccountId) {
                $studioTransfer = $this->stripeConnect->transferToConnectedAccount(
                    destinationAccountId: $studioAccountId,
                    amountCents: $studioCents,
                    currency: $currency,
                    sourceChargeId: $sourceChargeId,
                    metadata: [
                        'booking_id' => (string) $locked->id,
                        'artist_user_id' => (string) $locked->artist_user_id,
                        'payment_intent_id' => (string) ($locked->payment_intent_id ?? ''),
                        'payment_provider' => (string) ($locked->payment_provider ?? 'stripe'),
                        'payout_role' => 'studio',
                        'payout_slice' => (string) $studioSlice,
                        'fully_paid' => $fullyPaid ? '1' : '0',
                    ],
                    idempotencyKey: $idempotencyBase.'_studio',
                );
            }
        } catch (ApiErrorException $e) {
            $studioFailedAfterArtist = $artistTransfer !== null && $studioCents >= 1;

            // Artist transfer may have already succeeded — persist that slice before failing.
            if ($artistTransfer) {
                DB::transaction(function () use (
                    $locked,
                    $newArtistTotal,
                    $alreadyReleasedStudio,
                    $artistTransfer,
                    $e,
                    $studioFailedAfterArtist,
                ) {
                    $booking = Booking::query()
                        ->whereKey($locked->id)
                        ->lockForUpdate()
                        ->first();
                    if (! $booking || $booking->pay_artist) {
                        return;
                    }

                    $payout = $booking->artistPayout()->first();
                    $payload = [
                        'amount' => $newArtistTotal,
                        'artist_amount' => $newArtistTotal,
                        'studio_amount' => $alreadyReleasedStudio,
                        'stripe_transfer_id' => $artistTransfer['id'],
                        'stripe_account_id' => $artistTransfer['destination'],
                        'currency' => $artistTransfer['currency'],
                        'status' => ArtistPayout::STATUS_COMPLETED,
                        'failure_reason' => $studioFailedAfterArtist
                            ? 'Studio transfer failed: '.$e->getMessage()
                            : null,
                    ];

                    if ($payout) {
                        $payout->update($payload);
                    } else {
                        ArtistPayout::create([
                            'booking_id' => $booking->id,
                            ...$payload,
                        ]);
                    }
                });
            }

            if ($this->isInsufficientStripeBalanceError($e)) {
                $notifyAmount = $studioFailedAfterArtist ? $studioSlice : $totalTransferAmount;
                $notifySource = $allowManualRequest
                    ? 'manual_request'
                    : ($studioFailedAfterArtist ? 'automatic_studio_payout' : 'automatic_payout');

                $this->notifyLowPlatformBalance(
                    amount: $notifyAmount,
                    currency: $currency,
                    source: $notifySource,
                    userDetail: $userDetail,
                    booking: $locked,
                );

                if ($allowManualRequest) {
                    throw ValidationException::withMessages([
                        'amount' => ['Withdraw is unavailable right now. Please contact support.'],
                    ]);
                }

                throw new InsufficientPlatformBalanceException($e->getMessage());
            }

            // Full failure (no artist transfer completed) — mark payout failed.
            if (! $artistTransfer) {
                $failAccount = $artistAccountId ?? $studioAccountId ?? '';
                $this->recordFailedPayout($locked, $failAccount, $totalTransferAmount, $currency, $e->getMessage());

                if ($studioCents >= 1 && ($artistCents < 1)) {
                    Log::error('Studio payout transfer failed', [
                        'booking_id' => $locked->id,
                        'studio_amount' => $studioSlice,
                        'error' => $e->getMessage(),
                    ]);
                }
            } else {
                Log::error('Studio payout transfer failed after artist transfer succeeded', [
                    'booking_id' => $locked->id,
                    'artist_amount' => $artistSlice,
                    'studio_amount' => $studioSlice,
                    'error' => $e->getMessage(),
                ]);
            }

            throw $e;
        }

        $completed = false;

        DB::transaction(function () use (
            $locked,
            $newArtistTotal,
            $newStudioTotal,
            $artistTransfer,
            $studioTransfer,
            $fullyPaid,
            $artistSlice,
            $studioSlice,
            &$completed
        ) {
            $booking = Booking::query()
                ->whereKey($locked->id)
                ->lockForUpdate()
                ->first();

            if (! $booking || $booking->pay_artist) {
                return;
            }

            $payout = $booking->artistPayout()->first();
            $payload = [
                'amount' => $newArtistTotal,
                'artist_amount' => $newArtistTotal,
                'studio_amount' => $newStudioTotal,
                'currency' => strtoupper((string) (
                    $artistTransfer['currency']
                    ?? $studioTransfer['currency']
                    ?? ($booking->currency ?: 'EUR')
                )),
                'status' => ArtistPayout::STATUS_COMPLETED,
                'failure_reason' => null,
            ];

            if ($artistTransfer) {
                $payload['stripe_transfer_id'] = $artistTransfer['id'];
                $payload['stripe_account_id'] = $artistTransfer['destination'];
            }

            if ($studioTransfer) {
                $payload['studio_stripe_transfer_id'] = $studioTransfer['id'];
                $payload['studio_stripe_account_id'] = $studioTransfer['destination'];
            }

            if ($payout) {
                $payout->update($payload);
            } else {
                ArtistPayout::create([
                    'booking_id' => $booking->id,
                    ...$payload,
                ]);
            }

            if ($fullyPaid) {
            $booking->update([
                'pay_artist' => true,
                'deposit_released' => true,
                    'deposit_released_at' => $booking->deposit_released_at ?: now(),
                ]);
            } elseif ($artistSlice >= 0.01 || $studioSlice >= 0.01) {
                // Partial payout (e.g. deposit only) — keep open for later balance.
                $booking->update([
                    'deposit_released' => true,
                    'deposit_released_at' => $booking->deposit_released_at ?: now(),
                ]);
            }

            $completed = true;
        });

        if ($completed && $artistTransfer && $artistSlice >= 0.01) {
            $this->notifyArtistPayoutSent(
                booking: $locked,
                userDetail: $userDetail,
                amount: $artistSlice,
                currency: (string) ($artistTransfer['currency'] ?? $currency),
                stripeAccountId: (string) ($artistTransfer['destination'] ?? ''),
            );
        }

        return $completed;
    }

    private function notifyArtistPayoutSent(
        Booking $booking,
        UserDetail $userDetail,
        float $amount,
        string $currency,
        string $stripeAccountId,
    ): void {
        $userDetail->loadMissing('user');
        $artist = $userDetail->user;
        $email = trim((string) ($artist?->email ?? ''));
        if (! $artist || $email === '') {
            return;
        }
        if (! ArtistNotificationPreferences::allows($artist, ArtistNotificationPreferences::PAYOUTS_SENT)) {
            return;
        }

        $bankLast4 = null;
        if ($stripeAccountId !== '') {
            $bankLast4 = $this->stripeConnect->resolveBankLast4($stripeAccountId);
        }

        try {
            Mail::to($email)->send(new ArtistPayoutSentMail(
                artist: $artist,
                booking: $booking,
                amount: $amount,
                currency: strtoupper($currency ?: 'EUR'),
                bankLast4: $bankLast4,
            ));
        } catch (\Throwable $e) {
            Log::error('Failed to send artist payout-sent email', [
                'booking_id' => $booking->id,
                'artist_user_id' => $artist->id,
                'amount' => $amount,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Per-booking earnings breakdown for the artist dashboard.
     *
     * @return array{
     *     deposit: float,
     *     balance_platform: float,
     *     balance_cash: float,
     *     balance_pending: float,
     *     booking_fee: float,
     *     gross: float,
     *     net: float
     * }
     */
    public function earningBreakdownForArtist(Booking $booking, ?UserDetail $userDetail): array
    {
        $deposit = max(0, round((float) ($booking->deposit_amount ?? 0), 2));
        $balancePlatform = $this->platformCollectedBalanceAmount($booking);
        $balanceCash = $this->cashBalanceAmount($booking);
        $balancePending = $this->pendingBalanceAmount($booking);
        $gross = round($deposit + $balancePlatform, 2);

        $bookingFee = 0.0;
        if ($userDetail) {
            $allocation = $this->artistFeeAllocationFor((int) $booking->artist_user_id, $userDetail);
            $detail = $allocation['details'][(int) $booking->id] ?? null;
            $bookingFee = $detail
                ? (float) $detail['fee_applied']
                : app(ArtistReferralFeeWaiverService::class)
                    ->artistFeeForBooking($booking, $userDetail);
        }

        $net = $userDetail
            ? $this->computeArtistPayoutAmount($booking, $userDetail)
            : max(0, round($gross, 2));

        return [
            'deposit' => $deposit,
            'balance_platform' => $balancePlatform,
            'balance_cash' => $balanceCash,
            'balance_pending' => $balancePending,
            'booking_fee' => round($bookingFee, 2),
            'gross' => $gross,
            'net' => round($net, 2),
        ];
    }

    /**
     * A02 booking-details money section.
     *
     * @return array<string, mixed>
     */
    public function bookingDetailsMoneyBreakdown(Booking $booking, ?UserDetail $userDetail = null): array
    {
        $currency = MoneyCurrency::code($booking->currency ?: $userDetail?->currency);
        $formatMoney = static fn (float $amount): string => MoneyCurrency::format($amount, $currency);
        $deposit = max(0, round((float) ($booking->deposit_amount ?? 0), 2));
        $balanceDue = max(0, round((float) $booking->remainingBalanceAmount(), 2));
        // When deposit already covers the quote minimum, still project the upper estimated balance.
        if ($balanceDue < 0.01) {
            $rangeMax = max(0, round((float) ($booking->estimatedBalanceRange()['max'] ?? 0), 2));
            if ($rangeMax > 0.009) {
                $balanceDue = $rangeMax;
            }
        }
        $stKey = strtolower((string) ($booking->status ?? ''));
        $paidAt = $booking->created_at?->timezone(config('app.timezone'))->format('d/m');

        $clientFee = max(0, round((float) ($booking->platform_fee ?? 0), 2));
        $artistFee = $userDetail
            ? max(0, round(app(ArtistReferralFeeWaiverService::class)->artistFeeForBooking($booking, $userDetail), 2))
            : 0.0;

        // Include payment-link / platform balance so YOU GET matches deposit + balance collected.
        $platformBalance = $this->platformCollectedBalanceAmount($booking);
        $clientPaid = round($deposit + $platformBalance, 2);
        $stripeFee = $this->stripeFeesForBooking($booking);
        $artistPercent = $this->resolvePayoutArtistPercent($booking, $userDetail);
        $paymentType = $this->resolvePayoutPaymentType($booking, $userDetail);
        $configuredSplit = $paymentType === 'studio_account' && $artistPercent < 100;
        $studioShareFallsToArtist = $configuredSplit
            && $userDetail
            && $this->shouldFallbackStudioShareToArtist($userDetail, $booking);
        $payout = $booking->relationLoaded('artistPayout')
            ? $booking->artistPayout
            : $booking->artistPayout()->first();
        $hasRecordedPayout = $booking->pay_artist
            && $payout?->isCompleted();
        $hasSplit = $configuredSplit && ! $studioShareFallsToArtist;
        if ($hasRecordedPayout) {
            $hasSplit = (float) ($payout->studio_amount ?? 0) > 0.009;
        }

        $studioName = trim((string) ($booking->studio?->name ?? ''));
        if ($studioName === '' && $userDetail) {
            $studioName = trim($userDetail->resolvedStudioName());
        }
        if ($studioName === '') {
            $studioName = 'studio';
        }

        $studioPercent = max(0, 100 - $artistPercent);

        $debtRecovered = 0.0;
        if ($userDetail && (string) ($booking->payment_status ?? '') === 'paid') {
            $feeDetail = $this->artistFeeAllocationFor((int) $booking->artist_user_id, $userDetail)['details'][(int) $booking->id] ?? null;
            $debtRecovered = (float) ($feeDetail['debt_recovered'] ?? 0);
        }
        // Artist-paid platform fee (+ prior shortfall recovery) taken from the shared pot before split.
        $artistSideFee = round($artistFee + $debtRecovered, 2);

        $yourBookingFee = 0.0;
        $studioBookingFee = 0.0;
        if ($hasSplit) {
            $yourShare = round($clientPaid * ($artistPercent / 100), 2);
            $yourStripe = round($stripeFee * ($artistPercent / 100), 2);
            $yourBookingFee = round($artistSideFee * ($artistPercent / 100), 2);
            $studioBookingFee = round($artistSideFee - $yourBookingFee, 2);
            $youGet = max(0, round($yourShare - $yourStripe - $yourBookingFee, 2));
            $studioGets = max(0, round(
                ($clientPaid * ($studioPercent / 100)) - ($stripeFee * ($studioPercent / 100)) - $studioBookingFee,
                2
            ));
        } else {
            // Artist direct: deduct the recorded Stripe fee and any artist booking fee.
            $yourShare = $clientPaid;
            $yourStripe = $stripeFee;
            $yourBookingFee = $artistSideFee;
            $youGet = max(0, round($clientPaid - $stripeFee - $artistSideFee, 2));
            $studioGets = 0.0;
        }

        $depositLabel = $platformBalance > 0.009
            ? 'Client paid · deposit + balance'
            : 'Client paid · deposit';
        if ($paidAt) {
            $depositLabel .= ', '.$paidAt;
        }

        $bookingFeeLabel = null;
        $bookingFeeNote = null;
        if ($clientFee > 0.009) {
            $bookingFeeLabel = $formatMoney($clientFee);
            $bookingFeeNote = 'paid by the client, goes to Bookpay';
        } elseif ($artistSideFee > 0.009) {
            $bookingFeeLabel = $formatMoney($artistSideFee);
            if ($hasSplit) {
                $bookingFeeNote = $debtRecovered > 0.009
                    ? 'shared by your split (includes prior fee balance)'
                    : 'shared by your split · you '.$artistPercent.'% · studio '.$studioPercent.'%';
            } else {
                $bookingFeeNote = $debtRecovered > 0.009
                    ? 'deducted from your share (includes prior fee balance)'
                    : 'deducted from your share';
            }
        }

        $footnote = '';
        if ($booking->pay_artist) {
            $footnote = 'Paid to your bank.';
        } else {
            $deadline = $this->cancellationDeadlineAt($booking);
            if ($deadline && now()->lt($deadline)) {
                $footnote = 'Paid to your bank after '.$deadline->timezone(config('app.timezone'))->format('d/m')
                    .', when the cancellation window ends.';
            } elseif ($stKey === 'completed' || $this->hasPassedCancellationDeadline($booking)) {
                $footnote = 'Paid to your bank after the cancellation window ends.';
            } else {
                $footnote = 'Paid to your bank when the cancellation window ends.';
            }
        }
        if ($hasSplit && $studioGets > 0.009) {
            $footnote .= ' '.$studioName.' gets '.$formatMoney($studioGets).'.';
        }
        if ($studioShareFallsToArtist && ! $hasRecordedPayout) {
            $footnote .= ' The studio payout account is not ready, so its share is currently paid to you.';
        }

        $balanceNoteHtml = null;
        $showBalanceTint = $balanceDue > 0.009
            && ! $booking->remaining_amount_released
            && ! $booking->full_amount_paid
            && ! in_array($stKey, ['cancelled', 'completed', 'declined'], true);
        if ($showBalanceTint) {
            $balanceNoteHtml = 'The Stripe fee will be shown after the balance is paid.';
        }

        if ($hasRecordedPayout) {
            $youGet = $this->recordedArtistPayoutAmount($payout);
            $studioGets = max(0, round((float) ($payout->studio_amount ?? 0), 2));
            $yourStripe = $hasSplit
                ? round($stripeFee * ($artistPercent / 100), 2)
                : $stripeFee;
        }

        $yourBookingFeeLabel = null;
        $yourBookingFeeNote = null;
        if ($hasSplit && $yourBookingFee > 0.009) {
            $yourBookingFeeLabel = '-'.$formatMoney($yourBookingFee);
            $yourBookingFeeNote = $artistPercent.'%';
        }

        if ($stKey === 'completed' || $booking->full_amount_paid) {
            $pill = 'Settled';
            $pillClass = 'g';
        } elseif ($showBalanceTint || $stKey === 'pending') {
            $pill = 'Pending';
            $pillClass = 'a';
        } else {
            $pill = 'Paid';
            $pillClass = 'g';
        }

        return [
            'pill' => $pill,
            'pill_class' => $pillClass,
            'deposit_label' => $depositLabel,
            'deposit' => $formatMoney($clientPaid),
            'booking_fee' => $bookingFeeLabel,
            'booking_fee_note' => $bookingFeeNote,
            'stripe_fee' => $stripeFee > 0.009 ? '-'.$formatMoney($stripeFee) : null,
            'stripe_fee_note' => null,
            'has_split' => $hasSplit,
            'split_label' => $hasSplit ? 'Split with '.$studioName : 'Split',
            'split_value' => $hasSplit
                ? 'You '.$artistPercent.'% · Studio '.$studioPercent.'%'
                : 'None',
            'your_share_label' => 'Your share',
            'your_share_note' => $hasSplit ? $artistPercent.'% of '.$formatMoney($clientPaid) : null,
            'your_share' => $formatMoney($yourShare),
            'your_stripe_label' => 'Stripe fee',
            'your_stripe_note' => null,
            'your_stripe' => '-'.$formatMoney($yourStripe),
            'your_booking_fee' => $yourBookingFeeLabel,
            'your_booking_fee_note' => $yourBookingFeeNote,
            'you_get' => $formatMoney($youGet),
            'footnote' => $footnote,
            'balance_note_html' => $balanceNoteHtml,
            'deposit_amount' => $clientPaid,
            'stripe_fee_amount' => $stripeFee,
            'your_stripe_amount' => $yourStripe,
            'artist_side_fee_amount' => $artistSideFee,
            'your_booking_fee_amount' => $yourBookingFee,
            'studio_booking_fee_amount' => $studioBookingFee,
            'you_get_amount' => $youGet,
            'studio_gets_amount' => $studioGets,
        ];
    }

    public function stripeFeesForBooking(Booking $booking): float
    {
        return max(0, round((float) ($booking->processing_fee ?? 0), 2));
    }

    public function estimateStripeFee(float $amount): float
    {
        $amount = max(0, round($amount, 2));
        if ($amount <= 0) {
            return 0.0;
        }

        return round($amount * 0.015 + 0.25, 2);
    }

    public function recordedArtistPayoutAmount(?ArtistPayout $payout): float
    {
        if (! $payout) {
            return 0.0;
        }

        if ($payout->artist_amount !== null) {
            return max(0, round((float) $payout->artist_amount, 2));
        }

        $amount = (float) $payout->amount;
        $studioAmount = max(0, (float) ($payout->studio_amount ?? 0));

        return max(0, round($studioAmount > 0 ? $amount - $studioAmount : $amount, 2));
    }

    /**
     * Gross amount the platform holds for the artist (deposit + platform-collected balance).
     * Excludes cash balance — the artist already received that directly from the client.
     */
    public function collectedGrossForArtist(Booking $booking): float
    {
        $deposit = max(0, round((float) ($booking->deposit_amount ?? 0), 2));

        return round($deposit + $this->platformCollectedBalanceAmount($booking), 2);
    }

    public function computeArtistPayoutAmount(Booking $booking, UserDetail $userDetail): float
    {
        $platformNet = $this->computePlatformNetPayoutAmount($booking, $userDetail);
        $artistPercent = $this->resolvePayoutArtistPercent($booking, $userDetail);

        return max(0, round($platformNet * ($artistPercent / 100), 2));
    }

    public function computeStudioPayoutAmount(Booking $booking, UserDetail $userDetail): float
    {
        $platformNet = $this->computePlatformNetPayoutAmount($booking, $userDetail);
        $artistShare = $this->computeArtistPayoutAmount($booking, $userDetail);

        return max(0, round($platformNet - $artistShare, 2));
    }

    /**
     * Full net held by the platform for this booking (gross − artist fee −
     * recovered unpaid artist-fee shortfalls from earlier bookings), before revenue split.
     *
     * Example: artist absorbs €10 fee, booking A collects €3 → net €0 and €7 remains owed.
     * Booking B collects €50 → own fee €10 plus €7 carry-forward → net €33.
     */
    public function computePlatformNetPayoutAmount(Booking $booking, UserDetail $userDetail): float
    {
        $artistUserId = (int) ($booking->artist_user_id ?? 0);
        if ($artistUserId > 0 && (string) ($booking->payment_status ?? '') === 'paid') {
            $allocation = $this->artistFeeAllocationFor($artistUserId, $userDetail);
            $bookingId = (int) $booking->id;
            if (array_key_exists($bookingId, $allocation['nets'])) {
                return $allocation['nets'][$bookingId];
            }
        }

        $artistFee = app(ArtistReferralFeeWaiverService::class)
            ->artistFeeForBooking($booking, $userDetail);
        $stripeFee = $this->stripeFeesForBooking($booking);

        return max(0, round($this->collectedGrossForArtist($booking) - $artistFee - $stripeFee, 2));
    }

    /**
     * Unpaid artist booking-fee balance still to recover from future payouts.
     */
    public function outstandingArtistPlatformFee(int $artistUserId, UserDetail $userDetail): float
    {
        return $this->artistFeeAllocationFor($artistUserId, $userDetail)['outstanding'];
    }

    /**
     * Walk paid bookings in order: take each booking's artist fee from its gross,
     * then use any surplus to pay down prior shortfalls so the platform always
     * eventually collects the full artist fee.
     *
     * @return array{
     *     outstanding: float,
     *     nets: array<int, float>,
     *     details: array<int, array{gross: float, fee: float, fee_applied: float, debt_recovered: float, net: float}>
     * }
     */
    public function artistFeeAllocationFor(int $artistUserId, UserDetail $userDetail): array
    {
        $cacheKey = $artistUserId.':'.spl_object_id($userDetail);
        if (isset($this->artistFeeAllocationCache[$cacheKey])) {
            return $this->artistFeeAllocationCache[$cacheKey];
        }

        $bookings = Booking::query()
            ->where('artist_user_id', $artistUserId)
            ->where('payment_status', 'paid')
            ->with(['balanceCollections'])
            ->orderBy('id')
            ->get();

        $debt = 0.0;
        $nets = [];
        $details = [];
        $referralWaiver = app(ArtistReferralFeeWaiverService::class);

        foreach ($bookings as $booking) {
            $gross = $this->collectedGrossForArtist($booking);
            $fee = max(0, round($referralWaiver->artistFeeForBooking($booking, $userDetail), 2));
            $stripeFee = $this->stripeFeesForBooking($booking);
            $ownApplied = min($gross, $fee);
            $shortfall = round($fee - $ownApplied, 2);
            $surplus = round($gross - $ownApplied, 2);
            $recovered = min($surplus, $debt);
            $debt = round($debt + $shortfall - $recovered, 2);
            // Stripe processing fees come out of the transferable pot (artist pays them).
            $net = max(0, round($surplus - $recovered - $stripeFee, 2));
            $bookingId = (int) $booking->id;

            $nets[$bookingId] = $net;
            $details[$bookingId] = [
                'gross' => $gross,
                'fee' => $fee,
                'fee_applied' => round($ownApplied + $recovered, 2),
                'debt_recovered' => round($recovered, 2),
                'stripe_fee' => $stripeFee,
                'net' => $net,
            ];
        }

        return $this->artistFeeAllocationCache[$cacheKey] = [
            'outstanding' => max(0, round($debt, 2)),
            'nets' => $nets,
            'details' => $details,
        ];
    }

    /**
     * @return array{payout_payment_type: string, payout_artist_percent: int}
     */
    public function payoutSnapshotForArtist(int $artistUserId): array
    {
        $userDetail = UserDetail::query()->where('user_id', $artistUserId)->first();

        return $this->payoutSnapshotFromUserDetail($userDetail);
    }

    /**
     * @return array{payout_payment_type: string, payout_artist_percent: int}
     */
    public function payoutSnapshotFromUserDetail(?UserDetail $userDetail): array
    {
        if (! $userDetail) {
            return [
                'payout_payment_type' => 'artist_account',
                'payout_artist_percent' => 100,
            ];
        }

        $paymentType = $this->resolvedArtistPaymentType($userDetail);

        if ($paymentType === 'studio_account') {
            return [
                'payout_payment_type' => 'studio_account',
                'payout_artist_percent' => $userDetail->resolvedStudioRevenueArtistPercent(50),
            ];
        }

        return [
            'payout_payment_type' => 'artist_account',
            'payout_artist_percent' => 100,
        ];
    }

    /**
     * Studio revenue split only when user_studios has payout=1 + revenue_split.
     */
    private function resolvedArtistPaymentType(UserDetail $userDetail): string
    {
        return $userDetail->resolvedPayoutPaymentType();
    }

    private function artistStripeAccountId(UserDetail $userDetail): ?string
    {
        $fromPayout = trim((string) ($userDetail->activePayout()?->stripe_account_id ?? ''));
        if ($fromPayout !== '') {
            return $fromPayout;
        }

        $legacy = trim((string) ($userDetail->getAttribute('stripe_account_id') ?? ''));

        return $legacy !== '' ? $legacy : null;
    }

    private function artistStripeNeedsRequirement(UserDetail $userDetail): bool
    {
        $payout = $userDetail->activePayout();
        if ($payout) {
            return ! empty($payout->stripe_requirement);
        }

        return ! empty($userDetail->getAttribute('stripe_requirement'));
    }

    private function artistPayoutStatus(UserDetail $userDetail): string
    {
        $fromPayout = (string) ($userDetail->activePayout()?->status ?? '');
        if ($fromPayout !== '') {
            return $fromPayout;
        }

        return (string) ($userDetail->getAttribute('payment_status') ?? '');
    }

    public function resolvePayoutPaymentType(Booking $booking, ?UserDetail $userDetail = null): string
    {
        $snap = trim((string) ($booking->payout_payment_type ?? ''));
        if ($snap !== '') {
            return $snap;
        }

        return $this->payoutSnapshotFromUserDetail($userDetail)['payout_payment_type'];
    }

    public function resolvePayoutArtistPercent(Booking $booking, ?UserDetail $userDetail = null): int
    {
        if ($booking->payout_artist_percent !== null) {
            return max(0, min(100, (int) $booking->payout_artist_percent));
        }

        $type = $this->resolvePayoutPaymentType($booking, $userDetail);
        if ($type !== 'studio_account') {
            return 100;
        }

        return $this->payoutSnapshotFromUserDetail($userDetail)['payout_artist_percent'];
    }

    private function releasedArtistAmount(Booking $booking): float
    {
        $payout = $booking->relationLoaded('artistPayout')
            ? $booking->artistPayout
            : $booking->artistPayout()->first();

        if (! $payout || ! $payout->isCompleted()) {
            return 0.0;
        }

        return $this->recordedArtistPayoutAmount($payout);
    }

    private function releasedStudioAmount(Booking $booking): float
    {
        $payout = $booking->relationLoaded('artistPayout')
            ? $booking->artistPayout
            : $booking->artistPayout()->first();

        if (! $payout || ! $payout->isCompleted()) {
            return 0.0;
        }

        return (float) ($payout->studio_amount ?? 0);
    }

    /**
     * Studio slice that matches the artist slice for this booking's split.
     * When artist slice is 0, releases the remaining studio share (0% artist cases).
     */
    private function proportionalStudioSlice(
        Booking $booking,
        UserDetail $userDetail,
        float $artistSlice,
        float $studioRemaining,
    ): float {
        if ($studioRemaining < 0.01) {
            return 0.0;
        }

        $artistPercent = $this->resolvePayoutArtistPercent($booking, $userDetail);
        if ($artistPercent <= 0) {
            return round($studioRemaining, 2);
        }

        if ($artistPercent >= 100 || $artistSlice < 0.01) {
            return 0.0;
        }

        $fullArtist = $this->computeArtistPayoutAmount($booking, $userDetail);
        if ($fullArtist < 0.01) {
            return round($studioRemaining, 2);
        }

        $ratio = min(1, $artistSlice / $fullArtist);
        $fullStudio = $this->computeStudioPayoutAmount($booking, $userDetail);
        $studioSlice = round($fullStudio * $ratio, 2);

        return min($studioRemaining, max(0, $studioSlice));
    }

    /**
     * Balance paid via payment link (or other platform settlement), not cash at the studio.
     */
    public function platformCollectedBalanceAmount(Booking $booking): float
    {
        $collections = $booking->relationLoaded('balanceCollections')
            ? $booking->balanceCollections
            : $booking->balanceCollections()->get();

        $total = 0.0;

        foreach ($collections as $collection) {
            if (! $this->isPlatformCollectedBalance($collection)) {
                continue;
            }

            $total += max(0, round((float) $collection->amount - (float) ($collection->platform_fee ?? 0), 2));
        }

        return round($total, 2);
    }

    private function isPlatformCollectedBalance(BalanceCollection $collection): bool
    {
        if ($collection->collection_type !== BalanceCollection::TYPE_PAYMENT_LINK) {
            return false;
        }

        return $collection->isPaid();
    }

    public function cashBalanceAmount(Booking $booking): float
    {
        $total = 0.0;

        foreach ($this->balanceCollectionsForBooking($booking) as $collection) {
            if ($collection->collection_type !== BalanceCollection::TYPE_PAID_IN_CASH || ! $collection->isPaid()) {
                continue;
            }

            $total += max(0, round((float) $collection->amount, 2));
        }

        return round($total, 2);
    }

    public function pendingBalanceAmount(Booking $booking): float
    {
        $total = 0.0;

        foreach ($this->balanceCollectionsForBooking($booking) as $collection) {
            if ($collection->isPaid()) {
                continue;
            }

            if ($collection->collection_type === BalanceCollection::TYPE_PAYMENT_LINK
                || $collection->collection_type === BalanceCollection::TYPE_NOT_SETTLED_YET) {
                $total += max(0, round((float) $collection->amount, 2));
            }
        }

        return round($total, 2);
    }

    /**
     * @return \Illuminate\Support\Collection<int, BalanceCollection>
     */
    private function balanceCollectionsForBooking(Booking $booking)
    {
        return $booking->relationLoaded('balanceCollections')
            ? $booking->balanceCollections
            : $booking->balanceCollections()->get();
    }

    public function hasPassedCancellationDeadline(Booking $booking): bool
    {
        $deadline = $this->cancellationDeadlineAt($booking);

        return $deadline !== null && now()->gte($deadline);
    }

    public function cancellationDeadlineAt(Booking $booking): ?Carbon
    {
        if ($booking->cancellation_deadline) {
            return $booking->cancellation_deadline->copy();
        }

        if (! $booking->booking_date || ! $booking->start_time_utc) {
            return null;
        }

        $bookingDateTime = Carbon::parse(
            $booking->booking_date->format('Y-m-d').' '.$booking->start_time_utc
        );
        $windowHours = $this->cancellationService->effectiveCancellationWindowHours($booking);

        return $bookingDateTime->copy()->subHours($windowHours);
    }

    /**
     * Pending payout details for a booking that is not yet withdrawable.
     *
     * @return array{
     *     amount: float,
     *     available_at: string|null,
     *     available_label: string,
     *     reason: string,
     *     sort_key: string
     * }|null
     */
    public function payoutPendingInfo(Booking $booking, UserDetail $userDetail): ?array
    {
        if (($booking->payment_status ?? '') !== 'paid') {
            return null;
        }

        if ($this->isBookingRefundedForPayout($booking)) {
            return null;
        }

        $this->reopenPayoutIfNewPlatformFunds($booking, $userDetail);

        if ($booking->pay_artist) {
            return null;
        }

        $amount = $this->remainingPayoutAmount($booking, $userDetail);
        if ($amount < 0.01) {
            return null;
        }

        $deadline = $this->cancellationDeadlineAt($booking);
        $tz = $booking->timezone ?: config('app.timezone', 'UTC');

        if (
            $this->hasPassedCancellationDeadline($booking)
            && $this->bookingStripeFunds->gateAppliesToBooking($booking)
        ) {
            $this->bookingStripeFunds->syncBooking($booking);
            $booking->refresh();
            if (! $this->bookingStripeFunds->bookingPayoutFundsReady($booking)) {
                $fundsAt = $this->bookingStripeFunds->earliestFundsAvailableAt($booking);
                $label = $fundsAt
                    ? $fundsAt->copy()->timezone($tz)->format('M j, Y g:i A')
                    : 'After the payment clears in Stripe';

                return [
                    'amount' => round($amount, 2),
                    'available_at' => $fundsAt?->toIso8601String(),
                    'available_label' => $label,
                    'reason' => 'After the client payment is available in Stripe.',
                    'sort_key' => $fundsAt?->format('Y-m-d H:i:s') ?? '9998-stripe-funds',
                ];
            }
        }

        if ($this->isBookingPayoutEligible($booking)) {
            return null;
        }

        if ($deadline && ! $this->hasPassedCancellationDeadline($booking)) {
            $label = $deadline->copy()->timezone($tz)->format('M j, Y g:i A');

            return [
                'amount' => round($amount, 2),
                'available_at' => $deadline->toIso8601String(),
                'available_label' => $label,
                'reason' => 'After your cancellation window expires.',
                'sort_key' => $deadline->format('Y-m-d H:i:s'),
            ];
        }

        return [
            'amount' => round($amount, 2),
            'available_at' => null,
            'available_label' => 'When eligible',
            'reason' => 'Not yet eligible for payout',
            'sort_key' => '9999-pending',
        ];
    }

    private function guardPlatformBalanceForTransfer(
        float $amount,
        string $currency,
        ?string $sourceChargeId,
        bool $allowManualRequest,
        Booking $booking,
        UserDetail $userDetail,
    ): void {
        if ($this->bookingStripeFunds->gateAppliesToBooking($booking)) {
            if (! $this->bookingStripeFunds->allPaidStripeLegsAvailableOnStripe($booking)) {
                if ($allowManualRequest) {
                    throw ValidationException::withMessages([
                        'amount' => ['Payout is waiting until this booking\'s Stripe payment is available (not pending).'],
                    ]);
                }

                throw new InsufficientPlatformBalanceException(
                    'Payout blocked: this booking\'s Stripe deposit is still incoming.'
                );
            }

            $linkedChargeSkipsPoolCheck = $sourceChargeId !== null
                && $sourceChargeId !== ''
                && $this->bookingStripeFunds->isChargeFundsAvailable($booking, $sourceChargeId);

            if ($linkedChargeSkipsPoolCheck) {
                return;
            }

            if ($this->payoutAlert->hasSufficientPlatformBalance($amount, $currency)) {
                return;
            }

            $this->notifyLowPlatformBalance(
                amount: $amount,
                currency: $currency,
                source: 'automatic_payout',
                userDetail: $userDetail,
                booking: $booking,
            );

            if ($allowManualRequest) {
                throw ValidationException::withMessages([
                    'amount' => ['Withdraw is unavailable right now. Please contact support.'],
                ]);
            }

            throw new InsufficientPlatformBalanceException('Insufficient platform Stripe balance for payout.');
        }

        $linkedChargeSkipsPoolCheck = $sourceChargeId !== null && $sourceChargeId !== '';
        if ($linkedChargeSkipsPoolCheck) {
            return;
        }

        if ($this->payoutAlert->hasSufficientPlatformBalance($amount, $currency)) {
            return;
        }

        $this->notifyLowPlatformBalance(
            amount: $amount,
            currency: $currency,
            source: $allowManualRequest ? 'manual_request' : 'automatic_payout',
            userDetail: $userDetail,
            booking: $booking,
        );

        if ($allowManualRequest) {
            throw ValidationException::withMessages([
                'amount' => ['Withdraw is unavailable right now. Please contact support.'],
            ]);
        }

        throw new InsufficientPlatformBalanceException('Platform Stripe balance too low for payout.');
    }

    private function notifyLowPlatformBalance(
        float $amount,
        string $currency,
        string $source,
        UserDetail $userDetail,
        ?Booking $booking = null,
    ): void {
        $available = $this->payoutAlert->platformAvailableAmount($currency) ?? 0.0;

        $this->payoutAlert->notifyInsufficientBalance([
            'source' => $source,
            'requested_amount' => $amount,
            'available_amount' => $available,
            'currency' => $currency,
            'artist_name' => $this->artistDisplayName($userDetail),
            'booking_id' => $booking?->id,
            'booking_reference' => $booking?->referenceLabel(),
        ]);
    }

    private function artistDisplayName(UserDetail $userDetail): string
    {
        $userDetail->loadMissing('user');
        $user = $userDetail->user;
        if (! $user) {
            return 'Artist #'.$userDetail->user_id;
        }

        $name = trim($user->first_name.' '.$user->last_name);

        return $name !== '' ? $name : 'Artist #'.$userDetail->user_id;
    }

    private function isInsufficientStripeBalanceError(ApiErrorException $e): bool
    {
        $code = strtolower((string) ($e->getStripeCode() ?? ''));

        return $code === 'balance_insufficient'
            || str_contains(strtolower($e->getMessage()), 'insufficient funds')
            || str_contains(strtolower($e->getMessage()), 'insufficient balance');
    }

    public function isArtistPaymentReady(UserDetail $userDetail, ?Booking $booking = null): bool
    {
        $paymentType = $booking
            ? $this->resolvePayoutPaymentType($booking, $userDetail)
            : $this->resolvedArtistPaymentType($userDetail);

        $artistPercent = $booking
            ? $this->resolvePayoutArtistPercent($booking, $userDetail)
            : (
                $paymentType === 'studio_account'
                    ? $userDetail->resolvedStudioRevenueArtistPercent(50)
                    : 100
            );
        $studioPercent = max(0, 100 - $artistPercent);
        $artistStripeId = $this->artistStripeAccountId($userDetail);

        if ($paymentType === 'artist_account') {
            if ($this->artistStripeNeedsRequirement($userDetail)) {
                return false;
            }

            return $this->isStripeAccountPayoutReady($artistStripeId);
        }

        if ($paymentType === 'studio_account') {
            $link = $userDetail->payoutUserStudio();
            $studio = $link?->studio ?? $userDetail->studio;
            if (! $studio) {
                return false;
            }

            $studioReady = $studioPercent <= 0 || $this->isStudioSharePayoutReady($userDetail, $booking);

            // Studio not ready: still allow payout — studio share falls back to the artist.
            if (! $studioReady) {
                if ($this->artistStripeNeedsRequirement($userDetail)) {
                    return false;
                }

                return $this->isStripeAccountPayoutReady($artistStripeId);
            }

            if ($artistPercent > 0) {
                if ($this->artistStripeNeedsRequirement($userDetail)) {
                    return false;
                }
                if (! $this->isStripeAccountPayoutReady($artistStripeId)) {
                    return false;
                }
            }

            return true;
        }

        return false;
    }

    /**
     * Whether the studio Connect account can receive its share for this booking.
     */
    public function isStudioSharePayoutReady(UserDetail $userDetail, ?Booking $booking = null): bool
    {
        $paymentType = $booking
            ? $this->resolvePayoutPaymentType($booking, $userDetail)
            : $this->resolvedArtistPaymentType($userDetail);

        if ($paymentType !== 'studio_account') {
            return false;
        }

        $link = $userDetail->payoutUserStudio();
        $studio = $link?->studio ?? $userDetail->studio;
            if (! $studio) {
                return false;
            }

        if (! empty($studio->stripe_requirement)) {
                return false;
            }

            return $this->isStripeAccountPayoutReady($studio->resolveStripeAccountId());
        }

    /**
     * Studio revenue-split booking whose studio Connect account is not ready yet.
     * In that case the studio share is paid to the artist instead.
     */
    public function shouldFallbackStudioShareToArtist(UserDetail $userDetail, ?Booking $booking = null): bool
    {
        $paymentType = $booking
            ? $this->resolvePayoutPaymentType($booking, $userDetail)
            : $this->resolvedArtistPaymentType($userDetail);

        if ($paymentType !== 'studio_account') {
        return false;
    }

        $artistPercent = $booking
            ? $this->resolvePayoutArtistPercent($booking, $userDetail)
            : $userDetail->resolvedStudioRevenueArtistPercent(50);
        $studioPercent = max(0, 100 - $artistPercent);

        if ($studioPercent <= 0) {
            return false;
        }

        return ! $this->isStudioSharePayoutReady($userDetail, $booking);
    }

    /**
     * Whether the artist can accept online payments from clients (bookings, payment links, quotes).
     * Platform-settled (inkjin) artists can accept payments before personal Stripe is ready.
     */
    public function canAcceptClientPayments(UserDetail $userDetail): bool
    {
        $legacyType = (string) ($userDetail->getAttribute('payment_type') ?? '');
        if ($legacyType === 'inkjin_account') {
            return true;
        }

        return $this->isArtistPaymentReady($userDetail);
    }

    /**
     * Whether the artist dashboard should show the global payout banner.
     * Uses local flags only (no live Stripe API) so it is safe on every page.
     */
    public function needsPayoutSetupBanner(?UserDetail $userDetail): bool
    {
        return $this->payoutDashboardNotice($userDetail) !== null;
    }

    /**
     * Global payout notice for the artist dashboard (setup vs Stripe restricted).
     *
     * @return array<string, mixed>|null
     */
    public function payoutDashboardNotice(?UserDetail $userDetail): ?array
    {
        if (! $this->needsPayoutSetupReminder($userDetail)) {
            return null;
        }

        if ($this->needsStripeRestrictedNotice($userDetail)) {
            $isStudioPayout = $this->resolvedArtistPaymentType($userDetail) === 'studio_account';

            return [
                'id' => 'payoutRestrictedBanner',
                'theme' => 'red',
                'icon' => 'pause_circle',
                'title' => 'Restricted',
                'subtitle' => 'Payouts paused',
                'description' => $isStudioPayout
                    ? 'Stripe paused payouts because your studio account is missing required information. Ask your studio to add the missing details to start receiving payouts again.'
                    : 'Stripe paused your payouts because your account is missing required information. Add the missing details to start receiving payouts again.',
                'buttonText' => 'Fix Stripe account',
                'buttonIcon' => 'arrow_forward',
                'buttonUrl' => $isStudioPayout
                    ? route('settings.payment')
                    : route('settings.payment.stripe.requirements'),
            ];
        }

        return [
            'id' => 'payoutSetupBanner',
            'theme' => 'amber',
            'icon' => 'payments',
            'title' => 'Payouts not set up',
            'description' => 'You need to setup payouts to accept deposits for bookings.',
            'buttonText' => 'Setup payouts',
            'buttonIcon' => 'settings',
            'buttonUrl' => route('settings.payment'),
        ];
    }

    /**
     * Stripe is connected but still needs user-submittable information.
     */
    private function needsStripeRestrictedNotice(?UserDetail $userDetail): bool
    {
        if (! $userDetail) {
        return false;
    }

        $paymentType = $this->resolvedArtistPaymentType($userDetail);

        if ($paymentType === 'artist_account') {
            return $this->artistStripeAccountId($userDetail) !== null
                && $this->artistStripeNeedsRequirement($userDetail);
        }

        if ($paymentType === 'studio_account') {
            $studio = $userDetail->payoutUserStudio()?->studio ?? $userDetail->studio;

            return $this->artistStripeNeedsRequirement($userDetail)
                || ! empty($studio?->stripe_requirement);
        }

        return false;
    }

    /**
     * Whether the artist still needs to complete payout setup (local flags only).
     */
    public function needsPayoutSetupReminder(?UserDetail $userDetail): bool
    {
        if (! $userDetail) {
            return true;
        }

        $legacyType = (string) ($userDetail->getAttribute('payment_type') ?? '');
        if ($legacyType === 'inkjin_account') {
            return false;
        }

        $paymentType = $this->resolvedArtistPaymentType($userDetail);
        $artistStripeId = $this->artistStripeAccountId($userDetail);
        $status = $this->artistPayoutStatus($userDetail);

        if ($paymentType === 'artist_account') {
            if ($this->artistStripeNeedsRequirement($userDetail)) {
                return true;
            }

            if ($status !== 'approved') {
                return true;
            }

            return $artistStripeId === null;
        }

        if ($paymentType === 'studio_account') {
            $artistPercent = $userDetail->resolvedStudioRevenueArtistPercent(50);
            $studio = $userDetail->payoutUserStudio()?->studio ?? $userDetail->studio;

            if ($artistPercent > 0) {
                if ($this->artistStripeNeedsRequirement($userDetail)) {
                    return true;
                }
                if ($artistStripeId === null) {
                    return true;
                }
            }

            if ($artistPercent < 100) {
                if (! empty($studio?->stripe_requirement)) {
                    return true;
                }
                if (! $studio?->resolveStripeAccountId()) {
                    return true;
                }
            }

            return false;
        }

        return true;
    }

    public function publicBookingUnavailableMessage(): string
    {
        return 'This artist is not currently accepting online bookings. Please check back later.';
    }

    public function clientPaymentsBlockedMessage(UserDetail $userDetail): string
    {
        $paymentType = $this->resolvedArtistPaymentType($userDetail);
        $artistStripeId = $this->artistStripeAccountId($userDetail);
        $studio = $userDetail->payoutUserStudio()?->studio ?? $userDetail->studio;

        if ($paymentType === 'studio_account') {
            $artistPercent = $userDetail->resolvedStudioRevenueArtistPercent(50);
            if ($artistPercent > 0 && $artistStripeId === null) {
                return 'Connect and complete your Stripe payout setup in settings before accepting client payments.';
            }
            if ($artistPercent > 0 && $this->artistStripeNeedsRequirement($userDetail)) {
                return 'Your Stripe account has pending requirements. Complete payout setup in Payment settings before accepting client payments.';
            }
            if ($artistPercent < 100 && ! empty($studio?->stripe_requirement)) {
                return 'Your studio Stripe account has pending requirements. Ask your studio to complete the required information before accepting client payments.';
            }
            if ($artistPercent < 100 && ! $studio?->resolveStripeAccountId()) {
                return 'Your studio payout approval is still pending. Complete payout setup in Payment settings before accepting client payments.';
            }
        }

        if ($paymentType === 'artist_account' && $this->artistPayoutStatus($userDetail) !== 'approved') {
            if ($this->artistStripeNeedsRequirement($userDetail)) {
                return 'Your Stripe account has pending requirements. Complete payout setup in Payment settings before accepting client payments.';
            }
        }

        $accountId = $this->resolveStripeAccountIdForStatus($userDetail);
        if ($accountId !== null && $this->stripeConnect->isConfigured()) {
            try {
                $status = $this->stripeConnect->getOnboardingStatus($accountId);
                if (! empty($status['currently_due'])) {
                    return 'Your Stripe account has pending requirements. Complete payout setup in Payment settings before accepting client payments.';
                }
                if (empty($status['charges_enabled']) || empty($status['payouts_enabled'])) {
                    return 'Your Stripe account is not fully enabled yet. Complete payout setup in Payment settings before accepting client payments.';
                }
            } catch (\Throwable) {
                // Fall through to generic message.
            }
        }

        if ($paymentType === 'artist_account' && $artistStripeId === null) {
            return 'Connect and complete your Stripe payout setup in settings before accepting client payments.';
        }

        return 'Connect and complete your Stripe payout setup in settings before accepting client payments.';
    }

    private function resolveStripeAccountIdForStatus(UserDetail $userDetail): ?string
    {
        $paymentType = $this->resolvedArtistPaymentType($userDetail);

        if ($paymentType === 'artist_account') {
            return $this->artistStripeAccountId($userDetail);
        }

        if ($paymentType === 'studio_account') {
            $artistPercent = $userDetail->resolvedStudioRevenueArtistPercent(50);
            if ($artistPercent > 0) {
                $accountId = $this->artistStripeAccountId($userDetail);
                if ($accountId !== null) {
                    return $accountId;
                }
            }

            $studio = $userDetail->payoutUserStudio()?->studio ?? $userDetail->studio;

            return $studio?->resolveStripeAccountId();
        }

        return null;
    }

    /**
     * Resolve the artist Connect account for a payout.
     * When $preferredCurrency is set, prefer the payout row (active or disconnected)
     * whose bank country matches that currency — i.e. the account used when the booking was paid.
     */
    public function resolveArtistConnectedAccountId(UserDetail $userDetail, ?string $preferredCurrency = null): ?string
    {
        $preferredCurrency = $preferredCurrency !== null && $preferredCurrency !== ''
            ? MoneyCurrency::code($preferredCurrency)
            : null;

        if ($preferredCurrency !== null) {
            $candidates = [];
            $active = $userDetail->activePayout();
            if ($active && filled($active->stripe_account_id)) {
                $candidates[] = $active;
            }
            foreach (UserPayout::disconnectedForUser((int) $userDetail->user_id) as $payout) {
                $candidates[] = $payout;
            }

            foreach ($candidates as $payout) {
                $country = strtoupper(trim((string) ($payout->payout_bank_country ?? '')));
                if ($country === '') {
                    continue;
                }
                $accountCurrency = StripeConnectCountries::currencyForCountry($country);
                if ($accountCurrency && MoneyCurrency::code($accountCurrency) === $preferredCurrency) {
                    $accountId = trim((string) $payout->stripe_account_id);
                    if ($accountId !== '') {
                        return $accountId;
                    }
                }
            }
        }

        return $this->artistStripeAccountId($userDetail);
    }

    /**
     * Align Stripe transfer currency with platform settlement.
     * GBP charges on an EUR platform leave EUR balance_transactions; source_transaction
     * transfers must use that settlement currency (and FX-converted amounts).
     *
     * @return array{source_charge_id: ?string, transfer_currency: string, artist_slice: float, studio_slice: float}
     */
    private function resolveTransferSettlement(
        Booking $booking,
        string $bookingCurrency,
        float $artistSlice,
        float $studioSlice,
        bool $fullyPaid,
        float $alreadyReleasedArtist,
        float $alreadyReleasedStudio,
    ): array {
        $bookingCurrency = MoneyCurrency::code($bookingCurrency);
        $transferCurrency = $bookingCurrency;
        $fxRate = 1.0;
        $sourceChargeId = null;

        if (($booking->payment_provider ?? 'stripe') === 'viva_iris') {
            return [
                'source_charge_id' => null,
                'transfer_currency' => $transferCurrency,
                'artist_slice' => $artistSlice,
                'studio_slice' => $studioSlice,
            ];
        }

        $chargeIds = $this->platformChargeIdsForBooking($booking);
        $canLinkSource = $chargeIds !== []
            && count($chargeIds) === 1
            && $alreadyReleasedArtist < 0.01
            && $alreadyReleasedStudio < 0.01
            && $fullyPaid;

        $balanceTx = null;
        if ($chargeIds !== []) {
            $balanceTx = $this->stripeConnect->resolveChargeBalanceTransaction($chargeIds[0]);
        }

        if ($balanceTx) {
            $settlementCurrency = MoneyCurrency::code($balanceTx['currency'] ?? null);
            if ($settlementCurrency !== $bookingCurrency) {
                $fxRate = (float) ($balanceTx['exchange_rate'] ?? 0);
                if ($fxRate <= 0) {
                    $fxRate = 1.0;
                }
                $transferCurrency = $settlementCurrency;
            }
        }

        if ($canLinkSource) {
            if (
                $this->bookingStripeFunds->gateAppliesToBooking($booking)
                && ! $this->bookingStripeFunds->isChargeFundsAvailable($booking, $chargeIds[0])
            ) {
                $canLinkSource = false;
            }
        }

        if ($canLinkSource) {
            $sourceChargeId = $chargeIds[0];
            // source_transaction requires transfer currency = balance_transaction currency.
            if ($balanceTx) {
                $transferCurrency = MoneyCurrency::code($balanceTx['currency'] ?? $transferCurrency);
                if ($transferCurrency !== $bookingCurrency) {
                    $fxRate = (float) ($balanceTx['exchange_rate'] ?? $fxRate);
                    if ($fxRate <= 0) {
                        $fxRate = 1.0;
                    }
                }
            }
        } elseif ($transferCurrency !== $bookingCurrency) {
            // Multi-charge / partial: pull from platform balance in settlement currency.
            $sourceChargeId = null;
        }

        if (abs($fxRate - 1.0) > 0.000001) {
            $artistSlice = MoneyCurrency::round($artistSlice * $fxRate, $transferCurrency);
            $studioSlice = MoneyCurrency::round($studioSlice * $fxRate, $transferCurrency);
        }

        return [
            'source_charge_id' => $sourceChargeId,
            'transfer_currency' => $transferCurrency,
            'artist_slice' => $artistSlice,
            'studio_slice' => $studioSlice,
        ];
    }

    /**
     * @return list<string>
     */
    private function platformChargeIdsForBooking(Booking $booking): array
    {
        $ids = [];
        $depositCharge = $this->stripeConnect->resolveChargeIdFromPaymentIntent($booking->payment_intent_id);
        if ($depositCharge) {
            $ids[] = $depositCharge;
        }

        foreach ($this->balanceCollectionsForBooking($booking) as $collection) {
            if (! $this->isPlatformCollectedBalance($collection)) {
                continue;
            }
            $chargeId = $this->stripeConnect->resolveChargeIdFromPaymentIntent($collection->payment_intent_id ?? null);
            if ($chargeId && ! in_array($chargeId, $ids, true)) {
                $ids[] = $chargeId;
            }
        }

        return $ids;
    }

    public function resolveStudioConnectedAccountId(UserDetail $userDetail): ?string
    {
        $studio = $userDetail->payoutUserStudio()?->studio;
        if ($studio) {
            return $studio->resolveStripeAccountId();
        }

        $userDetail->loadMissing('studio');

            return $userDetail->studio?->resolveStripeAccountId();
    }

    public function resolveConnectedAccountId(UserDetail $userDetail): ?string
    {
        $paymentType = $this->resolvedArtistPaymentType($userDetail);

        if ($paymentType === 'artist_account') {
            return $this->resolveArtistConnectedAccountId($userDetail);
        }

        if ($paymentType === 'studio_account') {
            $artistPercent = $userDetail->resolvedStudioRevenueArtistPercent(50);
            if ($artistPercent > 0) {
                $artistAccount = $this->resolveArtistConnectedAccountId($userDetail);
                if ($artistAccount) {
                    return $artistAccount;
                }
            }

            return $this->resolveStudioConnectedAccountId($userDetail);
        }

        return null;
    }

    private function isStripeAccountPayoutReady(?string $accountId): bool
    {
        if ($accountId === null || $accountId === '') {
            return false;
        }

        if (! $this->stripeConnect->isConfigured()) {
            return false;
        }

        try {
            return $this->stripeConnect->isPayoutReady($accountId);
        } catch (\Throwable $e) {
            Log::warning('Unable to verify Stripe payout readiness', [
                'stripe_account_id' => $accountId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function recordFailedPayout(
        Booking $booking,
        string $connectedAccountId,
        float $amount,
        string $currency,
        string $reason,
    ): void {
        ArtistPayout::query()->updateOrCreate(
            ['booking_id' => $booking->id],
            [
                'amount' => $amount,
                'stripe_account_id' => $connectedAccountId,
                'currency' => $currency,
                'status' => ArtistPayout::STATUS_FAILED,
                'failure_reason' => $reason,
            ],
        );
    }
}
