<?php

namespace App\Http\Controllers\UserController;

use App\Exceptions\GoogleCalendarEventRequiredException;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreClientSelectedSlotsRequest;
use App\Models\Booking;
use App\Models\BookingRequest;
use App\Models\CustomRequest;
use App\Support\PaymentMethods;
use App\Support\MoneyCurrency;
use App\Services\ManagedRequestBookingService;
use App\Services\BookingCheckoutPricingService;
use App\Services\GoogleCalendarBookingSyncService;
use App\Services\VivaCheckoutService;
use App\Models\PendingVivaPayment;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Stripe\Exception\ApiErrorException;
use Stripe\PaymentIntent;
use Stripe\Stripe;

class RequestsController extends Controller
{
    public function __construct(
        private readonly BookingCheckoutPricingService $pricing,
        private readonly ManagedRequestBookingService $bookingService,
        private readonly VivaCheckoutService $vivaCheckout,
    ) {}

    public function index()
    {
        $requests = BookingRequest::query()
            ->with(['tattoo', 'artist.userDetail'])
            ->where('user_id', Auth::id())
            ->orderByDesc('created_at')
            ->get();

        $requestsPayload = $requests
            ->map(fn (BookingRequest $request) => $request->toUserPanelArray())
            ->values()
            ->all();

        $allCustomRequests = CustomRequest::query()
            ->with(['artist.userDetail', 'guestSpot'])
            ->where('user_id', Auth::id())
            ->orderByDesc('created_at')
            ->get();

        $customRequests = $allCustomRequests
            ->filter(fn (CustomRequest $request) => ! $request->is_guest)
            ->values();

        $guestRequests = $allCustomRequests
            ->filter(fn (CustomRequest $request) => (bool) $request->is_guest)
            ->values();

        $customRequestsPayload = $customRequests
            ->map(fn (CustomRequest $request) => $request->toUserPanelArray())
            ->values()
            ->all();

        $guestRequestsPayload = $guestRequests
            ->map(fn (CustomRequest $request) => $request->toUserPanelArray())
            ->values()
            ->all();

        // Prefer ?type= (artist-style chips). Legacy ?tab=custom|guest|design still works.
        $type = strtolower(trim((string) request()->query('type', '')));
        if ($type === '') {
            $legacyTab = strtolower(trim((string) request()->query('tab', '')));
            $type = in_array($legacyTab, ['design', 'custom', 'guest'], true) ? $legacyTab : 'all';
        }
        $initialType = in_array($type, ['design', 'custom', 'guest'], true) ? $type : 'all';

        $typeCounts = [
            'all' => $requests->count() + $customRequests->count() + $guestRequests->count(),
            'design' => $requests->count(),
            'custom' => $customRequests->count(),
            'guest' => $guestRequests->count(),
        ];

        return view('user.requests.index', [
            'requests' => $requests,
            'requestsPayload' => $requestsPayload,
            'customRequests' => $customRequests,
            'customRequestsPayload' => $customRequestsPayload,
            'guestRequests' => $guestRequests,
            'guestRequestsPayload' => $guestRequestsPayload,
            'initialType' => $initialType,
            'typeCounts' => $typeCounts,
        ]);
    }

    public function confirmTimes(BookingRequest $bookingRequest): View|RedirectResponse
    {
        $this->authorizeRequest($bookingRequest);

        if ($bookingRequest->isBooked()) {
            return redirect()->route('user.bookings.index')
                ->with('success', 'This request is already booked.');
        }

        if (!$bookingRequest->canAccessConfirmTimesPage()) {
            return redirect()->route('user.requests.index')
                ->with('error', 'This request is not ready for scheduling yet.');
        }

        if ($bookingRequest->clientHasSelectedTimes()) {
            $bookingRequest->update([
                'client_session_slots' => null,
                'client_consultation_slots' => null,
            ]);
            $bookingRequest->refresh();
        }

        return view('user.requests.confirm-times', $this->pickerViewData($bookingRequest));
    }

    public function storeConfirmedTimes(StoreClientSelectedSlotsRequest $request, BookingRequest $bookingRequest): RedirectResponse
    {
        $bookingRequest->update($request->normalizedPayload($bookingRequest));

        return redirect()
            ->route('user.requests.payment', $bookingRequest)
            ->with('success', 'Times saved. Complete payment to confirm your booking.');
    }

