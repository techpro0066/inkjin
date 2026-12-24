<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use App\Models\ArtistDesign;
use App\Support\MoneyCurrency;

class Booking extends Model
{
    protected $fillable = [
        'user_id',
        'artist_user_id',
        'studio_id',
        'guest_spot_id',
        'tattoo_id',
        'booking_type',
        'custom_tattoo_details',
        'booking_date',
        'start_time_utc',
        'end_time_utc',
        'timezone',
        'has_consultation',
        'consultation_date',
        'consultation_start_time_utc',
        'consultation_end_time_utc',
        'consultation_completed',
        'status',
        'cancelled_by',
        'cancelled_at',
        'cancellation_reason',
        'cancellation_deadline',
        'cancellation_window_hours',
        'payment_intent_id',
        'stripe_charge_id',
        'stripe_funds_status',
        'stripe_funds_available_at',
        'stripe_settlement_synced_at',
        'payout_funds_summary',
        'payment_status',
        'deposit_amount',
        'full_amount_paid',
        'platform_fee',
        'fee_plan_id',
        'fee_plan_name',
        'fee_model',
        'fee_rate',
        'fee_base',
        'fee_total',
        'fee_payer',
        'fee_artist_amount',
        'fee_waived',
        'fee_source',
        'processing_fee',
        'tax_amount',
        'tax_rate',
        'tax_country',
        'tax_label',
        'total_amount_paid',
        'currency',
        'deposit_released',
        'deposit_released_at',
        'remaining_amount_released',
        'remaining_amount_released_at',
        'completion_code',
        'completion_code_entered_at',
        'refund_amount',
        'refund_intent_id',
        'refunded_at',
        'refund_reason',
        'refund_status',
        'deposit_forfeited',
        'platform_fee_refunded',
        'cancellation_initiated_at',
        'cancellation_type',
        'questions_answers',
        'notes',
        'completed_at',
        'completion_notes',
        'actual_duration_minutes',
        'no_show_marked_at',
        'action_history',
        'reminder_sent_at',
        'reminder_72h_sent_at',
        'reminder_24h_sent_at',
        'cancellation_window_reminder_sent_at',
        'aftercare_sent_at',
        'google_calendar_event_id',
        'google_meet_link',
        'consultation_timing_type',
        'consultation_booking_id',
        'rescheduled_from_booking_id',
        'rescheduled_by',
        'rescheduled_at',
        'reschedule_reason',
        'reschedule_count',
        'reschedule_limit',
        'reschedule_status',
        'reschedule_requested_by',
        'pay_artist',
        'payment_provider',
        'payout_payment_type',
        'payout_artist_percent',
        'viva_order_code',
        'viva_transaction_id',
    ];

    protected $casts = [
        'booking_date' => 'date',
        'consultation_date' => 'date',
        'cancelled_at' => 'datetime',
        'cancellation_initiated_at' => 'datetime',
        'cancellation_deadline' => 'datetime',
        'stripe_funds_available_at' => 'datetime',
        'stripe_settlement_synced_at' => 'datetime',
        'deposit_released_at' => 'datetime',
        'remaining_amount_released_at' => 'datetime',
        'completion_code_entered_at' => 'datetime',
        'refunded_at' => 'datetime',
        'completed_at' => 'datetime',
        'no_show_marked_at' => 'datetime',
        'reminder_sent_at' => 'datetime',
        'reminder_72h_sent_at' => 'datetime',
        'reminder_24h_sent_at' => 'datetime',
        'cancellation_window_reminder_sent_at' => 'datetime',
        'aftercare_sent_at' => 'datetime',
        'rescheduled_at' => 'datetime',
        'deposit_amount' => 'decimal:2',
        'platform_fee' => 'decimal:2',
        'fee_plan_id' => 'integer',
        'fee_rate' => 'decimal:2',
        'fee_base' => 'decimal:2',
        'fee_total' => 'decimal:2',
        'fee_artist_amount' => 'decimal:2',
        'fee_waived' => 'boolean',
        'processing_fee' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'total_amount_paid' => 'decimal:2',
        'refund_amount' => 'decimal:2',
        'deposit_forfeited' => 'decimal:2',
        'full_amount_paid' => 'boolean',
        'has_consultation' => 'boolean',
        'consultation_completed' => 'boolean',
        'deposit_released' => 'boolean',
        'pay_artist' => 'boolean',
        'remaining_amount_released' => 'boolean',
        'platform_fee_refunded' => 'boolean',
        'payout_artist_percent' => 'integer',
        'questions_answers' => 'array',
        'custom_tattoo_details' => 'array',
        'action_history' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(function (Booking $booking) {
            if ($booking->payout_payment_type !== null && $booking->payout_artist_percent !== null) {
                return;
            }

            $snapshot = app(\App\Services\ArtistPayoutService::class)
                ->payoutSnapshotForArtist((int) $booking->artist_user_id);

            if ($booking->payout_payment_type === null) {
                $booking->payout_payment_type = $snapshot['payout_payment_type'];
            }
            if ($booking->payout_artist_percent === null) {
                $booking->payout_artist_percent = $snapshot['payout_artist_percent'];
            }
        });
    }

