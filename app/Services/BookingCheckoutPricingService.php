<?php

namespace App\Services;

use App\Models\GuestSpot;
use App\Models\Plan;
use App\Models\Studio;
use App\Models\User;
use App\Models\UserDetail;
use App\Models\UserStudio;
use App\Models\PlatformFee;
use App\Support\EuVat;
use App\Support\MoneyCurrency;

class BookingCheckoutPricingService
{
    public function __construct(
        private readonly ?ArtistReferralFeeWaiverService $referralFeeWaiver = null,
    ) {}

    private function waiverService(): ArtistReferralFeeWaiverService
    {
        return $this->referralFeeWaiver ?? app(ArtistReferralFeeWaiverService::class);
    }

    /**
     * The Bookpay fee terms for this artist right now, from their plan:
     *  flat       = the Booking fee rates amount (Founding, or no plan yet)
     *  commission = the plan's commission % of the total booking price, charged with the deposit
     *               (plan with "Client booking fee: Yes")
     *  none       = nothing (plan with "Client booking fee: None", or 0% commission)
     * payer = the artist's choice (client / artist / split), "none" when there's no fee.
     *
     * @return array{model: string, rate: float|null, flat: float|null, payer: string, plan_id: int|null, plan_name: string|null}
     */
    public function feeTerms(UserDetail $userDetail, ?int $studioId = null): array
    {
        $currency = MoneyCurrency::code($userDetail->currency);
        // The booking is at a Bookpay studio the artist works at (member or guest spot) and that
        // studio has a plan: the studio's plan sets the fee. Otherwise the artist's own plan does.
        $studioDetail = $this->studioPlanDetail((int) $userDetail->user_id, $studioId);
        $planId = $studioDetail ? $studioDetail->plan_id : $userDetail->plan_id;
        $plan = ($planId !== null && (int) $planId > 0) ? Plan::query()->find((int) $planId) : null;
        $planName = $plan?->name ?? ($planId !== null && (int) $planId === 0 ? 'Founding' : null);
        $rate = (float) ($plan?->commission_rate ?? 0);

        if (! $plan) {
            $model = 'flat';            // Founding / no plan yet: the Booking fee rates amount
        } elseif ($plan->client_booking_fee && $rate > 0) {
            $model = 'commission';      // "Client booking fee: Yes": the plan's commission %
        } else {
            $model = 'none';            // "Client booking fee: None", or 0%
        }

        $payer = (string) ($userDetail->booking_fee_type ?: 'client');
        if (! in_array($payer, ['client', 'artist', 'split'], true)) {
            $payer = 'client';
        }

        return [
            'model' => $model,
            'rate' => $model === 'commission' ? round($rate, 2) : null,
            'flat' => $model === 'flat' ? MoneyCurrency::round(PlatformFee::amountForCurrency($currency), $currency) : null,
            'payer' => $model === 'none' ? 'none' : $payer,
            'plan_id' => $planId !== null ? (int) $planId : null,
            'plan_name' => $planName,
            'source' => $studioDetail ? 'studio' : 'artist',
        ];
    }

    /**
     * The studio owner's details when the studio's plan sets this booking's fee: the studio is on
     * Bookpay, the artist is an active member there or has a guest spot there, and the studio has
     * chosen a plan (Founding counts). NULL = use the artist's plan.
     */
    public function studioPlanDetail(int $artistUserId, ?int $studioId): ?UserDetail
    {
        if (! $studioId || $studioId <= 0 || $artistUserId <= 0) {
            return null;
        }

        $studio = Studio::query()->find($studioId, ['id', 'user_id']);
        $owner = $studio?->user_id ? User::query()->whereKey($studio->user_id)->where('role', 'studio')->first(['id']) : null;
        if (! $owner || (int) $owner->id === $artistUserId || ! $this->worksAtStudio($artistUserId, (int) $studio->id)) {
            return null;
        }

        $ownerDetail = UserDetail::query()->where('user_id', $owner->id)->first();

        return $ownerDetail && $ownerDetail->plan_id !== null ? $ownerDetail : null;
    }

