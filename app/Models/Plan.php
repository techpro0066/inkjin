<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Plan extends Model
{
    protected $fillable = [
        'slug',
        'stripe_product_id',
        'name',
        'status',
        'audience',
        'visibility',
        'badge',
        'prices',
        'commission_rate',
        'client_booking_fee',
        'included_artist_count',
        'extra_artist_monthly_price',
        'trial_days',
        'trial_fallback_plan',
        'signup_cutoff_date',
        'cutoff_replacement_plan',
        'layout',
        'tagline',
        'price_note',
        'list_title',
        'included_items',
        'button_label',
        'button_note',
        'terms_intro',
        'terms',
        'terms_note',
        'trial_button_label',
        'features',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'prices' => 'array',
            'client_booking_fee' => 'boolean',
            'included_artist_count' => 'integer',
            'extra_artist_monthly_price' => 'decimal:2',
            'trial_days' => 'integer',
            'signup_cutoff_date' => 'date:Y-m-d',
            'included_items' => 'array',
            'terms' => 'array',
            'features' => 'array',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    /**
     * Plans an account can see on its Plan tab: live (On), shown on the tab (Public), for its audience.
     */
    public function scopeCatalogFor(\Illuminate\Database\Eloquent\Builder $query, string $audience): \Illuminate\Database\Eloquent\Builder
    {
        return $query
            ->where('audience', $audience)
            ->where('status', 'On')
            ->where('visibility', 'Public')
            ->orderBy('sort_order')
            ->orderBy('id');
    }

    /**
     * Does the artist's plan add the Bookpay booking (service) fee? Set per plan in admin
     * ("Client booking fee": None / Yes). Founding (0) and no plan yet keep the fee.
     */
    public static function chargesBookingFee(mixed $planId): bool
    {
        if ($planId === null || $planId === '' || (int) $planId === 0) {
            return true;
        }

        static $cache = [];
        $id = (int) $planId;
        if (! array_key_exists($id, $cache)) {
            $plan = static::query()->find($id, ['id', 'client_booking_fee']);
            $cache[$id] = $plan ? (bool) $plan->client_booking_fee : true;
        }

        return $cache[$id];
    }

    /** Base (EUR) monthly price is zero. */
    public function isZeroFee(): bool
    {
        $prices = is_array($this->prices) ? $this->prices : [];

        return (float) ($prices['EUR'] ?? 0) <= 0;
    }

    /**
     * The live €0/month plan for an audience, in admin order. Used when a trial ends and
     * there is no previous plan to return to.
     */
    public static function zeroFeePlanFor(string $audience): ?self
    {
        return static::query()
            ->where('audience', $audience)
            ->where('status', 'On')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->first(fn (self $plan): bool => $plan->isZeroFee());
    }

    /**
     * Monthly price in the given currency; falls back to the EUR base price when no override is set.
     *
     * @return array{amount: float, currency: string}
     */
    public function monthlyPriceFor(?string $currency): array
    {
        $prices = is_array($this->prices) ? $this->prices : [];
        $code = \App\Support\MoneyCurrency::code($currency);

        if (array_key_exists($code, $prices) && is_numeric($prices[$code])) {
            return ['amount' => (float) $prices[$code], 'currency' => $code];
        }

        return ['amount' => (float) ($prices['EUR'] ?? 0), 'currency' => 'EUR'];
    }

    /** Annual billing costs 12 × monthly less 30% (same rule as the admin editor). */
    public const ANNUAL_FACTOR = 0.7;

    /**
     * What one billing period costs: the monthly price, or the yearly total for annual billing.
     * This is the amount Stripe charges, so the Plan tab labels use it too.
     *
     * @return array{amount: float, currency: string}
     */
    public function billingAmount(?string $currency, string $period = 'monthly'): array
    {
        $price = $this->monthlyPriceFor($currency);
        $amount = $period === 'annual' ? $price['amount'] * 12 * self::ANNUAL_FACTOR : $price['amount'];

        return [
            'amount' => \App\Support\MoneyCurrency::round($amount, $price['currency']),
            'currency' => $price['currency'],
        ];
    }

    /**
     * Display data for the account Plan tab (cards + comparison table). Display only.
     *
     * @return array<string, mixed>
     */
    public function toCatalogArray(?string $currency): array
    {
        $price = $this->monthlyPriceFor($currency);
        $monthly = $price['amount'];
        $code = $price['currency'];
        // Same rule as the admin editor: yearly is 30% less than 12 × monthly.
        $yearlyTotal = $this->billingAmount($currency, 'annual')['amount'];
        $yearlyPerMonth = round($monthly * self::ANNUAL_FACTOR, 2);
        $format = fn (float $amount): string => \App\Support\MoneyCurrency::format($amount, $code, true);

        $commission = rtrim(rtrim(number_format((float) $this->commission_rate, 2, '.', ''), '0'), '.');
        $trialDays = (int) $this->trial_days;

        return [
            'id' => $this->id,
            'name' => $this->name,
            'badge' => $this->badge,
            'layout' => $this->layout,
            'tagline' => $this->tagline,
            'is_free' => $monthly <= 0,
            'monthly_label' => $format($monthly),
            'yearly_per_month_label' => $format($yearlyPerMonth),
            'yearly_total_label' => $format($yearlyTotal),
            'price_note' => $this->price_note,
            'commission' => $commission,
            'client_booking_fee' => (bool) $this->client_booking_fee,
            'trial_days' => $trialDays,
            'list_title' => $this->list_title ?: 'Includes',
            'included_items' => array_values(array_filter($this->included_items ?? [], fn ($item) => trim((string) $item) !== '')),
            'button_label' => $trialDays > 0 ? "Start {$trialDays}-day free trial" : ($this->button_label ?: 'Choose plan'),
            'button_note' => $this->button_note,
            'terms_intro' => $this->terms_intro,
            'terms' => $this->terms ?? [],
            'terms_note' => $this->terms_note,
            'features' => $this->features ?? [],
            // Studio plans: artists included in the price, and the monthly price of each extra artist.
            'included_artists' => $this->included_artist_count !== null ? (int) $this->included_artist_count : null,
            'extra_artist_label' => $this->extra_artist_monthly_price !== null && (float) $this->extra_artist_monthly_price > 0
                ? $format((float) $this->extra_artist_monthly_price)
                : null,
        ];
    }

    public function toEditorArray(): array
    {
        $terms = array_map(
            static fn (array $term): string => trim((string) ($term['label'] ?? '')).' | '.trim((string) ($term['value'] ?? '')),
            $this->terms ?? []
        );

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $this->name,
            'status' => $this->status,
            'audience' => $this->audience,
            'visibility' => $this->visibility,
            'badge' => $this->badge ?? '',
            'prices' => $this->prices ?? ['EUR' => 0],
            'commission' => (float) $this->commission_rate,
            'bookingFee' => $this->client_booking_fee ? '1' : '0',
            'includedArtists' => $this->included_artist_count,
            'extraArtist' => $this->extra_artist_monthly_price === null ? null : (float) $this->extra_artist_monthly_price,
            'trialDays' => $this->trial_days,
            'trialFallback' => $this->trial_fallback_plan ?? '',
            'cutoffDate' => $this->signup_cutoff_date?->format('Y-m-d') ?? '',
            'afterCutoff' => $this->cutoff_replacement_plan ?? '',
            'layout' => $this->layout,
            'tagline' => $this->tagline ?? '',
            'priceNote' => $this->price_note ?? '',
            'listTitle' => $this->list_title ?? '',
            'includedItems' => implode("\n", $this->included_items ?? []),
            'buttonLabel' => $this->button_label ?? '',
            'buttonNote' => $this->button_note ?? '',
            'termsIntro' => $this->terms_intro ?? '',
            'termsList' => implode("\n", $terms),
            'termsNote' => $this->terms_note ?? '',
            'trialButton' => $this->trial_button_label ?? '',
            'stripeProductId' => $this->stripe_product_id ?? '',
            'features' => $this->features ?? [],
            'count' => 0,
        ];
    }
}
