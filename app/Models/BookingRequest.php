<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class BookingRequest extends Model
{
    protected $table = 'booking_requests';

    protected $fillable = [
        'user_id',
        'artist_id',
        'tattoo_id',
        'status',
        'questions_answers',
        'consultation_details',
        'preferences',
        'preferred_days',
        'avoid_dates',
        'how_much_flexible',
        'urgency',
        'currency',
        'reason_decline',
        'artist_session_slots',
        'artist_consultation_slots',
        'artist_notes_to_client',
        'client_consultation_slots',
        'client_session_slots',
        'booking_id',
    ];

    protected $casts = [
        'questions_answers' => 'array',
        'preferences' => 'array',
        'preferred_days' => 'array',
        'artist_session_slots' => 'array',
        'artist_consultation_slots' => 'array',
        'client_consultation_slots' => 'array',
        'client_session_slots' => 'array',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function artist(): BelongsTo
    {
        return $this->belongsTo(User::class, 'artist_id');
    }

    public function tattoo(): BelongsTo
    {
        return $this->belongsTo(ArtistDesign::class, 'tattoo_id')
            ->withoutGlobalScope(\App\Models\Scopes\NotDeletedScope::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function chatChannel(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(ChatChannel::class);
    }

    public function isOpenForChat(): bool
    {
        // Messaging unlocks only after the artist sends dates / a quote.
        return $this->status === 'confirmed';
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
            'pending' => 'Messaging opens after the artist sends available dates.',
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
                'booking_request' => $this->id,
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
                'booking_request' => $this->id,
            ]);
        }

        return null;
    }

    public function referenceLabel(): string
    {
        return '#REQ-' . str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function consultationDetailsArray(): ?array
    {
        if (!$this->consultation_details) {
            return null;
        }
        $decoded = json_decode($this->consultation_details, true);

        return is_array($decoded) ? $decoded : null;
    }

    public function guestSpotId(): ?int
    {
        $id = (int) (($this->consultationDetailsArray() ?? [])['guest_spot_id'] ?? 0);

        return $id > 0 ? $id : null;
    }

    /**
     * Workplace key for the client-selected studio (user_studios.id preferred).
     */
    public function selectedStudioId(): ?int
    {
        return \App\Support\ArtistStudioChoices::resolveUserStudioLinkIdFromBookingRequest($this);
    }

    /**
     * Compact studio label for client-selected workplace: "Studio Name, City, Country".
     */
    public function clientStudioLabel(): string
    {
        if ($this->isGuestSpotRequest()) {
            $label = $this->guestSpot()?->studioNameWithCityCountry();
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

        return trim((string) ($detail->studioNameWithCityCountry($this->selectedStudioId()) ?? ''));
    }

    /**
     * Full "Where" line: "Studio Name, street, postal, city, country".
     */
    public function clientWhereLabel(): string
    {
        if ($this->isGuestSpotRequest()) {
            $label = $this->guestSpot()?->studioNameWithCityCountry();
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

    public function isGuestSpotRequest(): bool
    {
        return $this->guestSpotId() !== null;
    }

    public function guestSpot(): ?GuestSpot
    {
        $id = $this->guestSpotId();
        if (! $id) {
            return null;
        }

        return GuestSpot::query()->find($id);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function artistGuestSpotSummary(): ?array
    {
        $spot = $this->guestSpot();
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

    public function hasConsultation(): bool
    {
        $details = $this->consultationDetailsArray();

        return is_array($details) && !empty($details['required']);
    }

    public function filterStatusLabel(): string
    {
        return match ($this->status) {
            'confirmed' => 'Dates sent',
            'moved_to_booking' => 'Booked',
            'cancelled' => 'Declined',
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

        if ($this->canPay()) {
            return 'Complete payment';
        }

        if ($this->canSelectTimes()) {
            return 'Pick your times';
        }

        if ($this->isConfirmedForUser()) {
            return 'Dates sent';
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

    public function isConfirmedForUser(): bool
    {
        return in_array($this->status, ['confirmed', 'moved_to_booking'], true);
    }

    public function isBooked(): bool
    {
        return $this->status === 'moved_to_booking' && $this->booking_id;
    }

    public function clientHasSelectedTimes(): bool
    {
        return $this->normalizedArtistSlots($this->client_session_slots) !== [];
    }

    public function canSelectTimes(): bool
    {
        return $this->status === 'confirmed'
            && !$this->clientHasSelectedTimes()
            && $this->normalizedArtistSlots($this->artist_session_slots) !== [];
    }

    public function canPay(): bool
    {
        return $this->status === 'confirmed'
            && $this->clientHasSelectedTimes()
            && !$this->isBooked();
    }

    /** Client may change times after picking but before payment. */
    public function canEditSelectedTimes(): bool
    {
        return $this->canPay();
    }

    public function canAccessConfirmTimesPage(): bool
    {
        return $this->canSelectTimes() || $this->canEditSelectedTimes();
    }

    /**
     * @return array{date: string, from: string, to: string}|null
     */
    public function clientPickerSavedSelection(string $kind): ?array
    {
        $raw = $kind === 'consult'
            ? $this->client_consultation_slots
            : $this->client_session_slots;

        $normalized = $this->normalizedArtistSlots($raw);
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

    public function statusBadgeClass(): string
    {
        return match ($this->status) {
            'confirmed', 'moved_to_booking' => 'status-confirmed',
            'cancelled' => 'status-declined',
            default => 'status-new',
        };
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
        return trim(implode(' ', array_filter([
            Str::lower($this->clientArtistFacingName()),
            Str::lower($this->referenceLabel()),
        ])));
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

    public function artistInitials(): string
    {
        $artist = $this->artist;
        if (! $artist) {
            return 'AR';
        }

        $detail = $artist->relationLoaded('userDetail') ? $artist->userDetail : $artist->userDetail()->first();
        if ($detail) {
            return $detail->publicDisplayInitials();
        }

        $first = Str::substr((string) ($artist->first_name ?? ''), 0, 1);
        $last = Str::substr((string) ($artist->last_name ?? ''), 0, 1);
        $initials = strtoupper($first.$last);

        return $initials !== '' ? $initials : 'AR';
    }

    public function artistSearchKey(): string
    {
        return Str::lower($this->artistDisplayName());
    }

    public function artistProfileUrl(): ?string
    {
        $username = trim((string) ($this->artist?->userDetail?->user_name ?? ''));

        return $username !== '' ? url('/'.$username) : null;
    }

    public function hasArtistOffer(): bool
    {
        $session = $this->normalizedArtistSlots($this->artist_session_slots);
        $consult = $this->normalizedArtistSlots($this->artist_consultation_slots);
        $notes = trim((string) ($this->artist_notes_to_client ?? ''));

        return $session !== [] || $consult !== [] || $notes !== '';
    }

    public function requiresConsultationPick(): bool
    {
        return $this->hasConsultation()
            && $this->normalizedArtistSlots($this->artist_consultation_slots) !== [];
    }

    /**
     * @return array<string, array<int, array{label: string, from: string, to: string}>>
     */
    public function offeredSlotsMapForPicker(string $kind): array
    {
        $raw = $kind === 'consult'
            ? $this->artist_consultation_slots
            : $this->artist_session_slots;

        $map = [];
        foreach ($this->normalizedArtistSlots($raw) as $slot) {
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

    /**
     * @return array{year: int, month: int}|null  month is 0-indexed for JS Date
     */
    public function initialPickerMonthFromSlots(array $consultMap, array $sessionMap): ?array
    {
        $dates = array_merge(array_keys($consultMap), array_keys($sessionMap));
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

    public function sessionDurationLabel(): string
    {
        $tattoo = $this->tattoo;
        if (! $tattoo) {
            return '—';
        }

        return $tattoo->sessionDurationLabel();
    }

    public function schedulingLabel(): string
    {
        return $this->hasConsultation() ? 'Managed + Consultation' : 'Managed';
    }

    public function consultationTypeLabel(): string
    {
        if (!$this->hasConsultation()) {
            return 'None';
        }
        $type = (string) ($this->consultationDetailsArray()['type'] ?? '');

        return match ($type) {
            'video' => 'Video Call',
            'phone' => 'Phone Call',
            'studio' => 'In-Studio Visit',
            default => ucfirst($type ?: 'Consultation'),
        };
    }

    public function answerByKeywords(array $keywords): ?string
    {
        $answers = is_array($this->questions_answers) ? $this->questions_answers : [];
        foreach ($answers as $item) {
            if (! is_array($item)) {
                continue;
            }
            $question = Str::lower((string) ($item['question'] ?? ''));
            $type = Str::lower((string) ($item['type'] ?? ''));
            foreach ($keywords as $keyword) {
                if (! str_contains($question, Str::lower($keyword))) {
                    continue;
                }
                $answer = $item['answer'] ?? null;
                // Image / reference uploads must not appear as placement text.
                if (\App\Support\QuestionAnswerPresenter::imageUrls($answer, $type) !== []) {
                    continue;
                }
                if (is_bool($answer)) {
                    return $answer ? 'Yes' : 'No';
                }
                if (is_array($answer)) {
                    $joined = trim(implode(', ', array_map(static fn ($v) => (string) $v, $answer)));
                    if ($joined !== '') {
                        return $joined;
                    }
                    continue;
                }
                $text = trim((string) $answer);
                if ($text !== '' && ! \App\Support\QuestionAnswerPresenter::isImageUrl($text)) {
                    return $text;
                }
            }
        }

        return null;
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

    public function placementLabel(): string
    {
        return $this->answerByKeywords(['placement', 'body part', 'where']) ?? '—';
    }

    public function healthLabel(): string
    {
        return $this->answerByKeywords(['health', 'allerg', 'medical', 'condition']) ?? 'None reported';
    }

    public function designStyleLabel(): string
    {
        $style = (string) ($this->tattoo?->primary_style ?? '');

        return $style !== '' ? ucwords(str_replace('-', ' ', $style)) : '—';
    }

    /**
     * Currency linked to this request (snapshotted at create; falls back to booking / artist).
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

    public function priceLabel(): string
    {
        $tattoo = $this->tattoo;
        if (!$tattoo) {
            return '—';
        }
        $currency = $this->currencyCode();
        $min = (float) ($tattoo->min_price ?? 0);
        $max = (float) ($tattoo->max_price ?? 0);
        if ($min > 0 && $max > 0 && $max > $min) {
            return \App\Support\MoneyCurrency::format($min, $currency, true)
                .' – '.\App\Support\MoneyCurrency::format($max, $currency, true);
        }
        if ($min > 0) {
            return \App\Support\MoneyCurrency::format($min, $currency, true);
        }

        return '—';
    }

    public function tattooDurationMinutes(): int
    {
        $tattoo = $this->tattoo;
        if (! $tattoo) {
            return 120;
        }

        return $tattoo->sessionDurationMinutes();
    }

    public function consultationDurationMinutes(): int
    {
        return (int) ($this->artist?->userDetail?->session_duration_minutes ?: 30);
    }

    public static function formatDurationMinutes(int $minutes): string
    {
        $mins = max(0, $minutes);
        $hours = intdiv($mins, 60);
        $remainder = $mins % 60;

        if ($hours > 0 && $remainder > 0) {
            return $hours.'h '.$remainder.'m';
        }
        if ($hours > 0) {
            return $hours.'h';
        }

        return $remainder.'m';
    }

    public function checkoutDurationLabel(?UserDetail $userDetail): string
    {
        $tattooMinutes = $this->tattooDurationMinutes();

        if (!$this->requiresConsultationPick()) {
            return self::formatDurationMinutes($tattooMinutes);
        }

        $consultMinutes = (int) ($userDetail?->session_duration_minutes ?: 30);

        return self::formatDurationMinutes($tattooMinutes + $consultMinutes).' total';
    }

    public function checkoutSizeLabel(): string
    {
        $fromAnswer = $this->answerByKeywords(['size', 'cm', 'inch']);
        if ($fromAnswer) {
            return $fromAnswer;
        }

        $tattoo = $this->tattoo;
        if (!$tattoo) {
            return '—';
        }

        $min = (int) ($tattoo->min_size ?? 0);
        if ($min <= 0) {
            $min = (int) ($tattoo->max_size ?? 0);
        }
        if ($min > 0) {
            return $tattoo->sizeLabel();
        }

        return '—';
    }

    public function checkoutStudioLocation(?UserDetail $userDetail): string
    {
        if (!$userDetail) {
            return '—';
        }

        $studio = trim((string) ($userDetail->studio_name ?? ''));
        $address = trim((string) ($userDetail->studio_address ?? ''));

        if ($studio !== '' && $address !== '') {
            return $studio.', '.$address;
        }

        return $studio !== '' ? $studio : ($address !== '' ? $address : '—');
    }

    public function checkoutDepositLabel(array $depositMeta): string
    {
        return 'Artist Deposit';
    }

    public function clientSlotSummary(string $kind): ?string
    {
        $raw = $kind === 'consult'
            ? $this->client_consultation_slots
            : $this->client_session_slots;

        $slots = $this->normalizedArtistSlots($raw);
        if ($slots === []) {
            return null;
        }

        $date = $slots[0]['date'];
        $range = $slots[0]['ranges'][0] ?? null;
        if (!$range) {
            return null;
        }

        return $this->formatTimeRangeLabel($range['from'], $range['to']).' · '.
            Carbon::createFromFormat('Y-m-d', $date)->format('l, M j, Y');
    }

    public function designImageUrl(): ?string
    {
        $image = (string) ($this->tattoo?->display_image ?? '');
        if ($image === '') {
            return null;
        }
        if (str_starts_with($image, 'http://') || str_starts_with($image, 'https://')) {
            return $image;
        }

        return asset(ltrim($image, '/'));
    }

    public function availabilitySummary(): string
    {
        $parts = [];
        $preferences = is_array($this->preferences) ? $this->preferences : [];
        foreach ($preferences as $pref) {
            if (!is_array($pref)) {
                continue;
            }
            $date = trim((string) ($pref['date'] ?? ''));
            if ($date === '') {
                continue;
            }
            $times = array_filter((array) ($pref['times_of_day'] ?? []));
            $parts[] = $date . ($times ? ' (' . implode(', ', $times) . ')' : '');
        }
        $days = is_array($this->preferred_days) ? $this->preferred_days : [];
        if ($days) {
            $parts[] = implode(' · ', $days);
        }
        if ($this->how_much_flexible) {
            $parts[] = (string) $this->how_much_flexible;
        }
        if ($this->urgency) {
            $parts[] = 'Urgency: ' . $this->urgency;
        }
        if ($this->avoid_dates) {
            $parts[] = 'Avoid: ' . $this->avoid_dates;
        }
        $consult = $this->consultationDetailsArray();
        if (is_array($consult) && !empty($consult['session_gap'])) {
            $parts[] = 'Session gap: ' . $consult['session_gap'];
        }

        return $parts ? implode(' · ', $parts) : '—';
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

        $consult = $this->consultationDetailsArray();
        $sessionGap = is_array($consult) ? trim((string) ($consult['session_gap'] ?? '')) : '';

        return [
            'preferredDates' => $preferredDates,
            'preferredDays' => array_values(array_filter((array) ($this->preferred_days ?? []))),
            'flexibility' => trim((string) ($this->how_much_flexible ?? '')),
            'urgency' => trim((string) ($this->urgency ?? '')),
            'avoidDates' => trim((string) ($this->avoid_dates ?? '')),
            'sessionGap' => $sessionGap,
        ];
    }

    public function additionalNotes(): string
    {
        $notes = [];
        $answers = is_array($this->questions_answers) ? $this->questions_answers : [];
        foreach ($answers as $item) {
            if (!is_array($item)) {
                continue;
            }
            $type = Str::lower((string) ($item['type'] ?? ''));
            if ($type !== 'textarea') {
                continue;
            }
            $text = trim((string) ($item['answer'] ?? ''));
            if ($text !== '') {
                $notes[] = $text;
            }
        }

        return $notes ? implode("\n\n", $notes) : '—';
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
            'designTitle' => (string) ($this->tattoo?->title ?? 'Design'),
            'designStyle' => $this->designStyleLabel(),
            'priceLabel' => $this->priceLabel(),
            'currencyCode' => $this->currencyCode(),
            'currencySymbol' => \App\Support\MoneyCurrency::symbol($this->currencyCode()),
            'schedulingLabel' => $this->schedulingLabel(),
            'consultationLabel' => $this->consultationTypeLabel(),
            'placement' => $this->placementLabel(),
            'health' => $this->healthLabel(),
            'availability' => $this->availabilitySummary(),
            'availabilityDetails' => $this->availabilityStructured(),
            'additionalNotes' => $this->additionalNotes(),
            'designImage' => $this->designImageUrl(),
            'isPending' => $this->status === 'pending',
            'isConfirmed' => $this->isConfirmedForUser(),
            'isBooked' => $this->isBooked(),
            'canSelectTimes' => $this->canSelectTimes(),
            'canPay' => $this->canPay(),
            'clientHasSelectedTimes' => $this->clientHasSelectedTimes(),
            'confirmTimesUrl' => $this->canAccessConfirmTimesPage()
                ? route('user.requests.confirm-times', ['bookingRequest' => $this->id])
                : null,
            'paymentUrl' => $this->canPay()
                ? route('user.requests.payment', ['bookingRequest' => $this->id])
                : null,
            'chatUrl' => $this->userChatUrl(),
            'clientSessionSlots' => $this->normalizedArtistSlots($this->client_session_slots),
            'clientConsultationSlots' => $this->normalizedArtistSlots($this->client_consultation_slots),
            'isDeclined' => $this->status === 'cancelled',
            'reasonDecline' => $this->reason_decline,
            'artistNotesToClient' => $this->artist_notes_to_client,
            'artistSessionSlots' => $this->normalizedArtistSlots($this->artist_session_slots),
            'artistConsultationSlots' => $this->normalizedArtistSlots($this->artist_consultation_slots),
            'hasArtistOffer' => $this->hasArtistOffer(),
            'hasConsultation' => $this->hasConsultation(),
            'questionsAnswers' => is_array($this->questions_answers) ? array_values($this->questions_answers) : [],
        ];
    }

    public function toArtistPanelArray(): array
    {
        $isGuest = $this->isGuestSpotRequest();

        return [
            'id' => $this->id,
            'reference' => $this->referenceLabel(),
            'status' => $this->status,
            'filterStatus' => $this->filterStatusLabel(),
            'statusBadgeClass' => $this->statusBadgeClass(),
            'clientName' => $this->clientArtistFacingName(),
            'clientInitials' => $this->clientInitials(),
            'clientEmail' => '',
            'clientSearch' => $this->clientSearchKey(),
            'submittedAt' => $this->created_at?->format('M j, Y') ?? '—',
            'submittedIso' => $this->created_at?->format('Y-m-d') ?? '',
            'designTitle' => (string) ($this->tattoo?->title ?? 'Design'),
            'designStyle' => $this->designStyleLabel(),
            'priceLabel' => $this->priceLabel(),
            'currencyCode' => $this->currencyCode(),
            'currencySymbol' => \App\Support\MoneyCurrency::symbol($this->currencyCode()),
            'schedulingLabel' => $this->schedulingLabel(),
            'consultationLabel' => $this->consultationTypeLabel(),
            'placement' => $this->placementLabel(),
            'health' => $this->healthLabel(),
            'availability' => $this->availabilitySummary(),
            'availabilityDetails' => $this->availabilityStructured(),
            'additionalNotes' => $this->additionalNotes(),
            'designImage' => $this->designImageUrl(),
            'isPending' => $this->status === 'pending',
            'canDecline' => $this->status === 'pending',
            'isBooked' => $this->isBooked(),
            'chatUrl' => $this->artistChatUrl(),
            'reasonDecline' => $this->reason_decline,
            'artistNotesToClient' => $this->artist_notes_to_client,
            'artistSessionSlots' => $this->normalizedArtistSlots($this->artist_session_slots),
            'artistConsultationSlots' => $this->normalizedArtistSlots($this->artist_consultation_slots),
            'tattooDurationMinutes' => $this->tattooDurationMinutes(),
            'consultDurationMinutes' => $this->consultationDurationMinutes(),
            'tattooDurationLabel' => self::formatDurationMinutes($this->tattooDurationMinutes()),
            'consultDurationLabel' => self::formatDurationMinutes($this->consultationDurationMinutes()),
            'questionsAnswers' => $this->artistPanelQuestionAnswers(),
            'locationLabel' => trim((string) $this->clientWhereLabel()),
            'isGuest' => $isGuest,
            'guestSpotId' => $this->guestSpotId(),
            'guestSpot' => $isGuest ? $this->artistGuestSpotSummary() : null,
            'type' => 'managed',
        ];
    }

    /**
     * Q&A rows for the artist dashboard detail modal.
     * Always includes Location (even when the artist has only one studio).
     *
     * @return array<int, array<string, mixed>>
     */
    public function artistPanelQuestionAnswers(): array
    {
        $raw = is_array($this->questions_answers) ? $this->questions_answers : [];
        $rows = [];
        foreach ($raw as $key => $entry) {
            if ($key === '_contact' || ! is_array($entry)) {
                continue;
            }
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
     * @param  mixed  $slots
     * @return array<int, array{date: string, ranges: array<int, array{from: string, to: string}>}>
     */
    public function normalizedArtistSlots(mixed $slots): array
    {
        if (!is_array($slots)) {
            return [];
        }

        $normalized = [];

        foreach ($slots as $slot) {
            if (!is_array($slot)) {
                continue;
            }

            $date = trim((string) ($slot['date'] ?? ''));
            if ($date === '') {
                continue;
            }

            $ranges = [];
            foreach ((array) ($slot['ranges'] ?? []) as $range) {
                if (!is_array($range)) {
                    continue;
                }
                $from = substr(trim((string) ($range['from'] ?? '')), 0, 5);
                $to = substr(trim((string) ($range['to'] ?? '')), 0, 5);
                if ($from !== '' && $to !== '') {
                    $ranges[] = ['from' => $from, 'to' => $to];
                }
            }

            if ($ranges !== []) {
                $normalized[] = ['date' => $date, 'ranges' => $ranges];
            }
        }

        return $normalized;
    }
}