    private function worksAtStudio(int $artistUserId, int $studioId): bool
    {
        if (UserStudio::tableReady() && UserStudio::query()
            ->where('user_id', $artistUserId)
            ->where('studio_id', $studioId)
            ->where('status', UserStudio::STATUS_ACTIVE)
            ->exists()) {
            return true;
        }

        return GuestSpot::query()
            ->where('user_id', $artistUserId)
            ->where('studio_id', $studioId)
            ->where('status', '!=', 'completed')
            ->exists();
    }

    /**
     * @param  float|null  $baseAmount  total booking price; a commission is a % of it
     * @param  array|null  $terms  fee terms to use (a booking's saved terms); default = the artist's current ones
     * @return array{base_fee: float, fee_type: string, client_fee: float, artist_fee: float, model: string, rate: float|null, plan_id: int|null, plan_name: string|null, referral_fee_waived?: bool}
     */
    public function resolveBookingFee(UserDetail $userDetail, ?float $baseAmount = null, ?array $terms = null, ?int $studioId = null): array
    {
        $bookingFee = $this->resolveBookingFeeWithoutReferralWaiver($userDetail, $baseAmount, $terms, $studioId);

        // No fee: nothing to waive, so the referral waiver is kept for later. Saved terms are never re-waived.
        if ($terms === null && $bookingFee['base_fee'] > 0 && $this->waiverService()->eligible($userDetail)) {
            return $this->waiverService()->waiveBookingFee($bookingFee);
        }

        return $bookingFee;
    }

    /**
     * @return array{base_fee: float, fee_type: string, client_fee: float, artist_fee: float, model: string, rate: float|null, plan_id: int|null, plan_name: string|null}
     */
    public function resolveBookingFeeWithoutReferralWaiver(UserDetail $userDetail, ?float $baseAmount = null, ?array $terms = null, ?int $studioId = null): array
    {
        $currency = MoneyCurrency::code($userDetail->currency);
        $terms ??= $this->feeTerms($userDetail, $studioId);

        $total = match ($terms['model']) {
            'flat' => (float) ($terms['flat'] ?? 0),
            'commission' => max(0, (float) ($baseAmount ?? 0)) * (float) ($terms['rate'] ?? 0) / 100,
            default => 0.0,
        };
        $total = MoneyCurrency::round($total, $currency);

        $payer = $total > 0 ? (string) $terms['payer'] : 'none';
        $clientFee = match ($payer) {
            'client' => $total,
            'split' => $total / 2,
            default => 0.0,
        };
        $clientFee = MoneyCurrency::round($clientFee, $currency);
        $artistFee = MoneyCurrency::round(max(0, $total - $clientFee), $currency);

        return [
            'fee_base_amount' => $baseAmount !== null ? MoneyCurrency::round(max(0, $baseAmount), $currency) : null,
            'base_fee' => $total,
            // Old callers read fee_type: the payer, or "none" when there's no fee.
            'fee_type' => $terms['model'] === 'none' ? 'none' : (string) $terms['payer'],
            'client_fee' => round($clientFee, 2),
            'artist_fee' => round($artistFee, 2),
            'model' => (string) $terms['model'],
            'rate' => $terms['rate'] ?? null,
            'plan_id' => $terms['plan_id'] ?? null,
            'plan_name' => $terms['plan_name'] ?? null,
            'source' => (string) ($terms['source'] ?? 'artist'),
        ];
    }

    /**
     * Booking columns that freeze the fee terms used for this payment (see Booking::feeTerms()).
     *
     * @return array<string, mixed>
     */
    public function feeSnapshot(array $bookingFee): array
    {
        return [
            'fee_plan_id' => $bookingFee['plan_id'] ?? null,
            'fee_plan_name' => $bookingFee['plan_name'] ?? null,
            'fee_model' => (string) ($bookingFee['model'] ?? 'none'),
            'fee_rate' => $bookingFee['rate'] ?? null,
            'fee_base' => ($bookingFee['model'] ?? null) === 'commission' ? ($bookingFee['fee_base_amount'] ?? null) : null,
            'fee_total' => (float) ($bookingFee['base_fee'] ?? 0),
            'fee_payer' => (string) ($bookingFee['fee_type'] ?? 'none'),
            'fee_artist_amount' => (float) ($bookingFee['artist_fee'] ?? 0),
            'fee_waived' => ! empty($bookingFee['referral_fee_waived']),
            'fee_source' => (string) ($bookingFee['source'] ?? 'artist'),
        ];
    }