    public function payment(BookingRequest $bookingRequest): View|RedirectResponse
    {
        $this->authorizeRequest($bookingRequest);

        if ($bookingRequest->isBooked()) {
            return redirect()->route('user.bookings.index')
                ->with('success', 'Your booking is already confirmed.');
        }

        if (!$bookingRequest->canPay()) {
            if ($bookingRequest->canSelectTimes()) {
                return redirect()->route('user.requests.confirm-times', $bookingRequest);
            }

            return redirect()->route('user.requests.index')
                ->with('error', 'Please choose your appointment times before paying.');
        }

        $bookingRequest->load(['tattoo', 'artist.userDetail']);
        $userDetail = $bookingRequest->artist?->userDetail;
        $tattoo = $bookingRequest->tattoo;

        if (!$userDetail || !$tattoo) {
            abort(404);
        }

        $minPrice = (float) ($tattoo->min_price ?? 0);
        $maxPrice = (float) ($tattoo->max_price ?? 0);
        $clientPhone = Auth::user()?->phone_number;
        $totals = $this->pricing->checkoutTotals($userDetail, $minPrice, $clientPhone, app(\App\Services\ManagedRequestBookingService::class)->studioIdForRequest($bookingRequest));
        $deposit = (float) $totals['deposit'];
        $minBalance = max(0, $minPrice - $deposit);
        $maxBalance = max(0, $maxPrice - $deposit);

        $showConsultRow = $bookingRequest->requiresConsultationPick();
        $sessionDateTime = $bookingRequest->clientSlotSummary('session') ?? '—';
        $consultDateTime = $showConsultRow
            ? ($bookingRequest->clientSlotSummary('consult') ?? '—')
            : null;

        return view('user.requests.payment', [
            'bookingRequest' => $bookingRequest,
            'userDetail' => $userDetail,
            'artistName' => $bookingRequest->artistDisplayName(),
            'designTitle' => (string) ($tattoo->title ?? 'Design'),
            'totals' => $totals,
            'stripePublishableKey' => env('STRIPE_KEY', ''),
            'showIrisTab' => PaymentMethods::showIrisTab($userDetail, Auth::user()?->phone_number),
            'artistSupportsIris' => PaymentMethods::isGreekArtist($userDetail),
            'showConsultRow' => $showConsultRow,
            'sessionDateTimeLabel' => $showConsultRow ? 'Tattoo Date & Time' : 'Date & Time',
            'sessionDateTime' => $sessionDateTime,
            'consultDateTime' => $consultDateTime,
            'durationLabel' => $bookingRequest->checkoutDurationLabel($userDetail),
            'sizeLabel' => $bookingRequest->checkoutSizeLabel(),
            'priceEstimateLabel' => $bookingRequest->priceLabel(),
            'depositLabel' => $bookingRequest->checkoutDepositLabel($totals['deposit_meta']),
            'balanceLabel' => MoneyCurrency::format($minBalance, $bookingRequest->currencyCode())
                .' - '.MoneyCurrency::format($maxBalance, $bookingRequest->currencyCode()),
            'currencyCode' => $bookingRequest->currencyCode(),
            'currencySymbol' => MoneyCurrency::symbol($bookingRequest->currencyCode()),
        ]);
    }

