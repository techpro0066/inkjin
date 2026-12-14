<?php

namespace App\Services;

use App\Models\ArtistPayout;
use App\Models\BalanceCollection;
use App\Models\Booking;
use App\Support\StripeFundsStatus;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;

class BookingStripeFundsService
{
    public function __construct(
        private readonly StripeConnectService $stripeConnect,
    ) {}

    public function gateAppliesToBooking(Booking $booking): bool
    {
        $enabledAt = $this->gateEnabledAt();
        if ($enabledAt === null) {
            return false;
        }

        $createdAt = $booking->created_at;
        if ($createdAt === null) {
            return false;
        }

        return $createdAt->greaterThanOrEqualTo($enabledAt);
    }

    public function syncBooking(Booking $booking): void
    {
        $booking->loadMissing('balanceCollections');

        $this->syncBookingDeposit($booking);

        foreach ($booking->balanceCollections as $collection) {
            $this->syncBalanceCollection($collection);
        }

        $this->recomputeBookingSummary($booking);
    }

    public function syncBookingDeposit(Booking $booking): void
    {
        $payload = $this->resolveSettlementForBookingDeposit($booking);
        if ($payload === null) {
            return;
        }

        $booking->forceFill($payload)->saveQuietly();
    }

    public function syncBalanceCollection(BalanceCollection $collection): void
    {
        $payload = $this->resolveSettlementForCollection($collection);
        if ($payload === null) {
            return;
        }

        $collection->forceFill($payload)->saveQuietly();
    }

    public function bookingPayoutFundsReady(Booking $booking): bool
    {
        if (! $this->gateAppliesToBooking($booking)) {
            return true;
        }

        $booking->loadMissing('balanceCollections');

        $summary = (string) ($booking->payout_funds_summary ?? StripeFundsStatus::SUMMARY_NONE);
        if (in_array($summary, [StripeFundsStatus::SUMMARY_INCOMING, StripeFundsStatus::SUMMARY_PARTIAL], true)) {
            return false;
        }

        if ($summary === StripeFundsStatus::SUMMARY_NOT_APPLICABLE) {
            return true;
        }

        $legs = $this->paidStripeLegStatuses($booking);
        if ($legs === []) {
            if ($this->isPaidStripeDeposit($booking)) {
                return (string) ($booking->stripe_funds_status ?? StripeFundsStatus::UNKNOWN) === StripeFundsStatus::AVAILABLE;
            }

            return true;
        }

        $hasStripeLeg = false;
        foreach ($legs as $status) {
            if ($status === StripeFundsStatus::NOT_APPLICABLE) {
                continue;
            }
            $hasStripeLeg = true;
            if ($status !== StripeFundsStatus::AVAILABLE) {
                return false;
            }
        }

        return $hasStripeLeg;
    }

    /**
     * Live Stripe API check: each paid deposit/collection must be balance-status "available".
     */
    public function allPaidStripeLegsAvailableOnStripe(Booking $booking): bool
    {
        $booking->loadMissing('balanceCollections');

        if ($this->isPaidStripeDeposit($booking)) {
            $deposit = $this->stripeConnect->resolvePaymentIntentSettlement(
                $booking->payment_intent_id,
                $booking->stripe_charge_id,
            );
            if ($deposit === null || ($deposit['funds_status'] ?? '') !== StripeFundsStatus::AVAILABLE) {
                return false;
            }
        }

        foreach ($booking->balanceCollections as $collection) {
            if (! $this->isPaidStripeCollection($collection)) {
                continue;
            }

            $leg = $this->stripeConnect->resolvePaymentIntentSettlement(
                $collection->payment_intent_id,
                $collection->stripe_charge_id,
            );
            if ($leg === null || ($leg['funds_status'] ?? '') !== StripeFundsStatus::AVAILABLE) {
                return false;
            }
        }

        return true;
    }

