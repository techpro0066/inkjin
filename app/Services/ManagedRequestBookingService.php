<?php

namespace App\Services;

use App\Exceptions\GoogleCalendarEventRequiredException;
use App\Mail\BookingConfirmationMail;
use App\Models\AvailabilityOverride;
use App\Models\Booking;
use App\Models\BookingRequest;
use App\Models\GuestSpot;
use App\Models\User;
use App\Services\CancellationService;
use App\Support\ArtistStudioChoices;
use App\Support\ArtistNotificationPreferences;
use App\Support\MoneyCurrency;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Stripe\PaymentIntent;

class ManagedRequestBookingService
{
    public function __construct(
        private readonly BookingCheckoutPricingService $pricing = new BookingCheckoutPricingService,
    ) {}

    public function artistLocalDateIsBlocked(int $artistUserId, string $ymd, ?int $exceptGuestSpotId = null): bool
    {
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) {
            return false;
        }

        // True blocks only (empty/null studio_ids). Location overrides are studio-scoped, not blocked.
        $overrideBlocked = AvailabilityOverride::query()
            ->where('user_id', $artistUserId)
            ->whereNotNull('start_date')
            ->whereNotNull('end_date')
            ->whereDate('start_date', '<=', $ymd)
            ->whereDate('end_date', '>=', $ymd)
            ->get()
            ->contains(static fn (AvailabilityOverride $o) => ! $o->isLocationOverride());

        if ($overrideBlocked) {
            return true;
        }