    public function createPaymentIntent(Request $request, BookingRequest $bookingRequest): JsonResponse
    {
        $this->authorizeRequest($bookingRequest);

        if (!$bookingRequest->canPay()) {
            return response()->json(['message' => 'This request is not ready for payment.'], 422);
        }

        $request->validate([
            'cardholder_name' => ['required', 'string', 'max:255'],
        ]);

        $bookingRequest->load(['tattoo', 'artist.userDetail']);
        $userDetail = $bookingRequest->artist?->userDetail;
        $tattoo = $bookingRequest->tattoo;

        if (!$userDetail || !$tattoo) {
            return response()->json(['message' => 'Artist or design not found.'], 404);
        }

        try {
            app(GoogleCalendarBookingSyncService::class)->assertReadyForPayment($userDetail);
        } catch (GoogleCalendarEventRequiredException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        $stripeSecret = env('STRIPE_SECRET');
        if (!$stripeSecret) {
            return response()->json(['message' => 'Stripe is not configured.'], 500);
        }

        $totals = $this->pricing->checkoutTotals($userDetail, (float) $tattoo->min_price, Auth::user()?->phone_number, app(\App\Services\ManagedRequestBookingService::class)->studioIdForRequest($bookingRequest));
        $currencyCode = $bookingRequest->currencyCode();
        $amountCents = MoneyCurrency::toStripeAmount((float) $totals['total_due'], $currencyCode);

        if ($amountCents < 50) {
            return response()->json(['message' => 'Payment amount is too small.'], 422);
        }

        try {
            Stripe::setApiKey($stripeSecret);

            $intent = PaymentIntent::create([
                'amount' => $amountCents,
                'currency' => strtolower($currencyCode),
                'automatic_payment_methods' => [
                    'enabled' => true,
                    'allow_redirects' => 'always',
                ],
                'metadata' => [
                    'booking_request_id' => (string) $bookingRequest->id,
                    'user_id' => (string) $bookingRequest->user_id,
                    'artist_user_id' => (string) $bookingRequest->artist_id,
                    'tattoo_design_id' => (string) $tattoo->id,
                    'flow' => 'managed_request',
                    'cardholder_name' => $request->input('cardholder_name'),
                    'tax_amount' => (string) $totals['tax_amount'],
                    'tax_label' => (string) ($totals['tax_label'] ?? ''),
                ],
            ]);

            return response()->json([
                'client_secret' => $intent->client_secret,
                'payment_intent_id' => $intent->id,
                'amount_cents' => $amountCents,
                'currency' => strtolower($currencyCode),
            ]);
        } catch (ApiErrorException $e) {
            return response()->json([
                'message' => $e->getMessage() ?: 'Unable to initialize payment.',
            ], 422);
        }
    }

    public function confirmPayment(Request $request, BookingRequest $bookingRequest): JsonResponse
    {
        $this->authorizeRequest($bookingRequest);

        $validated = $request->validate([
            'payment_intent_id' => ['required', 'string'],
        ]);

        if ($bookingRequest->isBooked() && $bookingRequest->booking_id) {
            $booking = Booking::query()->find($bookingRequest->booking_id);

            return response()->json([
                'saved' => true,
                'booking_id' => $booking?->id,
                'booking_reference' => $booking
                    ? '#INK-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT)
                    : null,
                'redirect_url' => route('user.bookings.index'),
            ]);
        }

        $stripeSecret = env('STRIPE_SECRET');
        if (!$stripeSecret) {
            return response()->json(['message' => 'Stripe is not configured.'], 500);
        }

        try {
            Stripe::setApiKey($stripeSecret);
            $intent = PaymentIntent::retrieve($validated['payment_intent_id']);

            if (!$intent || $intent->status !== 'succeeded') {
                return response()->json(['message' => 'Payment is not completed.'], 422);
            }

            if ((int) ($intent->metadata['booking_request_id'] ?? 0) !== (int) $bookingRequest->id) {
                return response()->json(['message' => 'Payment does not match this request.'], 422);
            }

            $booking = $this->bookingService->createBookingFromRequest($bookingRequest, $intent);

            return response()->json([
                'saved' => true,
                'booking_id' => $booking->id,
                'booking_reference' => '#INK-'.str_pad((string) $booking->id, 6, '0', STR_PAD_LEFT),
                'redirect_url' => route('user.bookings.index'),
            ]);
        } catch (GoogleCalendarEventRequiredException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Managed request payment confirm failed', [
                'booking_request_id' => $bookingRequest->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => $e->getMessage() ?: 'Unable to complete booking.',
            ], 422);
        }
    }

    public function createVivaOrder(BookingRequest $bookingRequest): JsonResponse
    {
        $this->authorizeRequest($bookingRequest);

        if (! $bookingRequest->canPay()) {
            return response()->json(['message' => 'This request is not ready for payment.'], 422);
        }

        try {
            $bookingRequest->loadMissing(['artist.userDetail']);
            app(GoogleCalendarBookingSyncService::class)->assertReadyForPayment($bookingRequest->artist?->userDetail);
            $order = $this->vivaCheckout->createOrReuseOrderForBookingRequest(
                $bookingRequest,
                Auth::user(),
            );

            return response()->json($order);
        } catch (GoogleCalendarEventRequiredException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            Log::error('Viva order create failed (managed request)', [
                'booking_request_id' => $bookingRequest->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'message' => $e->getMessage() ?: 'Unable to start IRIS payment.',
            ], 422);
        }
    }

    public function vivaPaymentStatus(Request $request, BookingRequest $bookingRequest): JsonResponse
    {
        $this->authorizeRequest($bookingRequest);

        $orderCode = $request->query('order_code');
        $pending = PendingVivaPayment::query()
            ->where('flow', PendingVivaPayment::FLOW_MANAGED_REQUEST)
            ->where('reference_id', $bookingRequest->id)
            ->when($orderCode, fn ($q) => $q->where('viva_order_code', $orderCode))
            ->latest('id')
            ->first();

        if (! $pending) {
            return response()->json(['status' => 'not_found'], 404);
        }

        return response()->json(
            $this->vivaCheckout->statusPayload($pending, route('user.bookings.index'))
        );
    }

    private function authorizeRequest(BookingRequest $bookingRequest): void
    {
        if ((int) $bookingRequest->user_id !== (int) Auth::id()) {
            abort(403);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function pickerViewData(BookingRequest $bookingRequest): array
    {
        $bookingRequest->load(['tattoo', 'artist.userDetail']);
        $offeredConsult = $bookingRequest->offeredSlotsMapForPicker('consult');
        $offeredSession = $bookingRequest->offeredSlotsMapForPicker('session');

        return [
            'bookingRequest' => $bookingRequest,
            'hasConsult' => $bookingRequest->requiresConsultationPick(),
            'offeredConsult' => $offeredConsult,
            'offeredSession' => $offeredSession,
            'initialPicker' => $bookingRequest->initialPickerMonthFromSlots($offeredConsult, $offeredSession),
            'todayYmd' => now()->format('Y-m-d'),
            'canPay' => false,
            'savedSelections' => [
                'consult' => null,
                'session' => null,
            ],
        ];
    }

    private function slotSummaryLine(BookingRequest $bookingRequest, string $kind): ?string
    {
        $range = $this->bookingService->firstClientRange($bookingRequest, $kind);
        if (!$range) {
            return null;
        }

        [$from, $to, $date] = $range;

        return $bookingRequest->formatTimeRangeLabel($from, $to).' · '.
            Carbon::createFromFormat('Y-m-d', $date)->format('l, M j, Y');
    }
}