    public function hasPaidStripeLegs(Booking $booking): bool
    {
        $booking->loadMissing('balanceCollections');

        if ($this->isPaidStripeDeposit($booking)) {
            return true;
        }

        foreach ($booking->balanceCollections as $collection) {
            if ($this->isPaidStripeCollection($collection)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sync from Stripe and block transfer when gated funds are not yet available.
     */
    public function canProceedWithTransfer(Booking $booking): bool
    {
        if (! $this->gateAppliesToBooking($booking)) {
            return true;
        }

        if ($this->allPaidStripeLegsAvailableOnStripe($booking)) {
            $this->syncBooking($booking);
            $booking->refresh();
            $booking->loadMissing('balanceCollections');

            return true;
        }

        $this->syncBooking($booking);
        $booking->refresh();
        $booking->loadMissing('balanceCollections');

        Log::info('Stripe payout transfer blocked — deposit/collection still incoming on Stripe', [
            'booking_id' => $booking->id,
            'payout_funds_summary' => $booking->payout_funds_summary,
            'stripe_funds_status' => $booking->stripe_funds_status,
            'leg_statuses' => $this->paidStripeLegStatuses($booking),
            'gate_enabled_at' => config('inkjin.stripe_payout_funds_gate_enabled_at'),
        ]);

        $this->recordPayoutFundsSnapshot($booking, 'stripe_funds_incoming');

        return false;
    }

    public function isChargeFundsAvailable(Booking $booking, string $chargeId): bool
    {
        $chargeId = trim($chargeId);
        if ($chargeId === '') {
            return false;
        }

        if (! $this->gateAppliesToBooking($booking)) {
            return true;
        }

        $booking->loadMissing('balanceCollections');

        if (trim((string) ($booking->stripe_charge_id ?? '')) === $chargeId) {
            $live = $this->stripeConnect->resolvePaymentIntentSettlement(
                $booking->payment_intent_id,
                $chargeId,
            );

            return $live !== null && ($live['funds_status'] ?? '') === StripeFundsStatus::AVAILABLE;
        }

        foreach ($booking->balanceCollections as $collection) {
            if (trim((string) ($collection->stripe_charge_id ?? '')) !== $chargeId) {
                continue;
            }

            $live = $this->stripeConnect->resolvePaymentIntentSettlement(
                $collection->payment_intent_id,
                $chargeId,
            );

            return $live !== null && ($live['funds_status'] ?? '') === StripeFundsStatus::AVAILABLE;
        }

        return false;
    }

    public function earliestFundsAvailableAt(Booking $booking): ?Carbon
    {
        $booking->loadMissing('balanceCollections');
        $dates = [];

        if ($this->isPaidStripeDeposit($booking) && $booking->stripe_funds_available_at) {
            $dates[] = $booking->stripe_funds_available_at->copy();
        }

        foreach ($booking->balanceCollections as $collection) {
            if (! $this->isPaidStripeCollection($collection)) {
                continue;
            }
            if ($collection->stripe_funds_available_at) {
                $dates[] = $collection->stripe_funds_available_at->copy();
            }
        }

        if ($dates === []) {
            return null;
        }

        return collect($dates)->sort()->last();
    }

    public function recordPayoutFundsSnapshot(Booking $booking, ?string $blockedReason = null): void
    {
        $payout = $booking->artistPayout;
        $payload = [
            'funds_status_at_attempt' => (string) ($booking->payout_funds_summary ?? StripeFundsStatus::SUMMARY_NONE),
            'funds_blocked_reason' => $blockedReason,
        ];

        if ($payout) {
            $payout->update($payload);

            return;
        }

        ArtistPayout::query()->create([
            'booking_id' => $booking->id,
            'amount' => 0,
            'currency' => strtoupper((string) ($booking->currency ?: 'EUR')),
            'status' => ArtistPayout::STATUS_PENDING,
            ...$payload,
        ]);
    }

    public function recomputeBookingSummary(Booking $booking): void
    {
        $booking->loadMissing('balanceCollections');
        $summary = StripeFundsStatus::summarizeBookingLegs($this->paidStripeLegStatuses($booking));

        if (
            $summary === StripeFundsStatus::SUMMARY_NONE
            && $this->bookingUsesStripe($booking)
            && strtolower((string) ($booking->payment_status ?? '')) === 'paid'
        ) {
            $depositStatus = (string) ($booking->stripe_funds_status ?? StripeFundsStatus::UNKNOWN);
            if ($depositStatus === StripeFundsStatus::NOT_APPLICABLE) {
                $summary = StripeFundsStatus::SUMMARY_NOT_APPLICABLE;
            } elseif ($depositStatus === StripeFundsStatus::AVAILABLE) {
                $summary = StripeFundsStatus::SUMMARY_AVAILABLE;
            } elseif ($depositStatus === StripeFundsStatus::INCOMING || $depositStatus === StripeFundsStatus::UNKNOWN) {
                $summary = StripeFundsStatus::SUMMARY_INCOMING;
            }
        }

        if ((string) ($booking->payout_funds_summary ?? '') !== $summary) {
            $booking->forceFill(['payout_funds_summary' => $summary])->saveQuietly();
            $booking->payout_funds_summary = $summary;
        }
    }

    /**
     * @return list<string>
     */
    public function paidStripeLegStatuses(Booking $booking): array
    {
        $statuses = [];

        if ($this->isPaidStripeDeposit($booking)) {
            $statuses[] = (string) ($booking->stripe_funds_status ?? StripeFundsStatus::UNKNOWN);
        }

        foreach ($booking->balanceCollections as $collection) {
            if (! $this->isPaidStripeCollection($collection)) {
                continue;
            }
            $statuses[] = (string) ($collection->stripe_funds_status ?? StripeFundsStatus::UNKNOWN);
        }

        return $statuses;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveSettlementForBookingDeposit(Booking $booking): ?array
    {
        if (! $this->bookingUsesStripe($booking)) {
            if ((string) ($booking->stripe_funds_status ?? '') !== StripeFundsStatus::NOT_APPLICABLE) {
                return $this->notApplicablePayload();
            }

            return null;
        }

        if (strtolower((string) ($booking->payment_status ?? '')) !== 'paid') {
            return null;
        }

        return $this->resolveSettlementPayload($booking->payment_intent_id, $booking->stripe_charge_id);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveSettlementForCollection(BalanceCollection $collection): ?array
    {
        if (! $this->isPaidStripeCollection($collection)) {
            if ($collection->isPaid() && ! $this->collectionUsesStripe($collection)) {
                if ((string) ($collection->stripe_funds_status ?? '') !== StripeFundsStatus::NOT_APPLICABLE) {
                    return $this->notApplicablePayload();
                }
            }

            return null;
        }

        return $this->resolveSettlementPayload($collection->payment_intent_id, $collection->stripe_charge_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function resolveSettlementPayload(?string $paymentIntentId, ?string $existingChargeId): array
    {
        $settlement = $this->stripeConnect->resolvePaymentIntentSettlement($paymentIntentId, $existingChargeId);

        if ($settlement === null) {
            return [
                'stripe_charge_id' => $existingChargeId,
                'stripe_funds_status' => StripeFundsStatus::UNKNOWN,
                'stripe_funds_available_at' => null,
                'stripe_settlement_synced_at' => now(),
            ];
        }

        return [
            'stripe_charge_id' => $settlement['charge_id'] ?? $existingChargeId,
            'stripe_funds_status' => $settlement['funds_status'],
            'stripe_funds_available_at' => $settlement['available_at'] ?? null,
            'stripe_settlement_synced_at' => now(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function notApplicablePayload(): array
    {
        return [
            'stripe_charge_id' => null,
            'stripe_funds_status' => StripeFundsStatus::NOT_APPLICABLE,
            'stripe_funds_available_at' => null,
            'stripe_settlement_synced_at' => now(),
        ];
    }

    private function gateEnabledAt(): ?Carbon
    {
        $raw = config('inkjin.stripe_payout_funds_gate_enabled_at');
        if ($raw === null || trim((string) $raw) === '') {
            return null;
        }

        try {
            return Carbon::parse((string) $raw)->utc();
        } catch (\Throwable $e) {
            Log::warning('Invalid stripe_payout_funds_gate_enabled_at config', [
                'value' => $raw,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    private function bookingUsesStripe(Booking $booking): bool
    {
        return ($booking->payment_provider ?? 'stripe') === 'stripe';
    }

    private function collectionUsesStripe(BalanceCollection $collection): bool
    {
        return ($collection->payment_provider ?? 'stripe') === 'stripe';
    }

    private function isPaidStripeDeposit(Booking $booking): bool
    {
        return $this->bookingUsesStripe($booking)
            && strtolower((string) ($booking->payment_status ?? '')) === 'paid';
    }

    private function isPaidStripeCollection(BalanceCollection $collection): bool
    {
        if (! $collection->isPaid() || $collection->collection_type !== BalanceCollection::TYPE_PAYMENT_LINK) {
            return false;
        }

        return $this->collectionUsesStripe($collection)
            && trim((string) ($collection->payment_intent_id ?? '')) !== '';
    }
}