        return GuestSpot::query()
            ->where('user_id', $artistUserId)
            ->where('status', 'available')
            ->whereNotNull('from_date')
            ->whereNotNull('to_date')
            ->get()
            ->contains(function (GuestSpot $spot) use ($ymd, $exceptGuestSpotId) {
                if ($exceptGuestSpotId !== null && (int) $spot->id === (int) $exceptGuestSpotId) {
                    // Allow booking inside this guest spot window; still block its travel buffers.
                    if ($spot->containsBookableDate($ymd)) {
                        return false;
                    }
                }

                $period = $spot->awayBlockedPeriod();
                if (! $period) {
                    return false;
                }

                return $ymd >= $period['start_date'] && $ymd <= $period['end_date'];
            });
    }

    /**
     * Guest spot the artist is working at on this local date (bookable window only).
     * Used so managed/flash payment does not treat guest-spot days as fully blocked.
     */
    public function guestSpotIdCoveringBookableDate(int $artistUserId, string $ymd, ?int $preferredStudioId = null): ?int
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ymd)) {
            return null;
        }

        $spots = GuestSpot::query()
            ->where('user_id', $artistUserId)
            ->where('status', 'available')
            ->whereNotNull('from_date')
            ->whereNotNull('to_date')
            ->orderBy('from_date')
            ->get()
            ->filter(static fn (GuestSpot $spot) => $spot->containsBookableDate($ymd))
            ->values();

        if ($spots->isEmpty()) {
            return null;
        }

        if ($preferredStudioId) {
            $match = $spots->first(
                static fn (GuestSpot $spot) => (int) ($spot->studio_id ?? 0) === (int) $preferredStudioId
            );
            if ($match) {
                return (int) $match->id;
            }
        }

        return (int) $spots->first()->id;
    }

    /**
     * @return list<array{start_date: string, end_date: string}>
     */
    public function artistBlockedPeriods(int $artistUserId, ?int $exceptGuestSpotId = null): array
    {
        // True blocks only (empty studio_ids). Location overrides are studio-scoped.
        $overridePeriods = AvailabilityOverride::query()
            ->where('user_id', $artistUserId)
            ->orderBy('start_date')
            ->get()
            ->filter(static fn (AvailabilityOverride $o) => ! $o->isLocationOverride())
            ->map(static function (AvailabilityOverride $o) {
                return [
                    'start_date' => $o->start_date->format('Y-m-d'),
                    'end_date' => $o->end_date->format('Y-m-d'),
                ];
            })
            ->values()
            ->all();

        $guestPeriods = GuestSpot::awayBlockedPeriodsForArtist($artistUserId, $exceptGuestSpotId);

        if ($exceptGuestSpotId) {
            $current = GuestSpot::query()->find($exceptGuestSpotId);
            if ($current) {
                $guestPeriods = array_merge($guestPeriods, $current->bufferOnlyBlockedPeriods());
            }
        }

        return array_values(array_merge($overridePeriods, $guestPeriods));
    }

    /**
     * Date ranges where the artist works only at specific studio(s).
     *
     * @return list<array{start_date: string, end_date: string, studio_ids: list<int>}>
     */
    public function artistLocationOverrides(int $artistUserId): array
    {
        return AvailabilityOverride::query()
            ->where('user_id', $artistUserId)
            ->orderBy('start_date')
            ->get()
            ->filter(static fn (AvailabilityOverride $o) => $o->isLocationOverride())
            ->map(static function (AvailabilityOverride $o) {
                $ids = array_values(array_unique(array_filter(array_map(
                    static fn ($id) => ((int) $id) > 0 ? (int) $id : null,
                    is_array($o->studio_ids) ? $o->studio_ids : []
                ))));

                return [
                    'start_date' => $o->start_date->format('Y-m-d'),
                    'end_date' => $o->end_date->format('Y-m-d'),
                    'studio_ids' => $ids,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @return array{date: string, start_time_utc: string, end_time_utc: string}
     */
    public function slotRangeToUtc(string $dateYmd, string $fromHi, string $toHi, string $timezone): array
    {
        $from = substr(trim($fromHi), 0, 5);
        $to = substr(trim($toHi), 0, 5);
        $start = Carbon::createFromFormat('Y-m-d H:i', $dateYmd.' '.$from, $timezone)->utc();
        $end = Carbon::createFromFormat('Y-m-d H:i', $dateYmd.' '.$to, $timezone)->utc();

        return [
            'date' => $dateYmd,
            'start_time_utc' => $start->format('H:i:s'),
            'end_time_utc' => $end->format('H:i:s'),
        ];
    }

    /**
     * @return array{0: string, 1: string, 2: string}|null [from, to, date]
     */
    /** studios.id this request's booking happens at (its guest spot's studio, or the picked studio). */
    public function studioIdForRequest(BookingRequest $bookingRequest): ?int
    {
        $guestSpot = $this->resolveGuestSpotForRequest($bookingRequest);

        return $guestSpot
            ? ($guestSpot->studio_id ? (int) $guestSpot->studio_id : null)
            : $this->resolveStudioIdForRequest($bookingRequest);
    }

    public function firstClientRange(BookingRequest $bookingRequest, string $kind): ?array
    {
        $raw = $kind === 'consult'
            ? $bookingRequest->client_consultation_slots
            : $bookingRequest->client_session_slots;

        $slots = $bookingRequest->normalizedArtistSlots($raw);
        if ($slots === []) {
            return null;
        }

        $date = $slots[0]['date'];
        $range = $slots[0]['ranges'][0] ?? null;
        if (!$range) {
            return null;
        }

        return [$range['from'], $range['to'], $date];
    }

    public function createBookingFromRequest(BookingRequest $bookingRequest, PaymentIntent $intent): Booking
    {
        $existing = Booking::query()->where('payment_intent_id', $intent->id)->first();
        if ($existing) {
            $this->linkRequestToBooking($bookingRequest, $existing);

            return $existing;
        }

        if ($bookingRequest->booking_id) {
            $linked = Booking::query()->find($bookingRequest->booking_id);
            if ($linked) {
                return $linked;
            }
        }

        $bookingRequest->load(['tattoo', 'artist.userDetail', 'user']);

        $userDetail = $bookingRequest->artist?->userDetail;
        $tattoo = $bookingRequest->tattoo;
        if (!$userDetail || !$tattoo || !$bookingRequest->user) {
            throw new \RuntimeException('Booking request is missing required relations.');
        }

        if (strtolower((string) $intent->currency) !== strtolower($bookingRequest->currencyCode())) {
            throw new \RuntimeException('Payment currency does not match this request.');
        }

        app(GoogleCalendarBookingSyncService::class)->assertReadyForPayment($userDetail);

        $artistTimezone = $userDetail->timezone ?: 'UTC';
        $sessionRange = $this->firstClientRange($bookingRequest, 'session');
        if (!$sessionRange) {
            throw new \RuntimeException('Session date and time are required.');
        }

        [$sessionFrom, $sessionTo, $sessionDate] = $sessionRange;
        $sessionUtc = $this->slotRangeToUtc($sessionDate, $sessionFrom, $sessionTo, $artistTimezone);
        $guestSpot = $this->resolveGuestSpotForRequest($bookingRequest);
        $studioId = $guestSpot
            ? ($guestSpot->studio_id ? (int) $guestSpot->studio_id : null)
            : $this->resolveStudioIdForRequest($bookingRequest);
        if ($guestSpot && ! $guestSpot->containsBookableDate($sessionUtc['date'])) {
            throw new \RuntimeException('The selected session date is outside this guest spot.');
        }
        $exceptGuestSpotId = $guestSpot?->id ?: $this->guestSpotIdCoveringBookableDate(
            (int) $bookingRequest->artist_id,
            $sessionUtc['date'],
            $studioId
        );

        if ($this->artistLocalDateIsBlocked((int) $bookingRequest->artist_id, $sessionUtc['date'], $exceptGuestSpotId)) {
            throw new \RuntimeException('The selected session date is no longer available.');
        }

        $hasConsult = $bookingRequest->hasConsultation();
        $consultDate = null;
        $consultStartUtc = null;
        $consultEndUtc = null;
        $consultationTiming = null;

        if ($hasConsult) {
            $consultRange = $this->firstClientRange($bookingRequest, 'consult');
            if (!$consultRange) {
                throw new \RuntimeException('Consultation date and time are required.');
            }
            [$consultFrom, $consultTo, $consultDateYmd] = $consultRange;
            $consultUtc = $this->slotRangeToUtc($consultDateYmd, $consultFrom, $consultTo, $artistTimezone);
            if ($guestSpot && ! $guestSpot->containsBookableDate($consultUtc['date'])) {
                throw new \RuntimeException('The selected consultation date is outside this guest spot.');
            }
            $exceptConsultGuestSpotId = $guestSpot?->id ?: $this->guestSpotIdCoveringBookableDate(
                (int) $bookingRequest->artist_id,
                $consultUtc['date'],
                $studioId
            );

            if ($this->artistLocalDateIsBlocked((int) $bookingRequest->artist_id, $consultUtc['date'], $exceptConsultGuestSpotId)) {
                throw new \RuntimeException('The selected consultation date is no longer available.');
            }

            $consultDate = $consultUtc['date'];
            $consultStartUtc = $consultUtc['start_time_utc'];
            $consultEndUtc = $consultUtc['end_time_utc'];
            $consultationTiming = 'separate';
        }

        $clientPhone = $bookingRequest->user?->phone_number;
        $totals = $this->pricing->checkoutTotals($userDetail, (float) $tattoo->min_price, $clientPhone, $studioId);
        $processingFee = app(StripeProcessingFeeService::class)
            ->amountForPaymentIntent($intent);
        $workplaceDetails = $this->workplaceDetailsForRequest($bookingRequest, $studioId);

        $booking = Booking::create([
            'user_id' => $bookingRequest->user_id,
            'artist_user_id' => $bookingRequest->artist_id,
            'studio_id' => $studioId,
            'guest_spot_id' => $guestSpot?->id,
            'tattoo_id' => $tattoo->id,
            'booking_type' => 'flash',
            'custom_tattoo_details' => $workplaceDetails,
            'cancellation_window_hours' => CancellationService::hoursFromArtistWindow($userDetail->cancellation_window ?? '48h'),
            'booking_date' => $sessionUtc['date'],
            'start_time_utc' => $sessionUtc['start_time_utc'],
            'end_time_utc' => $sessionUtc['end_time_utc'],
            'timezone' => $artistTimezone,
            'has_consultation' => $hasConsult,
            'consultation_date' => $consultDate,
            'consultation_start_time_utc' => $consultStartUtc,
            'consultation_end_time_utc' => $consultEndUtc,
            'consultation_timing_type' => $consultationTiming,
            'status' => 'confirmed',
            'payment_intent_id' => $intent->id,
            'payment_status' => 'paid',
            'deposit_amount' => $totals['deposit'],
            'platform_fee' => $totals['platform_fee'],
            ...$totals['fee_snapshot'],
            'processing_fee' => $processingFee,
            'tax_amount' => $totals['tax_amount'],
            'tax_rate' => $totals['tax_rate'],
            'tax_country' => $totals['tax_country'],
            'tax_label' => $totals['tax_label'],
            'total_amount_paid' => $totals['total_due'],
            'currency' => strtoupper((string) ($intent->currency ?: 'eur')),
            'questions_answers' => is_array($bookingRequest->questions_answers)
                ? $bookingRequest->questions_answers
                : [],
            'notes' => trim($bookingRequest->additionalNotes()."\n\nManaged request: ".$bookingRequest->referenceLabel()),
        ]);

        if ($guestSpot && ! $booking->consumeGuestSpotCapacity($guestSpot)) {
            $booking->delete();
            throw new \RuntimeException('All guest spots are full.');
        }

        if (!$booking->completion_code) {
            do {
                $code = strtoupper(Str::random(6));
            } while (Booking::query()->where('completion_code', $code)->exists());
            $booking->completion_code = $code;
            $booking->save();
        }

        $consultType = trim((string) ($bookingRequest->consultationDetailsArray()['type'] ?? ''));
        $this->createGoogleCalendarEvent($booking, $consultType !== '' ? $consultType : null);

        $this->linkRequestToBooking($bookingRequest, $booking);
        $this->sendConfirmationEmails($booking);
        app(BookingStripeFundsService::class)->syncBooking($booking);

        return $booking;
    }

    public function createBookingFromVivaPayment(
        BookingRequest $bookingRequest,
        int $orderCode,
        string $transactionId,
    ): Booking {
        $existing = Booking::query()->where('viva_order_code', $orderCode)->first();
        if ($existing) {
            $this->linkRequestToBooking($bookingRequest, $existing);

            return $existing;
        }

        if ($bookingRequest->booking_id) {
            $linked = Booking::query()->find($bookingRequest->booking_id);
            if ($linked) {
                return $linked;
            }
        }

        $bookingRequest->load(['tattoo', 'artist.userDetail', 'user']);

        $userDetail = $bookingRequest->artist?->userDetail;
        $tattoo = $bookingRequest->tattoo;
        if (!$userDetail || !$tattoo || !$bookingRequest->user) {
            throw new \RuntimeException('Booking request is missing required relations.');
        }

        app(GoogleCalendarBookingSyncService::class)->assertReadyForPayment($userDetail);

        $artistTimezone = $userDetail->timezone ?: 'UTC';
        $sessionRange = $this->firstClientRange($bookingRequest, 'session');
        if (!$sessionRange) {
            throw new \RuntimeException('Session date and time are required.');
        }

        [$sessionFrom, $sessionTo, $sessionDate] = $sessionRange;
        $sessionUtc = $this->slotRangeToUtc($sessionDate, $sessionFrom, $sessionTo, $artistTimezone);
        $guestSpot = $this->resolveGuestSpotForRequest($bookingRequest);
        $studioId = $guestSpot
            ? ($guestSpot->studio_id ? (int) $guestSpot->studio_id : null)
            : $this->resolveStudioIdForRequest($bookingRequest);
        if ($guestSpot && ! $guestSpot->containsBookableDate($sessionUtc['date'])) {
            throw new \RuntimeException('The selected session date is outside this guest spot.');
        }
        $exceptGuestSpotId = $guestSpot?->id ?: $this->guestSpotIdCoveringBookableDate(
            (int) $bookingRequest->artist_id,
            $sessionUtc['date'],
            $studioId
        );

        if ($this->artistLocalDateIsBlocked((int) $bookingRequest->artist_id, $sessionUtc['date'], $exceptGuestSpotId)) {
            throw new \RuntimeException('The selected session date is no longer available.');
        }

        $hasConsult = $bookingRequest->hasConsultation();
        $consultDate = null;
        $consultStartUtc = null;
        $consultEndUtc = null;
        $consultationTiming = null;

        if ($hasConsult) {
            $consultRange = $this->firstClientRange($bookingRequest, 'consult');
            if (!$consultRange) {
                throw new \RuntimeException('Consultation date and time are required.');
            }
            [$consultFrom, $consultTo, $consultDateYmd] = $consultRange;
            $consultUtc = $this->slotRangeToUtc($consultDateYmd, $consultFrom, $consultTo, $artistTimezone);
            if ($guestSpot && ! $guestSpot->containsBookableDate($consultUtc['date'])) {
                throw new \RuntimeException('The selected consultation date is outside this guest spot.');
            }
            $exceptConsultGuestSpotId = $guestSpot?->id ?: $this->guestSpotIdCoveringBookableDate(
                (int) $bookingRequest->artist_id,
                $consultUtc['date'],
                $studioId
            );

            if ($this->artistLocalDateIsBlocked((int) $bookingRequest->artist_id, $consultUtc['date'], $exceptConsultGuestSpotId)) {
                throw new \RuntimeException('The selected consultation date is no longer available.');
            }

            $consultDate = $consultUtc['date'];
            $consultStartUtc = $consultUtc['start_time_utc'];
            $consultEndUtc = $consultUtc['end_time_utc'];
            $consultationTiming = 'separate';
        }

        $clientPhone = $bookingRequest->user?->phone_number;
        $totals = $this->pricing->checkoutTotals($userDetail, (float) $tattoo->min_price, $clientPhone, $studioId);
        $workplaceDetails = $this->workplaceDetailsForRequest($bookingRequest, $studioId);

        $booking = Booking::create([
            'user_id' => $bookingRequest->user_id,
            'artist_user_id' => $bookingRequest->artist_id,
            'studio_id' => $studioId,
            'guest_spot_id' => $guestSpot?->id,
            'tattoo_id' => $tattoo->id,
            'booking_type' => 'flash',
            'custom_tattoo_details' => $workplaceDetails,
            'cancellation_window_hours' => CancellationService::hoursFromArtistWindow($userDetail->cancellation_window ?? '48h'),
            'booking_date' => $sessionUtc['date'],
            'start_time_utc' => $sessionUtc['start_time_utc'],
            'end_time_utc' => $sessionUtc['end_time_utc'],
            'timezone' => $artistTimezone,
            'has_consultation' => $hasConsult,
            'consultation_date' => $consultDate,
            'consultation_start_time_utc' => $consultStartUtc,
            'consultation_end_time_utc' => $consultEndUtc,
            'consultation_timing_type' => $consultationTiming,
            'status' => 'confirmed',
            'payment_provider' => 'viva_iris',
            'payment_intent_id' => null,
            'viva_order_code' => $orderCode,
            'viva_transaction_id' => $transactionId,
            'payment_status' => 'paid',
            'deposit_amount' => $totals['deposit'],
            'platform_fee' => $totals['platform_fee'],
            ...$totals['fee_snapshot'],
            'tax_amount' => $totals['tax_amount'],
            'tax_rate' => $totals['tax_rate'],
            'tax_country' => $totals['tax_country'],
            'tax_label' => $totals['tax_label'],
            'total_amount_paid' => $totals['total_due'],
            'currency' => 'EUR',
            'questions_answers' => is_array($bookingRequest->questions_answers)
                ? $bookingRequest->questions_answers
                : [],
            'notes' => trim($bookingRequest->additionalNotes()."\n\nManaged request: ".$bookingRequest->referenceLabel()),
        ]);

        if ($guestSpot && ! $booking->consumeGuestSpotCapacity($guestSpot)) {
            $booking->delete();
            throw new \RuntimeException('All guest spots are full.');
        }

        if (!$booking->completion_code) {
            do {
                $code = strtoupper(Str::random(6));
            } while (Booking::query()->where('completion_code', $code)->exists());
            $booking->completion_code = $code;
            $booking->save();
        }

        $consultType = trim((string) ($bookingRequest->consultationDetailsArray()['type'] ?? ''));
        $this->createGoogleCalendarEvent($booking, $consultType !== '' ? $consultType : null);

        $this->linkRequestToBooking($bookingRequest, $booking);
        $this->sendConfirmationEmails($booking);

        return $booking;
    }

    private function linkRequestToBooking(BookingRequest $bookingRequest, Booking $booking): void
    {
        if ($bookingRequest->status !== 'moved_to_booking' || (int) $bookingRequest->booking_id !== (int) $booking->id) {
            $bookingRequest->update([
                'status' => 'moved_to_booking',
                'booking_id' => $booking->id,
            ]);
        }

        app(StreamChatService::class)->attachBookingRequestChannel($bookingRequest, $booking);
    }

    private function sendConfirmationEmails(Booking $booking): void
    {
        $booking->load(['user', 'artist']);
        $clientEmail = (string) ($booking->user?->email ?? '');
        $artistEmail = (string) ($booking->artist?->email ?? '');

        if ($clientEmail !== '') {
            try {
                Mail::to($clientEmail)->send(new BookingConfirmationMail($booking, false));
            } catch (\Throwable $e) {
                Log::error('Failed to send client booking confirmation email (managed request)', [
                    'booking_id' => $booking->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if ($artistEmail !== '' && ArtistNotificationPreferences::allows(
            $booking->artist,
            ArtistNotificationPreferences::NEW_BOOKINGS
        )) {
            try {
                Mail::to($artistEmail)->send(new BookingConfirmationMail($booking, true, []));
            } catch (\Throwable $e) {
                Log::error('Failed to send artist booking notification email (managed request)', [
                    'booking_id' => $booking->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    private function createGoogleCalendarEvent(Booking $booking, ?string $consultationType = null): void
    {
        $calendarSync = app(GoogleCalendarBookingSyncService::class);

        try {
            $calendarSync->syncForBooking($booking, $consultationType);
        } catch (GoogleCalendarEventRequiredException $e) {
            $calendarSync->abortFailedCalendarBooking($booking, $e->getMessage());
            throw $e;
        }
    }

    private function resolveStudioIdForRequest(BookingRequest $bookingRequest): ?int
    {
        return ArtistStudioChoices::resolveStudiosTableIdFromBookingRequest($bookingRequest);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function workplaceDetailsForRequest(BookingRequest $bookingRequest, ?int $studioId): ?array
    {
        $details = [];
        $linkId = ArtistStudioChoices::resolveUserStudioLinkIdFromBookingRequest($bookingRequest);
        if ($linkId) {
            $details['user_studio_id'] = $linkId;
        }
        if ($studioId) {
            $details['studio_id'] = (int) $studioId;
        }
        $label = trim((string) $bookingRequest->clientStudioLabel());
        if ($label !== '') {
            $details['studio_label'] = $label;
        }

        return $details !== [] ? $details : null;
    }

    private function resolveGuestSpotForRequest(BookingRequest $bookingRequest): ?GuestSpot
    {
        $details = $this->consultationDetailsArray($bookingRequest);
        $id = (int) ($details['guest_spot_id'] ?? 0);
        if ($id <= 0) {
            return null;
        }

        return GuestSpot::query()
            ->whereKey($id)
            ->where('user_id', (int) $bookingRequest->artist_id)
            ->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function consultationDetailsArray(BookingRequest $bookingRequest): array
    {
        $details = $bookingRequest->consultation_details;
        if (is_string($details) && $details !== '') {
            $decoded = json_decode($details, true);
            $details = is_array($decoded) ? $decoded : [];
        }

        return is_array($details) ? $details : [];
    }
}