    /**
     * @return array{deposit: float, type: string, amount: float, label: string}
     */
    public function resolveDepositForTattoo(UserDetail $userDetail, float $tattooMinPrice): array
    {
        $type = (string) ($userDetail->minimum_deposit_type ?: 'percentage');
        $amount = (float) ($userDetail->minimum_deposit_amount ?? 30);

        if ($type === 'amount') {
            $deposit = min($tattooMinPrice, max(0, $amount));
            $label = 'fixed';
        } else {
            $type = 'percentage';
            $amount = max(0, $amount);
            $deposit = $tattooMinPrice * ($amount / 100);
            $label = rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.').'%';
        }

        return [
            'deposit' => MoneyCurrency::round($deposit, $userDetail->currency),
            'type' => $type,
            'amount' => $amount,
            'label' => $label,
        ];
    }

    /**
     * @return array{
     *     deposit: float,
     *     platform_fee: float,
     *     subtotal: float,
     *     tax_amount: float,
     *     tax_rate: float|null,
     *     tax_country: string|null,
     *     tax_label: string|null,
     *     total_due: float,
     *     deposit_meta: array,
     *     booking_fee: array
     * }
     */
    public function checkoutTotals(UserDetail $userDetail, float $tattooMinPrice, ?string $clientPhone = null, ?int $studioId = null): array
    {
        $depositMeta = $this->resolveDepositForTattoo($userDetail, $tattooMinPrice);
        // Deposit is paid now; the commission is a % of the whole booking price.
        $priced = $this->totalsForAmount($userDetail, (float) $depositMeta['deposit'], $clientPhone, null, $tattooMinPrice, $studioId);
        $priced['deposit'] = $priced['base_amount'];
        $priced['deposit_meta'] = $depositMeta;

        return $priced;
    }

    /**
     * Booking fee + VAT on a fixed amount (deposit, payment-link charge, etc.).
     *
     * @return array{
     *     base_amount: float,
     *     deposit: float,
     *     platform_fee: float,
     *     subtotal: float,
     *     tax_amount: float,
     *     tax_rate: float|null,
     *     tax_country: string|null,
     *     tax_label: string|null,
     *     total_due: float,
     *     booking_fee: array,
     *     fee_snapshot: array
     * }
     */
    public function totalsForAmount(UserDetail $userDetail, float $baseAmount, ?string $clientPhone = null, ?array $terms = null, ?float $feeBase = null, ?int $studioId = null): array
    {
        $baseAmount = MoneyCurrency::round(max(0, $baseAmount), $userDetail->currency);
        // $baseAmount = what's paid now; $feeBase = the total booking price a commission is taken from.
        $bookingFee = $this->resolveBookingFee($userDetail, $feeBase ?? $baseAmount, $terms, $studioId);
        $platformFee = (float) $bookingFee['client_fee'];
        $subtotal = MoneyCurrency::round($baseAmount + $platformFee, $userDetail->currency);

        $vat = EuVat::taxOnBookingFee($platformFee, $clientPhone);
        $taxAmount = MoneyCurrency::round((float) $vat['tax_amount'], $userDetail->currency);
        $totalDue = MoneyCurrency::round($subtotal + $taxAmount, $userDetail->currency);

        return [
            'base_amount' => $baseAmount,
            'deposit' => $baseAmount,
            'platform_fee' => $platformFee,
            'subtotal' => $subtotal,
            'tax_amount' => $taxAmount,
            'tax_rate' => $vat['is_eu'] ? (float) $vat['rate'] : null,
            'tax_country' => $vat['country_code'],
            'tax_label' => $vat['label'],
            'total_due' => $totalDue,
            'booking_fee' => $bookingFee,
            // Merge into Booking::create() so the booking keeps these fee terms.
            'fee_snapshot' => $this->feeSnapshot($bookingFee),
        ];
    }
}