    // Relationships
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'artist_user_id');
    }

    public function studio(): BelongsTo
    {
        return $this->belongsTo(Studio::class, 'studio_id');
    }

    public function guestSpot(): BelongsTo
    {
        return $this->belongsTo(GuestSpot::class, 'guest_spot_id');
    }

    public function isGuestSpotBooking(): bool
    {
        return (int) ($this->guest_spot_id ?? 0) > 0;
    }

    /**
     * Consume guest-spot capacity and mark details for later release on cancel.
     */
    public function consumeGuestSpotCapacity(GuestSpot $guestSpot): bool
    {
        if (! $guestSpot->tracksSpotCapacity()) {
            $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];
            $details['guest_id'] = (int) $guestSpot->id;
            $this->forceFill([
                'guest_spot_id' => $guestSpot->id,
                'custom_tattoo_details' => $details,
            ])->save();

            return true;
        }

        if (! $guestSpot->consumeRemainingSpot()) {
            return false;
        }

        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];
        $details['guest_id'] = (int) $guestSpot->id;
        $details['guest_spot_consumed'] = true;
        $this->forceFill([
            'guest_spot_id' => $guestSpot->id,
            'custom_tattoo_details' => $details,
        ])->save();

        return true;
    }

    public function tattoo(): BelongsTo
    {
        return $this->belongsTo(ArtistDesign::class, 'tattoo_id')
            ->withoutGlobalScope(\App\Models\Scopes\NotDeletedScope::class);
    }

    public function cancelledBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function artistPayout(): HasOne
    {
        return $this->hasOne(ArtistPayout::class);
    }

    public function paymentLink(): HasOne
    {
        return $this->hasOne(PaymentLink::class, 'booking_id');
    }

    public function consentAnswer(): HasOne
    {
        return $this->hasOne(ConsentAnswer::class, 'booking_id');
    }

    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    public function artistClientFeedback(): HasOne
    {
        return $this->hasOne(ArtistClientFeedback::class);
    }

    public function balanceCollections(): HasMany
    {
        return $this->hasMany(BalanceCollection::class);
    }

    public function latestBalanceCollection(): HasOne
    {
        return $this->hasOne(BalanceCollection::class)->latestOfMany();
    }

    public function sessionStartUtc(): ?\Carbon\Carbon
    {
        if (! $this->booking_date || ! $this->start_time_utc) {
            return null;
        }

        $date = $this->booking_date instanceof \Carbon\Carbon
            ? $this->booking_date->format('Y-m-d')
            : (string) $this->booking_date;
        $time = (string) $this->start_time_utc;
        if (preg_match('/^\d{1,2}:\d{2}$/', $time)) {
            $time .= ':00';
        }

        try {
            return \Carbon\Carbon::parse($date.' '.$time, 'UTC');
        } catch (\Throwable) {
            return null;
        }
    }

    public function sessionStartLocal(): ?\Carbon\Carbon
    {
        $start = $this->sessionStartUtc();
        if (! $start) {
            return null;
        }

        return $start->copy()->timezone($this->timezone ?: 'UTC');
    }


    // Scopes
    public function scopeConfirmed($query)
    {
        return $query->where('status', 'confirmed');
    }

    public function scopeCancelled($query)
    {
        return $query->where('status', 'cancelled');
    }

    public function scopeUpcoming($query)
    {
        return $query->where('status', 'confirmed')
            ->where('booking_date', '>=', now()->toDateString());
    }

    public function scopeOpen($query)
    {
        return $query->whereIn('status', ['pending', 'confirmed']);
    }

    public function scopeBetweenUsers($query, int $clientId, int $artistId)
    {
        return $query->where('user_id', $clientId)
            ->where('artist_user_id', $artistId);
    }

    public static function hasOpenChatBetween(int $clientId, int $artistId): bool
    {
        return static::query()
            ->open()
            ->betweenUsers($clientId, $artistId)
            ->exists();
    }

    public static function latestOpenBetween(int $clientId, int $artistId): ?self
    {
        return static::query()
            ->open()
            ->betweenUsers($clientId, $artistId)
            ->orderByDesc('booking_date')
            ->first();
    }

    public function isOpenForChat(): bool
    {
        return in_array($this->status, ['pending', 'confirmed'], true);
    }

    /**
     * Whether the user can open this booking's chat thread (read-only when not open for sending).
     */
    public function canViewChat(): bool
    {
        if ($this->isOpenForChat()) {
            return true;
        }

        return in_array($this->status, ['completed', 'cancelled', 'no_show'], true);
    }

    public function chatLockedReason(): ?string
    {
        if ($this->isOpenForChat()) {
            return null;
        }

        return match ($this->status) {
            'completed' => 'This booking is completed. You can read past messages but cannot send new ones.',
            'cancelled' => 'This booking was cancelled. You can read past messages but cannot send new ones.',
            'no_show' => 'This booking was marked as a no-show. You can read past messages but cannot send new ones.',
            default => 'This chat is read-only. You cannot send new messages for this booking.',
        };
    }

    // Helper methods
    public function isCancelled(): bool
    {
        return $this->status === 'cancelled';
    }

    public function isConfirmed(): bool
    {
        return $this->status === 'confirmed';
    }

    public function isCustomBooking(): bool
    {
        return $this->booking_type === 'custom' || $this->tattoo_id === null;
    }

    public function isCustomRequestBooking(): bool
    {
        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];

        if (($details['custom_request_id'] ?? null) !== null) {
            return true;
        }

        if (($details['payment_link_id'] ?? null) !== null) {
            return false;
        }

        return $this->booking_type === 'custom' && $this->tattoo_id === null;
    }

    public function referenceLabel(): string
    {
        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];

        if (($details['payment_link_id'] ?? null) !== null) {
            return 'INK-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT).'-PL';
        }

        if ($this->isCustomRequestBooking()) {
            $id = (int) ($details['custom_request_id'] ?? $this->id);

            return 'INK-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT).'-CR';
        }

        return 'INK-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT).'-FL';
    }

    public function adminTypeLabel(): string
    {
        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];

        if (($details['payment_link_id'] ?? null) !== null) {
            return 'Payment link';
        }

        if ($this->isCustomRequestBooking()) {
            return 'Custom';
        }

        return 'Flash';
    }

    public function adminTypeKey(): string
    {
        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];

        if (($details['payment_link_id'] ?? null) !== null) {
            return 'payment_link';
        }

        if ($this->isCustomRequestBooking()) {
            return 'custom';
        }

        return 'flash';
    }

    public function displayTitle(): string
    {
        if ($this->tattoo) {
            return (string) $this->tattoo->title;
        }

        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];
        if (($details['payment_link_id'] ?? null) !== null) {
            $title = trim((string) ($details['title'] ?? $details['reference'] ?? ''));

            return $title !== '' ? $title : 'Payment link booking';
        }

        $reference = trim((string) ($details['reference'] ?? ''));

        return $reference !== '' ? 'Custom · '.$reference : 'Custom tattoo';
    }

    public function isGuestCustomRequestBooking(): bool
    {
        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];

        return ! empty($details['is_guest']) || ! empty($details['guest_id']);
    }

    public function guestSpotId(): ?int
    {
        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];
        $id = (int) ($details['guest_id'] ?? 0);

        return $id > 0 ? $id : null;
    }

    /**
     * studios.id chosen for this booking (column, snapshot, or guest spot).
     */
    public function selectedStudioId(): ?int
    {
        $id = (int) ($this->studio_id ?? 0);
        if ($id > 0) {
            return $id;
        }

        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];
        $fromDetails = (int) ($details['studio_id'] ?? 0);
        if ($fromDetails > 0) {
            return $fromDetails;
        }

        if ($this->isGuestCustomRequestBooking() && $this->guestSpotId()) {
            $spotStudio = (int) (GuestSpot::query()->whereKey($this->guestSpotId())->value('studio_id') ?? 0);
            if ($spotStudio > 0) {
                return $spotStudio;
            }
        }

        return null;
    }

    /**
     * user_studios.id snapshot when the client picked a workplace (incl. Not-on-Bookpay).
     */
    public function selectedUserStudioLinkId(): ?int
    {
        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];
        $id = (int) ($details['user_studio_id'] ?? 0);

        return $id > 0 ? $id : null;
    }

    /**
     * Full "Where" line for emails / confirmation: "Name, street, postal, city, country".
     * Avoids concatenating compact "Name, City" with a street from a different workplace.
     */
    public function whereLabelForClient(): string
    {
        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];
        $this->loadMissing(['studio', 'artist.userDetail']);
        $detail = $this->artist?->userDetail;

        $linkId = $this->selectedUserStudioLinkId();
        if ($detail && $linkId) {
            $link = $detail->userStudioByLinkId($linkId);
            if ($link) {
                return $detail->workplaceWhereLabel($link);
            }
        }

        if ($this->isGuestCustomRequestBooking() && $this->guestSpotId()) {
            $spot = GuestSpot::query()->find($this->guestSpotId());
            $label = $spot?->studioNameWithCityCountry();
            if ($label) {
                return $label;
            }
        }

        $studioId = $this->selectedStudioId();
        if ($detail) {
            $name = trim((string) $detail->resolvedStudioName($studioId));
            if ($name === '') {
                $name = trim((string) ($this->studio?->name ?? ''));
            }
            $address = trim((string) $detail->publicStudioAddressLine($studioId));
            if ($name !== '' && $address !== '') {
                return $name.', '.$address;
            }
            if ($name !== '') {
                return $name;
            }
            if ($address !== '') {
                return $address;
            }
        }

        $studio = $this->studio;
        if ($studio) {
            $street = trim(trim((string) ($studio->street_number ?? '')).' '.trim((string) ($studio->street_name ?? '')));
            if ($street === '') {
                $street = trim((string) ($studio->address ?? ''));
            }
            $parts = array_values(array_filter([
                trim((string) ($studio->name ?? '')),
                $street,
                implode(', ', array_filter([
                    trim((string) ($studio->postal_code ?? '')),
                    trim((string) ($studio->city ?? '')),
                    trim((string) ($studio->country ?? '')),
                ])),
            ], fn (string $part) => $part !== ''));

            if ($parts !== []) {
                return implode(', ', $parts);
            }
        }

        $snapLabel = trim((string) ($details['studio_label'] ?? ''));
        $snapLines = $details['studio_location_lines'] ?? null;
        if (is_array($snapLines) && $snapLines !== []) {
            $streetParts = array_slice(array_values(array_filter($snapLines, fn ($l) => trim((string) $l) !== '')), 1);
            $nameOnly = $snapLabel !== '' ? trim((string) strtok($snapLabel, ',')) : '';
            if ($nameOnly === '' && isset($snapLines[0])) {
                $nameOnly = trim((string) strtok((string) $snapLines[0], ','));
            }
            $address = implode(', ', $streetParts);
            if ($nameOnly !== '' && $address !== '') {
                return $nameOnly.', '.$address;
            }
            if ($snapLabel !== '') {
                return $snapLabel;
            }
        }

        return $snapLabel;
    }

    /**
     * Studio label for client UIs: guest-spot studio when applicable, else booking studio / artist studio.
     * Prefer snapshot stored at booking time; fall back to live guest spot / selected studio / artist profile.
     */
    public function studioNameForClient(): string
    {
        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];
        $snap = trim((string) ($details['studio_label'] ?? ''));
        if ($snap !== '') {
            return $snap;
        }

        if ($this->isGuestCustomRequestBooking() && $this->guestSpotId()) {
            $spot = GuestSpot::query()->find($this->guestSpotId());
            $label = $spot?->studioNameWithCityCountry();
            if ($label) {
                return $label;
            }
        }

        $this->loadMissing(['studio', 'artist.userDetail']);
        $detail = $this->artist?->userDetail;
        $linkId = $this->selectedUserStudioLinkId();
        if ($detail && $linkId) {
            $link = $detail->userStudioByLinkId($linkId);
            if ($link) {
                return $detail->workplaceNameWithCityCountry($link);
            }
        }

        $studioId = $this->selectedStudioId();
        if ($studioId) {
            $fromBookingStudio = implode(', ', array_values(array_filter([
                trim((string) ($this->studio?->name ?? '')),
                trim((string) ($this->studio?->city ?? '')),
                trim((string) ($this->studio?->country ?? '')),
            ], fn (string $part) => $part !== '')));
            if ($fromBookingStudio !== '') {
                return $fromBookingStudio;
            }

            $fromDetail = trim((string) ($detail?->studioNameWithCityCountry($studioId) ?? ''));
            if ($fromDetail !== '') {
                return $fromDetail;
            }
        }

        return $detail?->studioNameWithCityCountry()
            ?: trim((string) ($detail?->studio_name ?? ''));
    }

    public function studioAddressForClient(): string
    {
        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];
        $this->loadMissing(['studio', 'artist.userDetail']);
        $detail = $this->artist?->userDetail;
        $linkId = $this->selectedUserStudioLinkId();
        if ($detail && $linkId) {
            $link = $detail->userStudioByLinkId($linkId);
            if ($link) {
                $street = trim(trim((string) ($link->street_number ?? '')).' '.trim((string) ($link->street_name ?? '')));
                if ($street === '') {
                    $street = trim((string) ($link->studio_address ?? ''));
                }
                $cityLine = implode(', ', array_filter([
                    trim((string) ($link->postal_code ?? '')),
                    trim((string) ($link->city ?? '')),
                    trim((string) ($link->country ?? '')),
                ]));

                return trim(implode(', ', array_filter([$street, $cityLine])));
            }
        }

        $lines = $details['studio_location_lines'] ?? null;
        if (is_array($lines) && $lines !== []) {
            $withoutFirst = array_slice(array_values(array_filter($lines, fn ($l) => trim((string) $l) !== '')), 1);

            return implode(', ', $withoutFirst);
        }

        if ($this->isGuestCustomRequestBooking() && $this->guestSpotId()) {
            $spot = GuestSpot::query()->find($this->guestSpotId());
            if ($spot) {
                $lines = $spot->clientLocationLines();
                if (count($lines) > 1) {
                    return implode(', ', array_slice($lines, 1));
                }

                return trim((string) ($spot->studio_address ?? ''));
            }
        }

        $studioId = $this->selectedStudioId();
        if ($studioId && $detail) {
            $address = trim((string) $detail->publicStudioAddressLine($studioId));
            if ($address !== '') {
                return $address;
            }
        }

        return trim((string) ($detail?->publicStudioAddressLine() ?? ''));
    }

    public function googleMapsLinkForClient(): string
    {
        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];
        $snap = trim((string) ($details['google_maps_link'] ?? ''));
        if ($snap !== '') {
            return $snap;
        }

        if ($this->isGuestCustomRequestBooking() && $this->guestSpotId()) {
            $spot = GuestSpot::query()->find($this->guestSpotId());
            $link = trim((string) ($spot?->google_maps_link ?? ''));
            if ($link !== '') {
                return $link;
            }
        }

        $this->loadMissing(['studio', 'artist.userDetail']);
        $studioUrl = trim((string) ($this->studio?->google_maps_link ?? ''));
        if ($studioUrl !== '') {
            return $studioUrl;
        }

        $studioId = $this->selectedStudioId();
        if ($studioId && $this->artist?->userDetail) {
            $maps = trim((string) $this->artist->userDetail->publicStudioMapsLink($studioId));
            if ($maps !== '') {
                return $maps;
            }
        }

        return trim((string) ($this->artist?->userDetail?->publicStudioMapsLink() ?? ''));
    }

    public function quoteAmount(): float
    {
        if ($this->tattoo) {
            return (float) ($this->tattoo->min_price ?? 0);
        }

        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];

        return max(0, (float) ($details['estimated_price'] ?? 0));
    }

    /**
     * @return array{min: float, max: float}
     */
    public function estimatedBalanceRange(): array
    {
        $deposit = (float) ($this->deposit_amount ?? 0);

        if ($this->tattoo) {
            $minPrice = (float) ($this->tattoo->min_price ?? 0);
            $maxPrice = (float) ($this->tattoo->max_price ?? 0);

            return [
                'min' => MoneyCurrency::round(max(0, $minPrice - $deposit), $this->currency),
                'max' => MoneyCurrency::round(max(0, $maxPrice - $deposit), $this->currency),
            ];
        }

        $details = is_array($this->custom_tattoo_details) ? $this->custom_tattoo_details : [];
        $price = max(0, (float) ($details['estimated_price'] ?? 0));
        $balance = MoneyCurrency::round(max(0, $price - $deposit), $this->currency);

        return ['min' => $balance, 'max' => $balance];
    }

    public function estimatedBalanceLabel(): string
    {
        $range = $this->estimatedBalanceRange();
        $format = fn (float $amount): string => MoneyCurrency::format($amount, $this->currency);

        if ($range['min'] === $range['max']) {
            return $format($range['min']);
        }

        return $format($range['min']).' - '.$format($range['max']);
    }

    public function remainingBalanceAmount(): float
    {
        return MoneyCurrency::round(
            max(0, $this->quoteAmount() - (float) ($this->deposit_amount ?? 0)),
            $this->currency
        );
    }

    // Accessor methods for booking and consultation times
    public function getBookingTimeAttribute()
    {
        if (!$this->start_time_utc || !$this->end_time_utc) {
            return null;
        }

        $timezone = $this->timezone ?? 'UTC';
        $startTime = \Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $this->booking_date->format('Y-m-d') . ' ' . $this->start_time_utc, 'UTC')
            ->setTimezone($timezone);
        $endTime = \Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $this->booking_date->format('Y-m-d') . ' ' . $this->end_time_utc, 'UTC')
            ->setTimezone($timezone);

        // For combined consultation, calculate tattoo session time separately
        if ($this->consultation_timing_type === 'combined' && $this->has_consultation) {
            // Tattoo session starts after consultation
            if ($this->consultation_end_time_utc) {
                $tattooStart = \Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $this->booking_date->format('Y-m-d') . ' ' . $this->consultation_end_time_utc, 'UTC')
                    ->setTimezone($timezone);
                return [
                    'start' => $tattooStart->format('g:i A'),
                    'end' => $endTime->format('g:i A'),
                    'start_datetime' => $tattooStart->toDateTimeString(),
                    'end_datetime' => $endTime->toDateTimeString(),
                    'duration_minutes' => $tattooStart->diffInMinutes($endTime),
                    'duration_hours' => round($tattooStart->diffInMinutes($endTime) / 60, 2),
                ];
            }
        }

        return [
            'start' => $startTime->format('g:i A'),
            'end' => $endTime->format('g:i A'),
            'start_datetime' => $startTime->toDateTimeString(),
            'end_datetime' => $endTime->toDateTimeString(),
            'duration_minutes' => $startTime->diffInMinutes($endTime),
            'duration_hours' => round($startTime->diffInMinutes($endTime) / 60, 2),
        ];
    }

    public function getConsultationTimeAttribute()
    {
        if (!$this->has_consultation || !$this->consultation_start_time_utc || !$this->consultation_end_time_utc) {
            return null;
        }

        $timezone = $this->timezone ?? 'UTC';
        $consultationDate = $this->consultation_date ?? $this->booking_date;
        $startTime = \Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $consultationDate->format('Y-m-d') . ' ' . $this->consultation_start_time_utc, 'UTC')
            ->setTimezone($timezone);
        $endTime = \Carbon\Carbon::createFromFormat('Y-m-d H:i:s', $consultationDate->format('Y-m-d') . ' ' . $this->consultation_end_time_utc, 'UTC')
            ->setTimezone($timezone);

        return [
            'start' => $startTime->format('g:i A'),
            'end' => $endTime->format('g:i A'),
            'start_datetime' => $startTime->toDateTimeString(),
            'end_datetime' => $endTime->toDateTimeString(),
            'duration_minutes' => $startTime->diffInMinutes($endTime),
            'duration_hours' => round($startTime->diffInMinutes($endTime) / 60, 2),
        ];
    }

    /**
     * Fee terms saved when this booking was made (for later payments on it), or NULL when it was
     * booked before fee snapshots existed.
     *
     * @return array{model: string, rate: float|null, flat: float|null, payer: string, plan_id: int|null, plan_name: string|null}|null
     */
    public function feeTerms(): ?array
    {
        if ($this->fee_model === null) {
            return null;
        }

        return [
            'model' => (string) $this->fee_model,
            'rate' => $this->fee_rate !== null ? (float) $this->fee_rate : null,
            'flat' => $this->fee_model === 'flat' ? (float) $this->fee_total : null,
            'payer' => (string) ($this->fee_payer ?: 'none'),
            'plan_id' => $this->fee_plan_id,
            'plan_name' => $this->fee_plan_name,
            'source' => (string) ($this->fee_source ?: 'artist'),
        ];
    }
}
