<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class CustomRequest extends Model
{
    protected $fillable = [
        'user_id',
        'artist_id',
        'is_guest',
        'from_waitlist',
        'waitlist_released_at',
        'guest_id',
        'guest_spot_held',
        'guest_hold_expires_at',
        'type',
        'questions_answers',
        'anything_else_notes',
        'status',
        'booking_id',
        'reason_decline',
        'preferences',
        'preferred_days',
        'avoid_dates',
        'how_much_flexible',
        'urgency',
        'currency',
        'estimated_price',
        'estimated_time',
        'number_of_sessions',
        'message_for_client',
        'artist_consultation_slots',
        'artist_session_slots',
        'client_session_slots',
        'client_consultation_slots',
    ];

    protected $casts = [
        'is_guest' => 'boolean',
        'from_waitlist' => 'boolean',
        'waitlist_released_at' => 'datetime',
        'guest_spot_held' => 'boolean',
        'guest_hold_expires_at' => 'datetime',
        'questions_answers' => 'array',
        'preferences' => 'array',
        'preferred_days' => 'array',
        'artist_consultation_slots' => 'array',
        'artist_session_slots' => 'array',
        'client_session_slots' => 'array',
        'client_consultation_slots' => 'array',
        'estimated_price' => 'decimal:2',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function waitlistEntry(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(Waitlist::class, 'custom_request_id');
    }

    public function isHeldOnWaitlist(): bool
    {
        return (bool) $this->from_waitlist && $this->waitlist_released_at === null;
    }

    public function releaseFromWaitlist(): void
    {
        if (! $this->from_waitlist || $this->waitlist_released_at !== null) {
            return;
        }

        $this->forceFill(['waitlist_released_at' => now()])->save();
    }

    public function scopeVisibleInArtistRequests($query)
    {
        return $query->where(function ($inner) {
            $inner->where('from_waitlist', false)
                ->orWhereNotNull('waitlist_released_at');
        });
    }

    public function chatChannel(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ChatChannel::class);
    }

    public function isOpenForChat(): bool
    {
        // Messaging unlocks only after the artist sends a quote.
        return $this->status === 'confirmed' && $this->hasQuote();
    }

    public function canViewChat(): bool
    {
        if ($this->isOpenForChat()) {
            return true;
        }

        if ($this->isBooked() && $this->booking) {
            return $this->booking->canViewChat();
        }

        return in_array($this->status, ['confirmed', 'cancelled'], true)
            && $this->chatChannel()->exists();
    }

    public function chatLockedReason(): ?string
    {
        if ($this->isOpenForChat()) {
            return null;
        }

        if ($this->isBooked() && $this->booking) {
            return $this->booking->chatLockedReason();
        }

        return match ($this->status) {
            'pending' => 'Messaging opens after the artist sends a quote.',
            'cancelled' => 'This request was declined. You can read past messages but cannot send new ones.',
            'moved_to_booking' => 'This request is booked. Continue in the booking conversation.',
            default => 'This chat is read-only. You cannot send new messages for this request.',
        };
    }

    public function artistChatUrl(): ?string
    {
        if ($this->isBooked() && $this->booking_id) {
            return route('artist.chat.index', [
                'client' => $this->user_id,
                'booking' => $this->booking_id,
            ]);
        }

        if ($this->isOpenForChat() || $this->canViewChat()) {
            return route('artist.chat.index', [
                'client' => $this->user_id,
                'custom_request' => $this->id,
            ]);
        }

        return null;
    }

    public function userChatUrl(): ?string
    {
        if ($this->isBooked() && $this->booking_id) {
            return route('user.chat.index', [
                'artist' => $this->artist_id,
                'booking' => $this->booking_id,
            ]);
        }

        if ($this->isOpenForChat() || $this->canViewChat()) {
            return route('user.chat.index', [
                'artist' => $this->artist_id,
                'custom_request' => $this->id,
            ]);
        }

        return null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'artist_id');
    }

    public function guestSpot(): BelongsTo
    {
        return $this->belongsTo(GuestSpot::class, 'guest_id');
    }

    public function isGuestRequest(): bool
    {
        return (bool) $this->is_guest && $this->guest_id !== null;
    }

    public function referenceLabel(): string
    {
        return '#CR-' . str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function clientDisplayName(): string
    {
        $user = $this->user;
        if (!$user) {
            return 'Client #' . $this->user_id;
        }
        $name = trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? ''));

        return $name !== '' ? $name : (string) ($user->email ?? 'Client');
    }

    /**
     * Name shown to artists before the client has paid (requests only).
     */
    public function clientArtistFacingName(): string
    {
        $user = $this->user;
        if (! $user) {
            return 'Client #'.$this->user_id;
        }

        $first = trim((string) ($user->first_name ?? ''));
        if ($first !== '') {
            return $first;
        }

        return 'Client';
    }

    public function contactPhone(): ?string
    {
        $answers = is_array($this->questions_answers) ? $this->questions_answers : [];
        $contact = $answers['_contact'] ?? null;

        if (!is_array($contact)) {
            return null;
        }

        $phone = trim((string) ($contact['phone'] ?? ''));

        return $phone !== '' ? $phone : null;
    }

    public function filterStatusLabel(): string
    {
        return match ($this->status) {
            'confirmed' => 'Quote sent',
            'cancelled' => 'Declined',
            'moved_to_booking' => 'Moved to booking',
            default => 'New Request',
        };
    }

    public function userFilterStatusLabel(): string
    {
        if ($this->status === 'cancelled') {
            return 'Declined';
        }

        if ($this->isBooked()) {
            return 'Booked';
        }

        if ($this->canAccessConfirmTimesPage()) {
            return 'Pick your times';
        }

        if ($this->isConfirmedForUser()) {
            return 'Quote sent';
        }

        return 'Pending review';
    }

    public function userFilterKey(): string
    {
        return match ($this->status) {
            'confirmed', 'moved_to_booking' => 'confirmed',
            'cancelled' => 'declined',
            default => 'pending',
        };
    }

    public function artistInitials(): string
    {
        $artist = $this->artist;
        if (!$artist) {
            return 'AR';
        }
        $first = Str::substr((string) ($artist->first_name ?? ''), 0, 1);
        $last = Str::substr((string) ($artist->last_name ?? ''), 0, 1);
        $initials = strtoupper($first.$last);

        return $initials !== '' ? $initials : 'AR';
    }

    public function artistSearchKey(): string
    {
        $parts = [
            Str::lower($this->artistDisplayName()),
            Str::lower($this->referenceLabel()),
        ];

        return trim(implode(' ', array_filter($parts)));
    }

    public function artistProfileUrl(): ?string
    {
        $username = trim((string) ($this->artist?->userDetail?->user_name ?? ''));

        return $username !== '' ? url('/'.$username) : null;
    }

    public function isConfirmedForUser(): bool
    {
        return in_array($this->status, ['confirmed', 'moved_to_booking'], true) && $this->hasQuote();
    }

    public function isBooked(): bool
    {
        return $this->status === 'moved_to_booking' && $this->booking_id;
    }

    public function isManagedRequest(): bool
    {
        return $this->type === 'managed';
    }

    public function autoRequiresConsultation(): bool
    {
        if ($this->isGuestRequest() || $this->isManagedRequest() || $this->usesArtistOfferedSlotsPicker()) {
            return false;
        }

        $this->loadMissing(['artist.userDetail']);

        return (bool) ($this->artist?->userDetail?->require_consultation ?? false);
    }

    public function autoConsultationTiming(): string
    {
        $this->loadMissing(['artist.userDetail']);
        $timing = strtolower((string) ($this->artist?->userDetail?->consultation_timing ?? 'combined'));

        return $timing === 'separate' ? 'separate' : 'combined';
    }

    public function clientHasSelectedConsultation(): bool
    {
        if (!$this->autoRequiresConsultation()) {
            return true;
        }

        return $this->normalizedArtistSlots($this->client_consultation_slots) !== [];
    }

    public function clientHasSelectedTimes(): bool
    {
        if ($this->normalizedArtistSlots($this->client_session_slots) === []) {
            return false;
        }

        return $this->clientHasSelectedConsultation();
    }

    public function hasArtistOfferedSessionSlots(): bool
    {
        return $this->normalizedArtistSlots($this->artist_session_slots) !== [];
    }

    public function usesArtistOfferedSlotsPicker(): bool
    {
        return $this->hasArtistOfferedSessionSlots();
    }

    public function isGuestHoldActive(): bool
    {
        if (! $this->isGuestRequest() || ! $this->hasQuote() || $this->isBooked()) {
            return false;
        }

        if (! $this->guest_hold_expires_at) {
            return false;
        }

        return $this->guest_hold_expires_at->isFuture();
    }

    public function isGuestHoldExpired(): bool
    {
        if (! $this->isGuestRequest() || ! $this->hasQuote() || $this->isBooked()) {
            return false;
        }

        if (! $this->guest_hold_expires_at) {
            return false;
        }

        return $this->guest_hold_expires_at->isPast();
    }

    /**
     * User-facing block reason for guest scheduling/payment.
     * quote_expired → ask artist to send quote again
     * slots_full → guest spot has no remaining capacity
     */
    public function guestActionBlockReason(): ?string
    {
        if (! $this->isGuestRequest() || $this->isBooked()) {
            return null;
        }

        if ($this->isGuestHoldExpired() || ($this->hasQuote() && $this->status === 'confirmed' && ! $this->isGuestHoldActive())) {
            return 'quote_expired';
        }

        if ($this->status === 'confirmed' && $this->hasQuote() && $this->isGuestHoldActive()) {
            return null;
        }

        $this->loadMissing('guestSpot');
        if ($this->guestSpot && $this->guestSpot->tracksSpotCapacity() && ! $this->guestSpot->hasAvailableSpots()) {
            return 'slots_full';
        }

        return null;
    }

    public function guestActionBlockMessage(): ?string
    {
        return match ($this->guestActionBlockReason()) {
            'quote_expired' => 'Your quote hold has expired. Please ask the artist to send a quote again.',
            'slots_full' => 'All slots are full.',
            default => null,
        };
    }

    public function canSelectTimes(): bool
    {
        if ($this->status !== 'confirmed' || !$this->hasQuote() || $this->isBooked()) {
            return false;
        }

        if ($this->clientHasSelectedTimes()) {
            return false;
        }

        if ($this->isGuestRequest()) {
            return $this->isGuestHoldActive();
        }

        if ($this->hasArtistOfferedSessionSlots()) {
            return true;
        }

        return ! $this->isManagedRequest();
    }

    public function canPay(): bool
    {
        if ($this->isGuestRequest() && ! $this->isGuestHoldActive()) {
            return false;
        }

        return $this->status === 'confirmed'
            && $this->hasQuote()
            && $this->clientHasSelectedTimes()
            && !$this->isBooked();
    }

    public function canEditSelectedTimes(): bool
    {
        return $this->canPay();
    }

    public function canAccessConfirmTimesPage(): bool
    {
        return $this->canSelectTimes() || $this->canEditSelectedTimes();
    }

    /**
     * @return array<string, array<int, array{label: string, from: string, to: string}>>
     */
    public function offeredSlotsMapForPicker(): array
    {
        $map = [];
        foreach ($this->normalizedArtistSlots($this->artist_session_slots) as $slot) {
            $ranges = [];
            foreach ($slot['ranges'] as $range) {
                $ranges[] = [
                    'label' => $this->formatTimeRangeLabel($range['from'], $range['to']),
                    'from' => $range['from'],
                    'to' => $range['to'],
                ];
            }
            if ($ranges !== []) {
                $map[$slot['date']] = $ranges;
            }
        }

        return $map;
    }

    /**
     * @return array{year: int, month: int}|null
     */
    public function initialPickerMonthFromOfferedSlots(): ?array
    {
        $dates = array_keys($this->offeredSlotsMapForPicker());
        if ($dates === []) {
            return null;
        }
        sort($dates);
        try {
            $first = Carbon::parse($dates[0]);

            return ['year' => (int) $first->year, 'month' => (int) $first->month - 1];
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array{date: string, from: string, to: string}|null
     */
    public function clientPickerSavedConsultSelection(): ?array
    {
        $normalized = $this->normalizedArtistSlots($this->client_consultation_slots);
        if ($normalized === []) {
            return null;
        }

        $first = $normalized[0];
        $range = $first['ranges'][0] ?? null;
        if (!$range) {
            return null;
        }

        return [
            'date' => $first['date'],
            'from' => $range['from'],
            'to' => $range['to'],
        ];
    }

    public function clientConsultSlotSummary(): ?string
    {
        $selection = $this->clientPickerSavedConsultSelection();
        if (!$selection) {
            return null;
        }

        try {
            $dateLabel = Carbon::createFromFormat('Y-m-d', $selection['date'])->format('l, M j, Y');
        } catch (\Throwable) {
            $dateLabel = $selection['date'];
        }

        return $this->formatTimeRangeLabel($selection['from'], $selection['to']).' · '.$dateLabel;
    }

    /**
     * @return array{date: string, from: string, to: string}|null
     */
    public function clientPickerSavedSelection(): ?array
    {
        $normalized = $this->normalizedArtistSlots($this->client_session_slots);
        if ($normalized === []) {
            return null;
        }

        $first = $normalized[0];
        $range = $first['ranges'][0] ?? null;
        if (!$range) {
            return null;
        }

        return [
            'date' => $first['date'],
            'from' => $range['from'],
            'to' => $range['to'],
        ];
    }

    public function clientSlotSummary(): ?string
    {
        $selection = $this->clientPickerSavedSelection();
        if (!$selection) {
            return null;
        }

        try {
            $dateLabel = Carbon::createFromFormat('Y-m-d', $selection['date'])->format('l, M j, Y');
        } catch (\Throwable) {
            $dateLabel = $selection['date'];
        }

        return $this->formatTimeRangeLabel($selection['from'], $selection['to']).' · '.$dateLabel;
    }

    public function checkoutPriceAmount(): float
    {
        return max(0.01, (float) ($this->estimated_price ?? 0));
    }

    public function sessionDurationMinutes(): int
    {
        $estimated = trim((string) ($this->estimated_time ?? ''));
        if ($estimated !== '' && preg_match('/(\d+(?:\.\d+)?)/', $estimated, $match)) {
            $hours = (float) $match[1];

            return max(60, (int) round($hours * 60));
        }

        return 120;
    }

    public function checkoutDurationLabel(): string
    {
        $label = $this->estimatedTimeLabel();

        return $label !== '' ? $label : $this->sessionDurationMinutes().' min';
    }

    /**
     * Human-readable estimated duration for emails/UI (e.g. "6" → "6 hours").
     */
    public function estimatedTimeLabel(): string
    {
        $raw = trim((string) ($this->estimated_time ?? ''));
        if ($raw === '') {
            return '';
        }

        if (preg_match('/^(?P<num>\d+(?:\.\d+)?)\s*$/', $raw, $m)) {
            $num = $m['num'];
            $n = (float) $num;
            if ($n == 1.0) {
                return '1 hour';
            }

            return $num.' hours';
        }

        return $raw;
    }

    /**
     * Human-readable session count (e.g. "1" → "1 session").
     */
    public function numberOfSessionsLabel(): string
    {
        $sessions = trim((string) ($this->number_of_sessions ?? ''));
        if ($sessions === '') {
            return '';
        }

        if (str_contains(strtolower($sessions), 'session')) {
            return $sessions;
        }

        return $sessions === '1' ? '1 session' : $sessions.' sessions';
    }

    /**
     * Combined duration + sessions for emails: "6 hours · 1 session".
     */
    public function quoteDurationSessionsLabel(): string
    {
        $parts = array_filter([
            $this->estimatedTimeLabel(),
            $this->numberOfSessionsLabel(),
        ]);

        return implode(' · ', $parts);
    }

    /**
     * @param  array<string, mixed>  $depositMeta
     */
    public function checkoutDepositLabel(array $depositMeta): string
    {
        return 'Artist Deposit';
    }

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'confirmed', 'moved_to_booking' => 'status-confirmed',
            'cancelled' => 'status-declined',
            default => 'status-new',
        };
    }

    public function clientInitials(): string
    {
        $user = $this->user;
        if (!$user) {
            return 'CL';
        }
        $first = strtoupper(Str::substr(trim((string) ($user->first_name ?? '')), 0, 1));

        return $first !== '' ? $first : 'CL';
    }

    public function clientSearchKey(): string
    {
        $parts = [
            Str::lower($this->clientArtistFacingName()),
            Str::lower($this->referenceLabel()),
        ];

        return trim(implode(' ', array_filter($parts)));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function formattedQuestionAnswers(): array
    {
        $answers = is_array($this->questions_answers) ? $this->questions_answers : [];
        $output = [];

        foreach ($answers as $key => $entry) {
            if ($key === '_contact' || !is_array($entry)) {
                continue;
            }
            $output[] = $entry;
        }

        return array_values($output);
    }

    /**
     * Q&A rows for the artist dashboard detail modal.
     * Always includes Location (even when the artist has only one studio).
     *
     * @return array<int, array<string, mixed>>
     */
    public function artistPanelQuestionAnswers(): array
    {
        $rows = [];
        foreach ($this->formattedQuestionAnswers() as $entry) {
            $type = strtolower(trim((string) ($entry['question_type'] ?? $entry['type'] ?? '')));
            $question = strtolower(trim((string) ($entry['question'] ?? '')));
            if ($type === 'studio' || str_contains($question, 'where do you want to get tattooed')) {
                continue;
            }
            $rows[] = $entry;
        }

        $location = trim((string) $this->clientWhereLabel());
        if ($location !== '') {
            array_unshift($rows, [
                'question' => 'Location',
                'answer' => $location,
                'type' => 'text',
                'question_type' => 'studio_location',
            ]);
        }

        return array_values($rows);
    }

    /**
     * @return list<string>
     */
    public function attachedImageUrls(): array
    {
        return \App\Support\QuestionAnswerPresenter::allImageUrls($this->questions_answers);
    }

    public function attachedImageCount(): int
    {
        return count($this->attachedImageUrls());
    }

    public function attachedImagesLabel(): string
    {
        return \App\Support\QuestionAnswerPresenter::formatPhotoLabels($this->attachedImageCount());
    }

    public function artistDisplayName(): string
    {
        $artist = $this->artist;
        if (! $artist) {
            return 'Artist';
        }

        $detail = $artist->relationLoaded('userDetail') ? $artist->userDetail : $artist->userDetail()->first();
        if ($detail) {
            return $detail->publicDisplayName();
        }

        $name = trim(($artist->first_name ?? '').' '.($artist->last_name ?? ''));

        return $name !== '' ? $name : (string) ($artist->email ?? 'Artist');
    }

    /**
     * Currency linked to this request (snapshotted at create/quote; falls back to booking / artist).
     */
    public function currencyCode(): string
    {
        $this->loadMissing(['booking', 'artist.userDetail']);

        return \App\Support\MoneyCurrency::code(
            $this->currency
                ?: $this->booking?->currency
                ?: $this->artist?->userDetail?->currency
        );
    }

    public function estimatedPriceLabel(): string
    {
        $price = $this->estimated_price;
        if ($price === null || (float) $price <= 0) {
            return '—';
        }

        return \App\Support\MoneyCurrency::format((float) $price, $this->currencyCode());
    }

    public function hasQuote(): bool
    {
        return (float) ($this->estimated_price ?? 0) > 0
            || trim((string) ($this->estimated_time ?? '')) !== ''
            || trim((string) ($this->number_of_sessions ?? '')) !== ''
            || trim((string) ($this->message_for_client ?? '')) !== '';
    }

    public function referralSource(): ?string
    {
        $answers = is_array($this->questions_answers) ? $this->questions_answers : [];
        $contact = $answers['_contact'] ?? null;
        if (!is_array($contact)) {
            return null;
        }
        $source = trim((string) ($contact['referral_source'] ?? ''));

        return $source !== '' ? $source : null;
    }

    public function schedulingLabel(): string
    {
        return $this->isManagedRequest() ? 'Managed scheduling' : 'Auto scheduling';
    }

    /**
     * @return array<int, array{date: string, ranges: array<int, array{from: string, to: string}>}>
     */
    public function normalizedArtistSlots(mixed $slots = null): array
    {
        $raw = $slots ?? $this->artist_session_slots;

        return \App\Support\ArtistSessionSlots::normalize(is_array($raw) ? $raw : []);
    }

    public function formatTimeRangeLabel(string $from, string $to): string
    {
        try {
            $fromLabel = Carbon::createFromFormat('H:i', strlen($from) >= 5 ? substr($from, 0, 5) : $from)->format('g:i A');
            $toLabel = Carbon::createFromFormat('H:i', strlen($to) >= 5 ? substr($to, 0, 5) : $to)->format('g:i A');
        } catch (\Throwable) {
            return $from.' – '.$to;
        }

        return $fromLabel.' – '.$toLabel;
    }

    public function availabilityStructured(): array
    {
        $preferredDates = [];
        $preferences = is_array($this->preferences) ? $this->preferences : [];
        foreach ($preferences as $index => $pref) {
            if (!is_array($pref)) {
                continue;
            }
            $date = trim((string) ($pref['date'] ?? ''));
            if ($date === '') {
                continue;
            }
            try {
                $dateLabel = Carbon::parse($date)->format('l, M j, Y');
            } catch (\Throwable) {
                $dateLabel = $date;
            }
            $preferredDates[] = [
                'preference' => (int) ($pref['preference'] ?? ($index + 1)),
                'date' => $date,
                'dateLabel' => $dateLabel,
                'times' => array_values(array_filter((array) ($pref['times_of_day'] ?? []))),
            ];
        }

        return [
            'preferredDates' => $preferredDates,
            'preferredDays' => array_values(array_filter((array) ($this->preferred_days ?? []))),
            'flexibility' => trim((string) ($this->how_much_flexible ?? '')),
            'urgency' => trim((string) ($this->urgency ?? '')),
            'avoidDates' => trim((string) ($this->avoid_dates ?? '')),
            'sessionGap' => '',
        ];
    }

    public function toUserPanelArray(): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->referenceLabel(),
            'status' => $this->status,
            'filterStatus' => $this->userFilterStatusLabel(),
            'filterKey' => $this->userFilterKey(),
            'statusBadgeClass' => $this->statusBadgeClass(),
            'artistName' => $this->artistDisplayName(),
            'artistInitials' => $this->artistInitials(),
            'artistSearch' => $this->artistSearchKey(),
            'artistProfileUrl' => $this->artistProfileUrl(),
            'submittedAt' => $this->created_at?->format('M j, Y') ?? '—',
            'submittedIso' => $this->created_at?->format('Y-m-d') ?? '',
            'additionalNotes' => trim((string) ($this->anything_else_notes ?? '')) ?: '—',
            'referralSource' => $this->referralSource() ?? '—',
            'type' => $this->type ?? 'auto',
            'isGuest' => $this->isGuestRequest(),
            'guestSpot' => $this->artistGuestSpotSummary(),
            'schedulingLabel' => $this->schedulingLabel(),
            'availabilityDetails' => $this->availabilityStructured(),
            'questionsAnswers' => $this->formattedQuestionAnswers(),
            'reasonDecline' => $this->reason_decline,
            'estimatedPrice' => $this->estimated_price,
            'estimatedPriceLabel' => $this->estimatedPriceLabel(),
            'currencyCode' => $this->currencyCode(),
            'currencySymbol' => \App\Support\MoneyCurrency::symbol($this->currencyCode()),
            'estimatedTime' => $this->estimated_time,
            'numberOfSessions' => $this->number_of_sessions,
            'messageForClient' => $this->message_for_client,
            'artistSessionSlots' => $this->normalizedArtistSlots(),
            'hasQuote' => $this->hasQuote(),
            'isPending' => $this->status === 'pending',
            'isDeclined' => $this->status === 'cancelled',
            'isManaged' => $this->isManagedRequest(),
            'isBooked' => $this->isBooked(),
            'canSelectTimes' => $this->canSelectTimes(),
            'canPay' => $this->canPay(),
            'guestHoldExpiresAt' => $this->guest_hold_expires_at?->toIso8601String(),
            'guestHoldActive' => $this->isGuestHoldActive(),
            'guestActionBlockReason' => $this->guestActionBlockReason(),
            'guestActionBlockMessage' => $this->guestActionBlockMessage(),
            'confirmTimesUrl' => $this->canAccessConfirmTimesPage()
                ? route('user.custom-requests.confirm-times', ['customRequest' => $this->id, 'fresh' => 1])
                : null,
            'paymentUrl' => $this->canPay()
                ? route('user.custom-requests.payment', ['customRequest' => $this->id])
                : null,
            'chatUrl' => $this->userChatUrl(),
        ];
    }

    public function toArtistPanelArray(): array
    {
        return [
            'id' => $this->id,
            'reference' => $this->referenceLabel(),
            'status' => $this->status,
            'filterStatus' => $this->filterStatusLabel(),
            'statusBadgeClass' => $this->statusBadgeClass(),
            'clientName' => $this->clientArtistFacingName(),
            'clientInitials' => $this->clientInitials(),
            'clientEmail' => '',
            'clientPhone' => '',
            'clientSearch' => $this->clientSearchKey(),
            'submittedAt' => $this->created_at?->format('M j, Y') ?? '—',
            'submittedIso' => $this->created_at?->format('Y-m-d') ?? '',
            'additionalNotes' => trim((string) ($this->anything_else_notes ?? '')) ?: '—',
            'referralSource' => $this->referralSource() ?? '—',
            'type' => $this->type ?? 'auto',
            'isGuest' => $this->isGuestRequest(),
            'guestSpot' => $this->artistGuestSpotSummary(),
            'guestHoldExpiresAt' => $this->guest_hold_expires_at?->toIso8601String(),
            'guestHoldActive' => $this->isGuestHoldActive(),
            'schedulingLabel' => $this->schedulingLabel(),
            'availabilityDetails' => $this->availabilityStructured(),
            'artistSessionSlots' => $this->normalizedArtistSlots(),
            'questionsAnswers' => $this->artistPanelQuestionAnswers(),
            'locationLabel' => trim((string) $this->clientWhereLabel()),
            'images' => $this->artistPanelImageUrls(),
            'reasonDecline' => $this->reason_decline,
            'estimatedPrice' => $this->estimated_price,
            'currencyCode' => $this->currencyCode(),
            'currencySymbol' => \App\Support\MoneyCurrency::symbol($this->currencyCode()),
            'estimatedTime' => $this->estimated_time,
            'numberOfSessions' => $this->number_of_sessions,
            'messageForClient' => $this->message_for_client,
            'isPending' => $this->status === 'pending',
            'canDecline' => $this->status === 'pending',
            'isBooked' => $this->isBooked(),
            'chatUrl' => $this->artistChatUrl(),
        ];
    }

    /**
     * Reference / portfolio images for the artist request modal thumbnails.
     *
     * @return list<string>
     */
    public function artistPanelImageUrls(): array
    {
        $images = [];
        foreach ($this->attachedImageUrls() as $url) {
            $path = trim((string) $url);
            if ($path === '') {
                continue;
            }
            $images[] = str_starts_with($path, 'http://') || str_starts_with($path, 'https://')
                ? $path
                : asset(ltrim($path, '/'));
        }

        $answers = is_array($this->questions_answers) ? $this->questions_answers : [];
        $portfolioId = (int) ($answers['_portfolio_id'] ?? 0);
        if ($portfolioId > 0) {
            $portfolio = Portfolio::query()
                ->withDeleted()
                ->whereKey($portfolioId)
                ->where('user_id', (int) $this->artist_id)
                ->first();
            $imageRaw = trim((string) ($portfolio?->image ?? ''));
            if ($imageRaw !== '') {
                $images[] = str_starts_with($imageRaw, 'http://') || str_starts_with($imageRaw, 'https://')
                    ? $imageRaw
                    : asset(ltrim($imageRaw, '/'));
            }
        }

        return array_values(array_unique($images));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function artistGuestSpotSummary(): ?array
    {
        if (! $this->isGuestRequest()) {
            return null;
        }

        $this->loadMissing('guestSpot');
        $spot = $this->guestSpot;
        if (! $spot) {
            return null;
        }

        return [
            'city' => $spot->city,
            'country' => $spot->country,
            'fromDate' => $spot->from_date?->format('M j, Y'),
            'toDate' => $spot->to_date?->format('M j, Y'),
            'availabilityTime' => $spot->listAvailabilityTimeLabel(),
            'studio' => $spot->studioNameWithCityCountry(),
            'location' => $spot->listLocationLabel(),
            'remainingSpotsLabel' => $spot->listRemainingSpotsLabel(),
            'tracksCapacity' => $spot->tracksSpotCapacity(),
            'remainingSpots' => (int) ($spot->remaining_spots ?? 0),
            'isFull' => $spot->isFull(),
            'id' => $spot->id,
        ];
    }

    /**
     * Workplace key for the client-selected studio (user_studios.id preferred).
     * Works for Not-on-Bookpay workplaces that have no studios.id.
     */
    public function selectedStudioId(): ?int
    {
        return \App\Support\ArtistStudioChoices::resolveUserStudioLinkIdFromPayload((int) $this->artist_id, [
            'questions_answers' => is_array($this->questions_answers) ? $this->questions_answers : [],
        ]);
    }

    /**
     * Compact studio label for clients: "Studio Name, City, Country".
     * Guest requests use the guest-spot studio; regular custom uses the selected / artist studio.
     */
    public function clientStudioLabel(): string
    {
        if ($this->isGuestRequest()) {
            $this->loadMissing('guestSpot');
            $label = $this->guestSpot?->studioNameWithCityCountry();
            if ($label) {
                return $label;
            }
        }

        $this->loadMissing('artist.userDetail');
        $detail = $this->artist?->userDetail;
        if (! $detail) {
            return '';
        }

        $link = $detail->userStudioByLinkId($this->selectedStudioId());
        if ($link) {
            return $detail->workplaceNameWithCityCountry($link);
        }

        return $detail->studioNameWithCityCountry($this->selectedStudioId()) ?? '';
    }

    /**
     * @return list<string>
     */
    public function clientStudioLocationLines(): array
    {
        if ($this->isGuestRequest()) {
            $this->loadMissing('guestSpot');
            $lines = $this->guestSpot?->clientLocationLines() ?? [];
            if ($lines !== []) {
                return $lines;
            }
        }

        $this->loadMissing('artist.userDetail');
        $detail = $this->artist?->userDetail;
        if (! $detail) {
            return [];
        }

        $link = $detail->userStudioByLinkId($this->selectedStudioId());
        if ($link) {
            return $detail->workplaceLocationLines($link);
        }

        return $detail->studioLocationLines($this->selectedStudioId()) ?? [];
    }

    public function clientGoogleMapsLink(): string
    {
        if ($this->isGuestRequest()) {
            $this->loadMissing('guestSpot');
            $link = trim((string) ($this->guestSpot?->google_maps_link ?? ''));
            if ($link !== '') {
                return $link;
            }
        }

        $this->loadMissing('artist.userDetail');
        $detail = $this->artist?->userDetail;
        if (! $detail) {
            return '';
        }

        $link = $detail->userStudioByLinkId($this->selectedStudioId());
        if ($link) {
            $maps = $detail->workplaceMapsLink($link);
            if ($maps !== '') {
                return $maps;
            }
        }

        return trim((string) ($detail->publicStudioMapsLink($this->selectedStudioId()) ?? ''));
    }

    /**
     * Full confirmation "Where" line for the selected workplace.
     */
    public function clientWhereLabel(): string
    {
        if ($this->isGuestRequest()) {
            $this->loadMissing('guestSpot');
            $label = $this->guestSpot?->studioNameWithCityCountry();
            if ($label) {
                return $label;
            }
        }

        $this->loadMissing('artist.userDetail');
        $detail = $this->artist?->userDetail;
        if (! $detail) {
            return '';
        }

        $link = $detail->userStudioByLinkId($this->selectedStudioId());
        if ($link) {
            return $detail->workplaceWhereLabel($link);
        }

        $name = trim((string) $detail->resolvedStudioName($this->selectedStudioId()));
        $address = trim((string) $detail->publicStudioAddressLine($this->selectedStudioId()));
        if ($name !== '' && $address !== '') {
            return $name.', '.$address;
        }

        return $name !== '' ? $name : $address;
    }
}
