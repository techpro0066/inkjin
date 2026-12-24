<?php

namespace App\Services;

use App\Exceptions\GoogleCalendarEventRequiredException;
use App\Mail\BookingConfirmationMail;
use App\Models\Booking;
use App\Models\CustomRequest;
use App\Models\StudioRequest;
use App\Services\CancellationService;
use App\Support\ArtistNotificationPreferences;
use App\Support\MoneyCurrency;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Stripe\PaymentIntent;

class CustomRequestBookingService
{
    public function __construct(
        private readonly ManagedRequestBookingService $managedBooking = new ManagedRequestBookingService,
        private readonly BookingCheckoutPricingService $pricing = new BookingCheckoutPricingService,
    ) {}

    /**
     * @return array{0: string, 1: string, 2: string}|null [from, to, date]
     */
    public function firstClientRange(CustomRequest $customRequest, string $kind = 'session'): ?array
    {
        $raw = $kind === 'consult'
            ? $customRequest->client_consultation_slots
            : $customRequest->client_session_slots;

        $slots = $customRequest->normalizedArtistSlots($raw);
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

    /**
     * @return array{0: string, 1: string, 2: string}|null [from, to, date]
     * @deprecated Use firstClientRange($customRequest, 'session')
     */
    public function firstClientSessionRange(CustomRequest $customRequest): ?array
    {
        return $this->firstClientRange($customRequest, 'session');
    }

    public function createBookingFromCustomRequest(CustomRequest $customRequest, PaymentIntent $intent): Booking
    {
        $existing = Booking::query()->where('payment_intent_id', $intent->id)->first();
        if ($existing) {
            $this->linkCustomRequestToBooking($customRequest, $existing);
            $this->ensureBookingStudioLink($customRequest, $existing);

            return $existing;
        }

        if ($customRequest->booking_id) {
            $linked = Booking::query()->find($customRequest->booking_id);
            if ($linked) {
                $this->ensureBookingStudioLink($customRequest, $linked);

                return $linked;
            }
        }

        $customRequest->load(['artist.userDetail', 'user']);
        $userDetail = $customRequest->artist?->userDetail;
        if (!$userDetail || !$customRequest->user) {
            throw new \RuntimeException('Custom request is missing required relations.');
        }

        if (strtolower((string) $intent->currency) !== strtolower($customRequest->currencyCode())) {
            throw new \RuntimeException('Payment currency does not match this request.');
        }

        app(GoogleCalendarBookingSyncService::class)->assertReadyForPayment($userDetail);

        $sessionRange = $this->firstClientRange($customRequest, 'session');
        if (!$sessionRange) {
            throw new \RuntimeException('Session date and time are required.');
        }

        $artistTimezone = $userDetail->timezone ?: 'UTC';
        [$sessionFrom, $sessionTo, $sessionDate] = $sessionRange;
        $sessionUtc = $this->managedBooking->slotRangeToUtc($sessionDate, $sessionFrom, $sessionTo, $artistTimezone);

        if ($this->managedBooking->artistLocalDateIsBlocked(
            (int) $customRequest->artist_id,
            $sessionUtc['date'],
            $this->exceptGuestSpotIdForCustomRequest($customRequest, $sessionUtc['date'])
        )) {
            throw new \RuntimeException('The selected session date is no longer available.');
        }

        $hasConsult = $customRequest->autoRequiresConsultation();
        $consultDate = null;
        $consultStartUtc = null;
        $consultEndUtc = null;
        $consultationTiming = null;

        if ($hasConsult) {
            $consultRange = $this->firstClientRange($customRequest, 'consult');
            if (!$consultRange) {
                throw new \RuntimeException('Consultation date and time are required.');
            }

            [$consultFrom, $consultTo, $consultDateYmd] = $consultRange;
            $consultUtc = $this->managedBooking->slotRangeToUtc($consultDateYmd, $consultFrom, $consultTo, $artistTimezone);

            if ($this->managedBooking->artistLocalDateIsBlocked(
                (int) $customRequest->artist_id,
                $consultUtc['date'],
                $this->exceptGuestSpotIdForCustomRequest($customRequest, $consultUtc['date'])
            )) {
                throw new \RuntimeException('The selected consultation date is no longer available.');
            }

            $consultDate = $consultUtc['date'];
            $consultStartUtc = $consultUtc['start_time_utc'];
            $consultEndUtc = $consultUtc['end_time_utc'];
            $consultationTiming = $customRequest->autoConsultationTiming();
        }

        $quotePrice = $customRequest->checkoutPriceAmount();
        $clientPhone = $customRequest->user?->phone_number;
        $totals = $this->pricing->checkoutTotals($userDetail, $quotePrice, $clientPhone, $this->studioIdForCustomRequest($customRequest));
        $processingFee = app(StripeProcessingFeeService::class)
            ->amountForPaymentIntent($intent);
        $guestSpotConsumed = $this->consumeGuestSpotForPayment($customRequest);
        $studioRequest = $this->linkedStudioRequest($customRequest);
        $tattooDetails = $this->customTattooDetailsPayload($customRequest, $guestSpotConsumed, $studioRequest);
        $bookingStudioId = $studioRequest?->studio_id
            ?? ($tattooDetails['studio_id'] ?? null);

        $booking = Booking::create([
            'user_id' => $customRequest->user_id,
            'artist_user_id' => $customRequest->artist_id,
            'studio_id' => $bookingStudioId,
            'tattoo_id' => null,
            'booking_type' => 'custom',
            'custom_tattoo_details' => $tattooDetails,
            'cancellation_window_hours' => CancellationService::hoursFromArtistWindow($userDetail->cancellation_window ?? '48h'),
            'booking_date' => $sessionUtc['date'],
            'start_time_utc' => $sessionUtc['start_time_utc'],
            'end_time_utc' => $sessionUtc['end_time_utc'],
            'timezone' => $artistTimezone,
            'has_consultation' => $hasConsult,
            'consultation_date' => $consultDate,
            'consultation_start_time_utc' => $consultStartUtc,
            'consultation_end_time_utc' => $consultEndUtc,
            'consultation_timing_type' => $hasConsult ? $consultationTiming : null,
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
            'questions_answers' => is_array($customRequest->questions_answers)
                ? $customRequest->questions_answers
                : [],
            'notes' => trim(
                (string) ($customRequest->anything_else_notes ?? '')."\n\nCustom request: ".$customRequest->referenceLabel()
            ),
        ]);

        if (!$booking->completion_code) {
            do {
                $code = strtoupper(Str::random(6));
            } while (Booking::query()->where('completion_code', $code)->exists());
            $booking->completion_code = $code;
            $booking->save();
        }

        $this->createGoogleCalendarEvent($booking);

        $this->linkCustomRequestToBooking($customRequest, $booking, $studioRequest);
        $this->sendConfirmationEmails($booking);
        app(BookingStripeFundsService::class)->syncBooking($booking);

        return $booking;
    }

    public function createBookingFromVivaPayment(
        CustomRequest $customRequest,
        int $orderCode,
        string $transactionId,
    ): Booking {
        $existing = Booking::query()->where('viva_order_code', $orderCode)->first();
        if ($existing) {
            $this->linkCustomRequestToBooking($customRequest, $existing);
            $this->ensureBookingStudioLink($customRequest, $existing);

            return $existing;
        }

        if ($customRequest->booking_id) {
            $linked = Booking::query()->find($customRequest->booking_id);
            if ($linked) {
                $this->ensureBookingStudioLink($customRequest, $linked);

                return $linked;
            }
        }

        $customRequest->load(['artist.userDetail', 'user']);
        $userDetail = $customRequest->artist?->userDetail;
        if (!$userDetail || !$customRequest->user) {
            throw new \RuntimeException('Custom request is missing required relations.');
        }

        app(GoogleCalendarBookingSyncService::class)->assertReadyForPayment($userDetail);

        $sessionRange = $this->firstClientRange($customRequest, 'session');
        if (!$sessionRange) {
            throw new \RuntimeException('Session date and time are required.');
        }

        $artistTimezone = $userDetail->timezone ?: 'UTC';
        [$sessionFrom, $sessionTo, $sessionDate] = $sessionRange;
        $sessionUtc = $this->managedBooking->slotRangeToUtc($sessionDate, $sessionFrom, $sessionTo, $artistTimezone);

        if ($this->managedBooking->artistLocalDateIsBlocked(
            (int) $customRequest->artist_id,
            $sessionUtc['date'],
            $this->exceptGuestSpotIdForCustomRequest($customRequest, $sessionUtc['date'])
        )) {
            throw new \RuntimeException('The selected session date is no longer available.');
        }

        $hasConsult = $customRequest->autoRequiresConsultation();
        $consultDate = null;
        $consultStartUtc = null;
        $consultEndUtc = null;
        $consultationTiming = null;

        if ($hasConsult) {
            $consultRange = $this->firstClientRange($customRequest, 'consult');
            if (!$consultRange) {
                throw new \RuntimeException('Consultation date and time are required.');
            }

            [$consultFrom, $consultTo, $consultDateYmd] = $consultRange;
            $consultUtc = $this->managedBooking->slotRangeToUtc($consultDateYmd, $consultFrom, $consultTo, $artistTimezone);

            if ($this->managedBooking->artistLocalDateIsBlocked(
                (int) $customRequest->artist_id,
                $consultUtc['date'],
                $this->exceptGuestSpotIdForCustomRequest($customRequest, $consultUtc['date'])
            )) {
                throw new \RuntimeException('The selected consultation date is no longer available.');
            }

            $consultDate = $consultUtc['date'];
            $consultStartUtc = $consultUtc['start_time_utc'];
            $consultEndUtc = $consultUtc['end_time_utc'];
            $consultationTiming = $customRequest->autoConsultationTiming();
        }

        $quotePrice = $customRequest->checkoutPriceAmount();
        $clientPhone = $customRequest->user?->phone_number;
        $totals = $this->pricing->checkoutTotals($userDetail, $quotePrice, $clientPhone, $this->studioIdForCustomRequest($customRequest));
        $guestSpotConsumed = $this->consumeGuestSpotForPayment($customRequest);
        $studioRequest = $this->linkedStudioRequest($customRequest);
        $tattooDetails = $this->customTattooDetailsPayload($customRequest, $guestSpotConsumed, $studioRequest);
        $bookingStudioId = $studioRequest?->studio_id
            ?? ($tattooDetails['studio_id'] ?? null);

        $booking = Booking::create([
            'user_id' => $customRequest->user_id,
            'artist_user_id' => $customRequest->artist_id,
            'studio_id' => $bookingStudioId,
            'tattoo_id' => null,
            'booking_type' => 'custom',
            'custom_tattoo_details' => $tattooDetails,
            'cancellation_window_hours' => CancellationService::hoursFromArtistWindow($userDetail->cancellation_window ?? '48h'),
            'booking_date' => $sessionUtc['date'],
            'start_time_utc' => $sessionUtc['start_time_utc'],
            'end_time_utc' => $sessionUtc['end_time_utc'],
            'timezone' => $artistTimezone,
            'has_consultation' => $hasConsult,
            'consultation_date' => $consultDate,
            'consultation_start_time_utc' => $consultStartUtc,
            'consultation_end_time_utc' => $consultEndUtc,
            'consultation_timing_type' => $hasConsult ? $consultationTiming : null,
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
            'questions_answers' => is_array($customRequest->questions_answers)
                ? $customRequest->questions_answers
                : [],
            'notes' => trim(
                (string) ($customRequest->anything_else_notes ?? '')."\n\nCustom request: ".$customRequest->referenceLabel()
            ),
        ]);

        if (!$booking->completion_code) {
            do {
                $code = strtoupper(Str::random(6));
            } while (Booking::query()->where('completion_code', $code)->exists());
            $booking->completion_code = $code;
            $booking->save();
        }

        $this->createGoogleCalendarEvent($booking);

        $this->linkCustomRequestToBooking($customRequest, $booking, $studioRequest);
        $this->sendConfirmationEmails($booking);

        return $booking;
    }

    private function exceptGuestSpotIdForCustomRequest(CustomRequest $customRequest, string $ymd): ?int
    {
        if ($customRequest->isGuestRequest() && $customRequest->guest_id) {
            return (int) $customRequest->guest_id;
        }

        return $this->managedBooking->guestSpotIdCoveringBookableDate(
            (int) $customRequest->artist_id,
            $ymd,
            null
        );
    }

    private function linkCustomRequestToBooking(
        CustomRequest $customRequest,
        Booking $booking,
        ?StudioRequest $studioRequest = null,
    ): void {
        if ($customRequest->status !== 'moved_to_booking' || (int) $customRequest->booking_id !== (int) $booking->id) {
            $customRequest->update([
                'status' => 'moved_to_booking',
                'booking_id' => $booking->id,
            ]);
        }

        $this->linkStudioRequestToBooking($customRequest, $booking, $studioRequest);
        app(StreamChatService::class)->attachCustomRequestChannel($customRequest, $booking);
    }

    /**
     * studios.id the custom request's booking happens at, in the same order the booking's
     * studio_id is set: the studio page request, then the studio the client picked, then the guest
     * spot's studio. Used before payment, so the fee follows that studio's plan.
     */
    public function studioIdForCustomRequest(CustomRequest $customRequest): ?int
    {
        $studioRequest = $this->linkedStudioRequest($customRequest);
        if ($studioRequest?->studio_id) {
            return (int) $studioRequest->studio_id;
        }

        if ($customRequest->selectedStudioId()) {
            $studiosTableId = \App\Support\ArtistStudioChoices::resolveStudiosTableIdFromPayload(
                (int) $customRequest->artist_id,
                ['questions_answers' => is_array($customRequest->questions_answers) ? $customRequest->questions_answers : []]
            );
            if ($studiosTableId) {
                return (int) $studiosTableId;
            }
        }

        if ($customRequest->isGuestRequest()) {
            $spotStudio = (int) ($customRequest->guestSpot()->value('studio_id') ?? 0);

            return $spotStudio > 0 ? $spotStudio : null;
        }

        return null;
    }

    private function linkedStudioRequest(CustomRequest $customRequest): ?StudioRequest
    {
        return StudioRequest::query()
            ->where('custom_request_id', $customRequest->id)
            ->orderByDesc('id')
            ->first();
    }

    private function ensureBookingStudioLink(CustomRequest $customRequest, Booking $booking): void
    {
        $studioRequest = $this->linkedStudioRequest($customRequest);
        if (! $studioRequest) {
            return;
        }

        if (empty($booking->studio_id) && ! empty($studioRequest->studio_id)) {
            $details = is_array($booking->custom_tattoo_details) ? $booking->custom_tattoo_details : [];
            $details['from_studio_page'] = true;
            $details['studio_request_id'] = $studioRequest->id;
            $details['studio_id'] = (int) $studioRequest->studio_id;
            $booking->forceFill([
                'studio_id' => $studioRequest->studio_id,
                'custom_tattoo_details' => $details,
            ])->save();
        }

        $this->linkStudioRequestToBooking($customRequest, $booking, $studioRequest);
    }

    private function linkStudioRequestToBooking(
        CustomRequest $customRequest,
        Booking $booking,
        ?StudioRequest $studioRequest = null,
    ): void {
        $studioRequest ??= $this->linkedStudioRequest($customRequest);
        if (! $studioRequest) {
            return;
        }

        $updates = [];
        if ((int) ($studioRequest->booking_id ?? 0) !== (int) $booking->id) {
            $updates['booking_id'] = $booking->id;
        }
        if ($studioRequest->status !== StudioRequest::STATUS_MOVED_TO_BOOKING) {
            $updates['status'] = StudioRequest::STATUS_MOVED_TO_BOOKING;
        }
        if ($updates !== []) {
            $studioRequest->forceFill($updates)->save();
        }
    }

    private function consumeGuestSpotForPayment(CustomRequest $customRequest): bool
    {
        return app(GuestSpotHoldService::class)->convertHoldOnPayment($customRequest);
    }

    /**
     * @return array<string, mixed>
     */
    private function customTattooDetailsPayload(
        CustomRequest $customRequest,
        bool $guestSpotConsumed,
        ?StudioRequest $studioRequest = null,
    ): array {
        $details = [
            'custom_request_id' => $customRequest->id,
            'reference' => $customRequest->referenceLabel(),
            'estimated_price' => (float) $customRequest->estimated_price,
            'estimated_time' => $customRequest->estimated_time,
            'number_of_sessions' => $customRequest->number_of_sessions,
        ];

        if ($studioRequest) {
            $details['from_studio_page'] = true;
            $details['studio_request_id'] = $studioRequest->id;
            $details['studio_id'] = (int) $studioRequest->studio_id;
        }

        $userStudioId = $customRequest->selectedStudioId();
        if ($userStudioId) {
            $details['user_studio_id'] = $userStudioId;
            $studiosTableId = \App\Support\ArtistStudioChoices::resolveStudiosTableIdFromPayload(
                (int) $customRequest->artist_id,
                ['questions_answers' => is_array($customRequest->questions_answers) ? $customRequest->questions_answers : []]
            );
            if ($studiosTableId) {
                $details['studio_id'] = $studiosTableId;
            }
        }

        if ($customRequest->isGuestRequest()) {
            $details['is_guest'] = true;
            $details['guest_id'] = (int) $customRequest->guest_id;
            $details['guest_spot_consumed'] = $guestSpotConsumed;
            $details['studio_label'] = $customRequest->clientStudioLabel();
            $details['studio_location_lines'] = $customRequest->clientStudioLocationLines();
            $details['google_maps_link'] = $customRequest->clientGoogleMapsLink();
        } else {
            $details['studio_label'] = $customRequest->clientStudioLabel();
            $details['studio_location_lines'] = $customRequest->clientStudioLocationLines();
            $details['google_maps_link'] = $customRequest->clientGoogleMapsLink();
        }

        return $details;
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
                Log::error('Failed to send client booking confirmation email (custom request)', [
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
                Log::error('Failed to send artist booking notification email (custom request)', [
                    'booking_id' => $booking->id,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }

    private function createGoogleCalendarEvent(Booking $booking): void
    {
        $calendarSync = app(GoogleCalendarBookingSyncService::class);

        try {
            $calendarSync->syncForBooking($booking);
        } catch (GoogleCalendarEventRequiredException $e) {
            $calendarSync->abortFailedCalendarBooking($booking, $e->getMessage());
            throw $e;
        }
    }
}
