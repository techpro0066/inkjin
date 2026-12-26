<?php

namespace App\Http\Controllers;

use App\Exceptions\GoogleCalendarEventRequiredException;
use App\Models\ArtistDesign;
use App\Models\ArtistFaq;
use App\Models\BalanceCollection;
use App\Models\Booking;
use App\Models\CustomRequest;
use App\Models\PaymentLink;
use App\Models\Placement;
use App\Models\Portfolio;
use App\Models\QuestionSorting;
use App\Models\Style;
use App\Models\User;
use App\Models\UserDetail;
use App\Services\ArtistDashboardService;
use App\Services\ArtistPayoutService;
use App\Services\BalanceCollectionCheckoutService;
use App\Services\BookingCalendarAvailabilityService;
use App\Services\PaymentLinkCheckoutService;
use App\Services\PublicBookingEmailVerificationService;
use App\Support\ArtistPolicyCopy;
use App\Support\MoneyCurrency;
use App\Support\PageLook;
use App\Support\PaymentMethods;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ArtistDashboardController extends Controller
{
    public function __construct(
        private ArtistDashboardService $dashboardService,
        private ArtistPayoutService $payoutService,
    ) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $needsWeeklyAvailabilitySetup = $user && ! $user->hasWeeklyAvailabilitySlots();

        $recentCustomRequests = CustomRequest::query()
            ->with(['user'])
            ->where('artist_id', Auth::id())
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        $pendingCustomRequestsCount = CustomRequest::query()
            ->where('artist_id', Auth::id())
            ->where('status', 'pending')
            ->count();

        $dashboard = $this->dashboardService->buildForArtist((int) Auth::id());
        $userDetail = $user?->userDetail;
        $showCustomizePageNotice = $userDetail && ! $userDetail->customize_page_notice_dismissed;
        $canCreatePaymentLinks = $user && ! $user->isDeactivated() && $userDetail
            ? $this->payoutService->canAcceptClientPayments($userDetail)
            : false;
        $schedulingType = $userDetail?->scheduling_type ?? '';
        $isAutoScheduling = $schedulingType === 'auto';
        $paymentLinksBlockedMessage = $canCreatePaymentLinks || ! $userDetail
            ? null
            : ($user?->isDeactivated()
                ? $user->paymentLinkCreationBlockedMessage()
                : $this->payoutService->clientPaymentsBlockedMessage($userDetail));

        $artistId = (int) Auth::id();
        $hasPortfolio = Portfolio::query()->where('user_id', $artistId)->exists();
        $hasFlashDesign = ArtistDesign::query()->where('user_id', $artistId)->exists();
        $hasFaq = ArtistFaq::query()->where('user_id', $artistId)->exists();
        $hasTaglineAndBio = $userDetail
            && trim((string) ($userDetail->personal_page_tagline ?? '')) !== ''
            && trim((string) ($userDetail->personal_page_description ?? '')) !== '';
        $hasCustomizedAppearance = $userDetail
            ? PageLook::hasCustomizedAppearance($userDetail)
            : false;

        return view('artist.dashboard', [
            'needsWeeklyAvailabilitySetup' => $needsWeeklyAvailabilitySetup,
            'showCustomizePageNotice' => $showCustomizePageNotice,
            'showWelcomePopup' => $userDetail && $userDetail->welcome_seen_at === null,
            'canCreatePaymentLinks' => $canCreatePaymentLinks,
            'isAutoScheduling' => $isAutoScheduling,
            'paymentLinksBlockedMessage' => $paymentLinksBlockedMessage,
            'recentCustomRequests' => $recentCustomRequests,
            'pendingCustomRequestsCount' => $pendingCustomRequestsCount,
            'dashboardStats' => $dashboard['stats'],
            'recentBookings' => $dashboard['recent_bookings'],
            'profileChecklist' => [
                'stripe' => $canCreatePaymentLinks,
                'hours' => ! $needsWeeklyAvailabilitySetup,
                'books_open' => ! ($userDetail && ($userDetail->availability_status ?? '') === 'closed'),
                'portfolio' => $hasPortfolio,
                'flash' => $hasFlashDesign,
                'tagline_bio' => (bool) $hasTaglineAndBio,
                'faq' => $hasFaq,
                'banner' => $hasCustomizedAppearance,
                'instagram_bio' => (bool) ($userDetail?->instagram_bio_added_at),
            ],
        ]);
    }

    public function markWelcomeSeen(Request $request): JsonResponse
    {
        $userDetail = $request->user()?->userDetail;
        if ($userDetail && $userDetail->welcome_seen_at === null) {
            $userDetail->forceFill(['welcome_seen_at' => now()])->save();
        }

        return response()->json(['success' => true]);
    }

    public function markInstagramBioAdded(Request $request): JsonResponse
    {
        $userDetail = $request->user()?->userDetail;
        if ($userDetail && $userDetail->instagram_bio_added_at === null) {
            $userDetail->forceFill(['instagram_bio_added_at' => now()])->save();
        }

        return response()->json(['success' => true]);
    }

    private function rejectIfCannotCreatePaymentLinks(): ?JsonResponse
    {
        $user = Auth::user();
        if ($user?->isDeactivated()) {
            return response()->json([
                'success' => false,
                'message' => $user->paymentLinkCreationBlockedMessage(),
            ], 422);
        }

        $userDetail = $user?->userDetail;
        if (! $userDetail || $this->payoutService->canAcceptClientPayments($userDetail)) {
            return null;
        }

        return response()->json([
            'success' => false,
            'message' => $this->payoutService->clientPaymentsBlockedMessage($userDetail),
        ], 422);
    }

    public function validatePaymentLink(Request $request): JsonResponse
    {
        if ($response = $this->rejectIfCannotCreatePaymentLinks()) {
            return $response;
        }

        $validator = $this->makePaymentLinkValidator($request);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'preview' => $this->paymentLinkPreview($request),
        ]);
    }

    public function storePaymentLink(Request $request): JsonResponse
    {
        if ($response = $this->rejectIfCannotCreatePaymentLinks()) {
            return $response;
        }

        $validator = $this->makePaymentLinkValidator($request);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $payload = $this->normalizedPaymentLinkData($request);
        $currencyCode = MoneyCurrency::code(Auth::user()?->userDetail?->currency);
        $code = $this->generatePaymentLinkCode();
        $url = route('public.payment-link', ['code' => $code]);
        $displayUrl = preg_replace('#^https?://#', '', $url) ?? $url;
        $clientMessage = $this->buildClientMessage($payload, $url, $currencyCode);

        $paymentLink = PaymentLink::query()->create([
            'artist_id' => Auth::id(),
            'status' => PaymentLink::STATUS_ACTIVE,
            'code' => $code,
            'url' => $url,
            'amount' => $payload['amount'],
            'payment_type' => $payload['payment_type'],
            'title' => $payload['title'],
            'date_time' => $payload['date_time'],
            'session_duration' => $payload['session_duration'],
            'total_price' => $payload['total_price'],
            'due_amount' => $payload['due_amount'],
            'expires' => $payload['expires'],
            'expires_at' => $payload['expires_at'],
            'client_message' => $clientMessage,
            'scheduling_type' => $payload['scheduling_type'],
        ]);

        $summaryParts = [MoneyCurrency::format((float) $payload['amount'], $currencyCode)];
        if ($payload['date_time_formatted']) {
            $summaryParts[] = $payload['date_time_formatted'];
        }
        $summaryParts[] = $payload['session_duration_label'];

        return response()->json([
            'success' => true,
            'payment_link' => [
                'id' => $paymentLink->id,
                'title' => $payload['title'],
                'summary' => implode(' · ', $summaryParts),
                'url' => $url,
                'display_url' => $displayUrl,
                'client_message' => $clientMessage,
                'amount_formatted' => MoneyCurrency::format((float) $payload['amount'], $currencyCode),
                'expires' => $payload['expires'],
            ],
        ]);
    }

    public function publicPaymentLink(Request $request, string $code, PaymentLinkCheckoutService $checkout): View
    {
        $paymentLink = PaymentLink::query()
            ->with(['artist.userDetail.user', 'booking.user'])
            ->where('code', $code)
            ->first();

        if (! $paymentLink) {
            return $this->publicBalanceCollection($request, $code);
        }

        if ($paymentLink->isExpired() && $paymentLink->status === PaymentLink::STATUS_ACTIVE) {
            $paymentLink->update(['status' => PaymentLink::STATUS_EXPIRED]);
        }

        $isExpired = $paymentLink->isExpired();
        $artist = $paymentLink->artist;
        $userDetail = $artist?->userDetail;
        $schedulingType = $paymentLink->scheduling_type ?: ($userDetail?->scheduling_type ?? 'managed');
        $isAutoScheduling = $schedulingType === 'auto';

        $durationMinutes = $this->paymentLinkDurationMinutes((string) $paymentLink->session_duration);
        $durationLabel = $this->paymentLinkDurationLabel((string) $paymentLink->session_duration);
        $isDeposit = $paymentLink->payment_type === 'deposit';
        $currencyCode = MoneyCurrency::code($userDetail?->currency);
        $amountFormatted = MoneyCurrency::format((float) $paymentLink->amount, $currencyCode);
        $dueFormatted = $isDeposit ? MoneyCurrency::format((float) $paymentLink->due_amount, $currencyCode) : null;
        $totalFormatted = ($isDeposit && $paymentLink->total_price !== null)
            ? MoneyCurrency::format((float) $paymentLink->total_price, $currencyCode)
            : null;

        $dateLine = null;
        $sessionLine = null;
        if ($paymentLink->date_time) {
            $start = $paymentLink->date_time->copy();
            $end = $start->copy()->addMinutes($durationMinutes);
            $dateLine = $start->format('D j M').' · '.$start->format('H:i').' – '.$end->format('H:i');
            $sessionLine = $start->format('D j M').' · '.$start->format('H:i');
        }

        $isPaid = $paymentLink->isPaid();
        $verifiedCheckout = (! $isExpired && ! $isPaid)
            ? $this->paymentLinkVerifiedCheckout($request, $code, $paymentLink)
            : null;

        if ($isPaid && $paymentLink->booking) {
            $booking = $paymentLink->booking;
            $tz = $booking->timezone ?: ($userDetail?->timezone ?: 'UTC');
            $startUtc = Carbon::parse(
                ($booking->booking_date instanceof Carbon ? $booking->booking_date->format('Y-m-d') : (string) $booking->booking_date)
                .' '.$booking->start_time_utc,
                'UTC'
            );
            $startLocal = $startUtc->timezone($tz);
            $dateLine = $startLocal->format('D j M').' · '.$startLocal->format('H:i').' – '.$startLocal->copy()->addMinutes($durationMinutes)->format('H:i');
            $sessionLine = $startLocal->format('D j M').' · '.$startLocal->format('H:i');
        } elseif ($verifiedCheckout && $paymentLink->slot_ymd && $paymentLink->slot_time) {
            try {
                $tz = $userDetail?->timezone ?: 'UTC';
                $startLocal = Carbon::createFromFormat('Y-m-d H:i', $paymentLink->slot_ymd.' '.$paymentLink->slot_time, $tz);
                if ($startLocal) {
                    $dateLine = $startLocal->format('D j M').' · '.$startLocal->format('H:i').' – '.$startLocal->copy()->addMinutes($durationMinutes)->format('H:i');
                    $sessionLine = $startLocal->format('D j M').' · '.$startLocal->format('H:i');
                }
            } catch (\Throwable) {
                // Keep managed date line when auto slot parsing fails.
            }
        }

        $clientFirstName = trim((string) strtok((string) ($paymentLink->payer_name ?? ''), ' '));
        if ($clientFirstName === '') {
            $clientFirstName = trim((string) ($paymentLink->booking?->user?->first_name ?? ''));
        }

        $artistHeader = $this->paymentLinkArtistHeader($userDetail);
        $policyCopy = ArtistPolicyCopy::for($userDetail);
        $policyCopy['deposit'] = $isDeposit
            ? 'A '.$amountFormatted.' deposit is required to secure and confirm your appointment. The deposit goes toward the final cost of your tattoo.'
            : 'A '.$amountFormatted.' payment is required to secure and confirm your appointment.';
        $artistFirst = trim((string) ($artist?->first_name ?? ''));
        $policyName = $artistFirst !== '' ? $artistFirst : ($artistHeader['name'] ?? 'Artist');
        $policyPossessive = str_ends_with(mb_strtolower($policyName), 's')
            ? $policyName."'"
            : $policyName."'s";

        $checkoutPhone = is_array($verifiedCheckout)
            ? ($verifiedCheckout['phone'] ?? $paymentLink->payer_phone)
            : $paymentLink->payer_phone;
        $showIrisTab = PaymentMethods::showIrisTab($userDetail, $checkoutPhone);
        $artistSupportsIris = PaymentMethods::isGreekArtist($userDetail);

        $checkoutTotals = $userDetail
            ? $checkout->checkoutTotals($paymentLink, $paymentLink->booking?->user, $checkoutPhone)
            : null;
        $checkoutDisplay = $this->paymentLinkCheckoutDisplay($checkoutTotals, $currencyCode);

        $checkoutStep = 'booking';
        if ($isPaid) {
            $checkoutStep = 'booked';
        } elseif (! $isExpired && $verifiedCheckout) {
            $checkoutStep = 'payment';
        } elseif (! $isExpired && $this->paymentLinkPendingOtp($request, $code)) {
            $checkoutStep = 'otp';
        }

        return view('public.payment-link', [
            'paymentLink' => $paymentLink,
            'isExpired' => $isExpired,
            'isPaid' => $isPaid,
            'isAutoScheduling' => $isAutoScheduling,
            'checkoutStep' => $checkoutStep,
            'verifiedCheckout' => $verifiedCheckout,
            'artistHeader' => $artistHeader,
            'userDetail' => $userDetail,
            'currencyCode' => $currencyCode,
            'policyCopy' => $policyCopy,
            'policyPossessive' => $policyPossessive,
            'showIrisTab' => $showIrisTab,
            'artistSupportsIris' => $artistSupportsIris,
            'stripePublishableKey' => env('STRIPE_KEY', ''),
            'checkoutTotals' => $checkoutTotals,
            'checkoutDisplay' => $checkoutDisplay,
            'summary' => [
                'title' => $paymentLink->title,
                'amount' => $amountFormatted,
                'due' => $dueFormatted,
                'total' => $totalFormatted,
                'duration_label' => $durationLabel,
                'date_line' => $dateLine,
                'session_line' => $sessionLine,
                'is_deposit' => $isDeposit,
            ],
            'clientFirstName' => $clientFirstName,
            'autoDates' => (! $isExpired && ! $isPaid && $isAutoScheduling && $userDetail)
                ? $this->paymentLinkAutoDates($userDetail, $durationMinutes)
                : [],
            'pendingOtp' => ($isExpired || $isPaid || $verifiedCheckout) ? null : $this->paymentLinkPendingOtp($request, $code),
            'bookingReference' => $paymentLink->booking
                ? '#INK-'.str_pad((string) $paymentLink->booking->id, 6, '0', STR_PAD_LEFT)
                : null,
        ]);
    }

    public function sendPaymentLinkOtp(Request $request, string $code): JsonResponse
    {
        $paymentLink = PaymentLink::query()->where('code', $code)->firstOrFail();
        if ($paymentLink->isPaid()) {
            return response()->json([
                'sent' => false,
                'message' => 'This payment has already been completed.',
            ], 422);
        }
        if ($paymentLink->isExpired()) {
            return response()->json([
                'sent' => false,
                'message' => 'This payment link has expired.',
            ], 422);
        }

        // Resend after the page reloaded on a phone: the page only knows the masked email, so the
        // details come from the step saved when the code was first sent.
        $cachedPending = $this->paymentLinkCachedOtp($code);
        if ($cachedPending && trim((string) $request->input('email')) === '') {
            $request->merge([
                'name' => $request->input('name') ?: ($cachedPending['name'] ?? ''),
                'email' => $cachedPending['email'] ?? '',
                'phone' => $request->input('phone') ?: ($cachedPending['phone'] ?? ''),
                'slot_ymd' => $request->input('slot_ymd') ?: ($cachedPending['slot_ymd'] ?? null),
                'slot_time' => $request->input('slot_time') ?: ($cachedPending['slot_time'] ?? null),
            ]);
        }

        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email'],
            'phone' => ['required', 'string', 'max:30'],
        ]);

        $email = mb_strtolower(trim((string) $request->input('email')));
        $paymentLink->update([
            'payer_name' => trim((string) $request->input('name')) ?: $paymentLink->payer_name,
            'payer_email' => $email,
            'payer_phone' => trim((string) $request->input('phone')) ?: $paymentLink->payer_phone,
            'slot_ymd' => $request->input('slot_ymd') ?: $paymentLink->slot_ymd,
            'slot_time' => $request->input('slot_time') ?: $paymentLink->slot_time,
        ]);

        $artistDetail = UserDetail::query()->where('user_id', $paymentLink->artist_id)->first();
        $request->merge([
            'artist_name' => $artistDetail?->publicDisplayName() ?: '',
            'artist_username' => $artistDetail?->user_name ?: '',
        ]);

        $otpResponse = app(InkJinController::class)->sendBookingOtp(
            $request,
            app(PublicBookingEmailVerificationService::class)
        );
        if ($otpResponse->getStatusCode() !== 200) {
            return $otpResponse;
        }

        $email = mb_strtolower(trim((string) $request->input('email')));
        $pendingStep = [
            'name' => trim((string) $request->input('name')),
            'email' => $email,
            'phone' => trim((string) $request->input('phone')),
            'slot_ymd' => $request->input('slot_ymd'),
            'slot_time' => $request->input('slot_time'),
            'expires_at' => now()->addMinutes(10)->timestamp,
        ];
        $request->session()->put($this->paymentLinkOtpSessionKey($code), $pendingStep);
        // Also kept by link, not by browser session: phones often reload the page with a new session
        // while the client reads the code in their mail app. Cleared once the code is verified.
        Cache::put($this->paymentLinkOtpCacheKey($code), $pendingStep, now()->addMinutes(10));

        return $otpResponse;
    }

    public function verifyPaymentLinkOtp(Request $request, string $code): JsonResponse
    {
        $paymentLink = PaymentLink::query()->where('code', $code)->firstOrFail();
        if ($paymentLink->isExpired()) {
            return response()->json([
                'verified' => false,
                'message' => 'This payment link has expired.',
            ], 422);
        }

        if ($paymentLink->isPaid()) {
            return response()->json([
                'verified' => true,
                'paid' => true,
            ]);
        }

        $pending = $request->session()->get($this->paymentLinkOtpSessionKey($code));
        if (! is_array($pending) || empty($pending['email'])) {
            $pending = $this->paymentLinkCachedOtp($code);
        }
        if (is_array($pending) && ! empty($pending['email']) && trim((string) $request->input('email')) === '') {
            $request->merge(['email' => $pending['email']]);
        }
        if (is_array($pending) && trim((string) $request->input('name')) === '' && ! empty($pending['name'])) {
            $request->merge(['name' => $pending['name']]); // a new client's account gets their real name
        }
        $otpResponse = app(InkJinController::class)->verifyBookingOtp(
            $request,
            app(PublicBookingEmailVerificationService::class)
        );
        if ($otpResponse->getStatusCode() !== 200) {
            return $otpResponse;
        }

        $email = mb_strtolower(trim((string) $request->input('email')));
        $name = trim((string) (is_array($pending) ? ($pending['name'] ?? '') : $request->input('name', '')));
        $phone = trim((string) (is_array($pending) ? ($pending['phone'] ?? '') : ''));
        $slotYmd = is_array($pending) ? ($pending['slot_ymd'] ?? null) : null;
        $slotTime = is_array($pending) ? ($pending['slot_time'] ?? null) : null;

        $paymentLink->update([
            'payer_name' => $name !== '' ? $name : $paymentLink->payer_name,
            'payer_email' => $email,
            'payer_phone' => $phone !== '' ? $phone : $paymentLink->payer_phone,
            'slot_ymd' => $slotYmd ?: $paymentLink->slot_ymd,
            'slot_time' => $slotTime ?: $paymentLink->slot_time,
        ]);

        $otpData = json_decode($otpResponse->getContent(), true);
        if (! is_array($otpData)) {
            $otpData = ['verified' => true];
        }

        $emailVerification = app(PublicBookingEmailVerificationService::class);
        $cacheVerified = $emailVerification->getVerified($email);
        $userId = (int) ($otpData['user']['id'] ?? ($cacheVerified['user_id'] ?? 0));
        if ($userId <= 0) {
            $userId = (int) (User::query()->whereRaw('LOWER(email) = ?', [$email])->value('id') ?? 0);
        }

        if ($userId > 0) {
            $emailVerification->markVerified($email, [
                'user_id' => $userId,
                'verified_until' => now()->addMinutes(45)->timestamp,
                'is_new_user' => (bool) ($cacheVerified['is_new_user'] ?? $otpData['user']['is_new_user'] ?? false),
            ]);
        }

        $request->session()->put($this->paymentLinkCheckoutSessionKey($code), [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'user_id' => $userId > 0 ? $userId : null,
            'expires_at' => now()->addMinutes(45)->timestamp,
        ]);
        $request->session()->forget($this->paymentLinkOtpSessionKey($code));
        Cache::forget($this->paymentLinkOtpCacheKey($code));

        $paymentLink->refresh();
        $otpData['checkout'] = $this->paymentLinkCheckoutPayload($paymentLink, $phone);

        return response()->json($otpData);
    }

    public function createPaymentLinkPaymentIntent(Request $request, string $code, PaymentLinkCheckoutService $checkout): JsonResponse
    {
        $collection = $this->balanceCollectionByCode($code);
        if ($collection) {
            try {
                $client = $collection->client ?: $collection->booking?->user;
                $cardholderName = trim((string) $request->input('cardholder_name', trim(($client?->first_name ?? '').' '.($client?->last_name ?? ''))));
                if ($cardholderName === '') {
                    $cardholderName = 'Cardholder';
                }

                return response()->json(app(BalanceCollectionCheckoutService::class)->createStripeIntent($collection, $cardholderName));
            } catch (\Throwable $e) {
                return response()->json(['message' => $e->getMessage() ?: 'Unable to initialize payment.'], 422);
            }
        }

        try {
            [$link, $client] = $this->paymentLinkCheckoutContext($request, $code);
            $cardholderName = trim((string) $request->input('cardholder_name', $link->payer_name ?: $client->first_name));
            if ($cardholderName === '') {
                $cardholderName = 'Cardholder';
            }

            return response()->json($checkout->createStripeIntent($link, $client, $cardholderName));
        } catch (GoogleCalendarEventRequiredException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage() ?: 'Unable to initialize payment.'], 422);
        }
    }

    public function confirmPaymentLinkPayment(Request $request, string $code, PaymentLinkCheckoutService $checkout): JsonResponse
    {
        $validated = $request->validate([
            'payment_intent_id' => ['required', 'string'],
            'payment_method' => ['nullable', 'string', 'max:32'],
        ]);

        $collection = $this->balanceCollectionByCode($code);
        if ($collection) {
            try {
                $method = trim((string) ($validated['payment_method'] ?? 'card')) ?: 'card';
                $booking = app(BalanceCollectionCheckoutService::class)->confirmStripePayment(
                    $collection,
                    $validated['payment_intent_id'],
                    $method
                );

                return response()->json(app(BalanceCollectionCheckoutService::class)->paymentResponse($booking));
            } catch (\Throwable $e) {
                return response()->json(['message' => $e->getMessage() ?: 'Unable to confirm payment.'], 422);
            }
        }

        try {
            [$link, $client] = $this->paymentLinkCheckoutContext($request, $code);
            $method = trim((string) ($validated['payment_method'] ?? 'card')) ?: 'card';
            $booking = $checkout->confirmStripePayment($link, $client, $validated['payment_intent_id'], $method);

            return response()->json($checkout->bookingResponse($booking, $client));
        } catch (GoogleCalendarEventRequiredException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage() ?: 'Unable to confirm payment.'], 422);
        }
    }

    public function createPaymentLinkVivaOrder(Request $request, string $code, PaymentLinkCheckoutService $checkout): JsonResponse
    {
        $collection = $this->balanceCollectionByCode($code);
        if ($collection) {
            try {
                return response()->json(app(BalanceCollectionCheckoutService::class)->createVivaOrder($collection));
            } catch (\Throwable $e) {
                return response()->json(['message' => $e->getMessage() ?: 'Unable to start IRIS payment.'], 422);
            }
        }

        try {
            [$link, $client] = $this->paymentLinkCheckoutContext($request, $code);

            return response()->json($checkout->createVivaOrder($link, $client));
        } catch (GoogleCalendarEventRequiredException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            return response()->json(['message' => $e->getMessage() ?: 'Unable to start IRIS payment.'], 422);
        }
    }

    public function paymentLinkVivaStatus(Request $request, string $code, PaymentLinkCheckoutService $checkout): JsonResponse
    {
        $validated = $request->validate([
            'order_code' => ['required'],
        ]);

        $collection = $this->balanceCollectionByCode($code);
        if ($collection) {
            try {
                $status = app(BalanceCollectionCheckoutService::class)->vivaStatus($collection, (string) $validated['order_code']);
                $http = ($status['status'] ?? '') === 'not_found' ? 404 : 200;

                return response()->json($status, $http);
            } catch (\Throwable $e) {
                return response()->json(['status' => 'not_found', 'message' => $e->getMessage()], 404);
            }
        }

        try {
            [$link, $client] = $this->paymentLinkCheckoutContext($request, $code);
            $status = $checkout->vivaStatus($link, $client, (string) $validated['order_code']);
            $http = ($status['status'] ?? '') === 'not_found' ? 404 : 200;

            return response()->json($status, $http);
        } catch (\Throwable $e) {
            return response()->json(['status' => 'not_found', 'message' => $e->getMessage()], 404);
        }
    }

    public function paymentLinkSessionDetails(Request $request, string $code, Booking $booking): View
    {
        $link = $this->paymentLinkBookingOrFail($code, $booking);
        $alreadySubmitted = $this->bookingHasSessionDetails($booking);

        if ($alreadySubmitted) {
            return view('public.payment-link-session-details', [
                'paymentLink' => $link,
                'booking' => $booking,
                'artistHeader' => $this->paymentLinkArtistHeader($link->artist?->userDetail),
                'questions' => [],
                'alreadySubmitted' => true,
                'linkExpired' => false,
                'hiddenStyleOptions' => [],
                'hiddenPlacementOptions' => [],
                'storeUrl' => '',
                'imageUrl' => '',
            ]);
        }

        if (! $link->sessionDetailsAreOpen()) {
            return view('public.payment-link-session-details', [
                'paymentLink' => $link,
                'booking' => $booking,
                'artistHeader' => $this->paymentLinkArtistHeader($link->artist?->userDetail),
                'questions' => [],
                'alreadySubmitted' => false,
                'linkExpired' => true,
                'hiddenStyleOptions' => [],
                'hiddenPlacementOptions' => [],
                'storeUrl' => '',
                'imageUrl' => '',
            ]);
        }

        $request->session()->put(
            $this->paymentLinkSessionDetailsKey($booking->id),
            $link->sessionDetailsExpiresAt()->timestamp
        );

        $userDetail = $link->artist?->userDetail;
        $questions = $userDetail
            ? QuestionSorting::activeQuestionsPayloadForArtist((int) $userDetail->user_id, 'default')
            : [];

        return view('public.payment-link-session-details', [
            'paymentLink' => $link,
            'booking' => $booking,
            'artistHeader' => $this->paymentLinkArtistHeader($userDetail),
            'questions' => $questions,
            'alreadySubmitted' => false,
            'linkExpired' => false,
            'hiddenStyleOptions' => Style::query()->active()->where('appear_on_question', false)->ordered()->pluck('name')->values()->all(),
            'hiddenPlacementOptions' => Placement::query()->active()->where('appear_on_question', false)->ordered()->pluck('name')->values()->all(),
            'storeUrl' => route('public.payment-link.session-details.store', ['code' => $code, 'booking' => $booking->id]),
            'imageUrl' => route('public.payment-link.session-details.image', ['code' => $code, 'booking' => $booking->id]),
        ]);
    }

    public function storePaymentLinkSessionDetails(Request $request, string $code, Booking $booking): JsonResponse
    {
        $this->assertPaymentLinkSessionDetailsAccess($request, $code, $booking);

        if ($this->bookingHasSessionDetails($booking)) {
            return response()->json([
                'saved' => true,
                'message' => 'Session details already submitted.',
            ]);
        }

        $link = $this->paymentLinkBookingOrFail($code, $booking);
        $userDetail = $link->artist?->userDetail;
        if (! $userDetail) {
            return response()->json(['message' => 'Artist not found.'], 404);
        }

        $questions = QuestionSorting::activeQuestionsPayloadForArtist((int) $userDetail->user_id, 'default');
        $incoming = $request->input('questions_answers', []);
        if (! is_array($incoming)) {
            $incoming = [];
        }

        $structured = [];
        foreach ($questions as $question) {
            $id = (string) ($question['id'] ?? '');
            if ($id === '') {
                continue;
            }

            $raw = $incoming[$id] ?? $incoming[(int) $id] ?? null;
            $answer = is_array($raw) && array_key_exists('answer', $raw) ? $raw['answer'] : $raw;
            if (is_string($answer)) {
                $answer = trim($answer);
            }

            $isEmpty = $answer === null
                || $answer === ''
                || $answer === false
                || (is_array($answer) && $answer === []);

            if (! empty($question['is_required']) && $isEmpty) {
                return response()->json([
                    'message' => 'Please answer all required questions.',
                    'question_id' => $question['id'],
                ], 422);
            }

            if ($isEmpty) {
                continue;
            }

            $structured[$id] = [
                'id' => $question['id'],
                'question' => (string) ($question['question'] ?? ''),
                'type' => (string) ($question['type'] ?? 'input'),
                'answer' => $answer,
            ];
        }

        $noteParts = [];
        foreach ($structured as $item) {
            $label = strtolower((string) ($item['question'] ?? ''));
            $value = $item['answer'] ?? null;
            if (is_array($value) || ! is_scalar($value) || trim((string) $value) === '') {
                continue;
            }
            if (str_contains($label, 'placement') || str_contains($label, 'body part') || str_contains($label, 'where')) {
                $noteParts[] = (string) $value;
            }
            if (str_contains($label, 'size') || str_contains($label, 'cm') || str_contains($label, 'inch')) {
                $noteParts[] = (string) $value;
            }
        }

        $existingNotes = trim((string) ($booking->notes ?? ''));
        $extraNotes = implode(' | ', array_unique($noteParts));
        $booking->update([
            'questions_answers' => $structured,
            'notes' => trim($existingNotes.($extraNotes !== '' ? "\n".$extraNotes : '')),
        ]);

        return response()->json(['saved' => true]);
    }

    public function uploadPaymentLinkSessionDetailsImage(Request $request, string $code, Booking $booking): JsonResponse
    {
        $this->assertPaymentLinkSessionDetailsAccess($request, $code, $booking);

        try {
            $validated = $request->validate([
                'question_id' => ['required'],
                'image' => ['required', 'file', 'max:10240'],
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $message = collect($e->errors())->flatten()->first() ?: 'Unable to upload image.';

            return response()->json([
                'success' => false,
                'message' => $message,
                'errors' => $e->errors(),
            ], 422);
        }

        $file = $request->file('image');
        if (! $file) {
            return response()->json(['success' => false, 'message' => 'Image file is required.'], 422);
        }

        $path = $file->getRealPath() ?: $file->getPathname();
        $info = $path ? @getimagesize($path) : false;
        $mime = strtolower((string) ($file->getMimeType() ?: ''));
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $ok = $info !== false
            || str_contains($mime, 'jpeg')
            || str_contains($mime, 'png')
            || str_contains($mime, 'webp')
            || \App\Support\AllowedUploadImages::isHeic($mime, $ext)
            || in_array($ext, \App\Support\AllowedUploadImages::extensions(), true);
        if (! $ok) {
            return response()->json(['success' => false, 'message' => 'Please upload a valid JPG, PNG, WebP, HEIC or HEIF image.'], 422);
        }

        $folder = public_path('uploads/booking-questions');
        if (! is_dir($folder)) {
            @mkdir($folder, 0775, true);
        }

        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            if (\App\Support\AllowedUploadImages::isHeic($mime, $ext)) {
                // Prefer client-side HEIC→JPEG; store as jpg if raw HEIC arrives.
                $ext = 'jpg';
            } else {
                $ext = str_contains($mime, 'png') ? 'png' : 'jpg';
            }
        }
        if ($ext === 'jpeg') {
            $ext = 'jpg';
        }

        $filename = 'q_'.preg_replace('/[^A-Za-z0-9_-]/', '', (string) $validated['question_id'])
            .'_'.time().'_'.Str::random(8).'.'.$ext;

        $file->move($folder, $filename);
        $publicPath = '/uploads/booking-questions/'.$filename;

        return response()->json([
            'success' => true,
            'file_path' => $publicPath,
            'file_url' => asset(ltrim($publicPath, '/')),
        ]);
    }

    private function paymentLinkBookingOrFail(string $code, Booking $booking): PaymentLink
    {
        $link = PaymentLink::query()
            ->with(['artist.userDetail.user'])
            ->where('code', $code)
            ->firstOrFail();

        if (! $link->isPaid() || (int) $link->booking_id !== (int) $booking->id) {
            abort(404);
        }

        if ((int) $booking->artist_user_id !== (int) $link->artist_id) {
            abort(404);
        }

        return $link;
    }

    private function paymentLinkSessionDetailsKey(int $bookingId): string
    {
        return 'payment_link_session_details.'.$bookingId;
    }

    private function assertPaymentLinkSessionDetailsAccess(Request $request, string $code, Booking $booking): void
    {
        $link = $this->paymentLinkBookingOrFail($code, $booking);
        if (! $link->sessionDetailsAreOpen()) {
            abort(403, 'This payment link has expired.');
        }

        $until = (int) $request->session()->get($this->paymentLinkSessionDetailsKey($booking->id), 0);
        if ($until < now()->timestamp) {
            abort(403, 'Please open the link from your email again.');
        }
    }

    private function bookingHasSessionDetails(Booking $booking): bool
    {
        $answers = $booking->questions_answers;

        return is_array($answers) && $answers !== [];
    }

    private function paymentLinkOtpSessionKey(string $code): string
    {
        return 'payment_link_otp.'.$code;
    }

    /** The "code sent" step of a payment link, kept by link (survives a new browser session). */
    private function paymentLinkOtpCacheKey(string $code): string
    {
        return 'payment_link_otp:'.$code;
    }

    private function paymentLinkCachedOtp(string $code): ?array
    {
        $pending = Cache::get($this->paymentLinkOtpCacheKey($code));
        if (! is_array($pending) || empty($pending['email'])) {
            return null;
        }
        if (empty($pending['expires_at']) || now()->timestamp > (int) $pending['expires_at']) {
            Cache::forget($this->paymentLinkOtpCacheKey($code));

            return null;
        }

        return $pending;
    }

    /** "techpro@gmail.com" → "t•••@gmail.com" */
    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $first = mb_substr($local, 0, 1);

        return $domain !== '' ? $first.'•••@'.$domain : $first.'•••';
    }

    private function balanceCollectionByCode(string $code): ?BalanceCollection
    {
        return BalanceCollection::query()
            ->with(['booking.user', 'booking.tattoo', 'artist.userDetail.user', 'client'])
            ->where('payment_link_code', $code)
            ->first();
    }

    private function publicBalanceCollection(Request $request, string $code): View
    {
        $collection = $this->balanceCollectionByCode($code);
        if (! $collection) {
            abort(404);
        }

        $booking = $collection->booking;
        $artist = $collection->artist;
        $client = $collection->client ?: $booking?->user;
        $userDetail = $artist?->userDetail;
        $isPaid = $collection->isPaid();
        $currencyCode = MoneyCurrency::code($collection->currency ?: $booking?->currency ?: $userDetail?->currency);
        $amountFormatted = MoneyCurrency::format((float) $collection->amount, $currencyCode);
        $title = trim((string) ($booking?->displayTitle() ?? ''));
        if ($title === '') {
            $title = 'Remaining balance';
        }

        $dateLine = null;
        $sessionLine = null;
        if ($booking?->booking_date && $booking->start_time_utc) {
            $tz = $booking->timezone ?: ($userDetail?->timezone ?: 'UTC');
            $startUtc = Carbon::parse(
                ($booking->booking_date instanceof Carbon ? $booking->booking_date->format('Y-m-d') : (string) $booking->booking_date)
                .' '.$booking->start_time_utc,
                'UTC'
            );
            $startLocal = $startUtc->timezone($tz);
            $endLabel = $booking->end_time_utc
                ? Carbon::parse(
                    ($booking->booking_date instanceof Carbon ? $booking->booking_date->format('Y-m-d') : (string) $booking->booking_date)
                    .' '.$booking->end_time_utc,
                    'UTC'
                )->timezone($tz)->format('H:i')
                : null;
            $dateLine = $startLocal->format('D j M').' · '.$startLocal->format('H:i').($endLabel ? ' – '.$endLabel : '');
            $sessionLine = $startLocal->format('D j M').' · '.$startLocal->format('H:i');
        }

        $clientFirstName = trim((string) strtok((string) ($client?->first_name ?? ''), ' '));
        $clientFullName = trim(trim((string) ($client?->first_name ?? '')).' '.trim((string) ($client?->last_name ?? '')));
        $artistHeader = $this->paymentLinkArtistHeader($userDetail);
        $policyCopy = ArtistPolicyCopy::for($userDetail);
        $policyCopy['deposit'] = 'A '.$amountFormatted.' remaining balance is due for this session.';
        $artistFirst = trim((string) ($artist?->first_name ?? ''));
        $policyName = $artistFirst !== '' ? $artistFirst : ($artistHeader['name'] ?? 'Artist');
        $policyPossessive = str_ends_with(mb_strtolower($policyName), 's')
            ? $policyName."'"
            : $policyName."'s";

        $checkoutPhone = $client?->phone_number;
        $showIrisTab = PaymentMethods::showIrisTab($userDetail, $checkoutPhone);
        $artistSupportsIris = PaymentMethods::isGreekArtist($userDetail);

        $paymentLink = (object) [
            'code' => $collection->payment_link_code,
            'title' => $title,
            'amount' => $collection->amount,
        ];

        return view('public.payment-link', [
            'paymentLink' => $paymentLink,
            'isExpired' => $collection->isPaymentLinkExpired(),
            'isPaid' => $isPaid,
            'isAutoScheduling' => false,
            'isBalanceCollection' => true,
            'checkoutStep' => $isPaid ? 'booked' : 'payment',
            'verifiedCheckout' => [
                'name' => $clientFullName,
                'email' => (string) ($client?->email ?? ''),
                'phone' => (string) ($checkoutPhone ?? ''),
            ],
            'artistHeader' => $artistHeader,
            'userDetail' => $userDetail,
            'currencyCode' => $currencyCode,
            'policyCopy' => $policyCopy,
            'policyPossessive' => $policyPossessive,
            'showIrisTab' => $showIrisTab,
            'artistSupportsIris' => $artistSupportsIris,
            'stripePublishableKey' => env('STRIPE_KEY', ''),
            'checkoutTotals' => null,
            'checkoutDisplay' => null,
            'summary' => [
                'title' => $title,
                'amount' => $amountFormatted,
                'due' => null,
                'total' => null,
                'duration_label' => null,
                'date_line' => $dateLine,
                'session_line' => $sessionLine,
                'is_deposit' => false,
            ],
            'clientFirstName' => $clientFirstName,
            'autoDates' => [],
            'pendingOtp' => null,
            'bookingReference' => $booking ? $booking->referenceLabel() : null,
        ]);
    }

    private function paymentLinkCheckoutSessionKey(string $code): string
    {
        return 'payment_link_checkout.'.$code;
    }

    /**
     * @return array{name: string, email: string, phone: string, user_id: mixed}|null
     */
    private function paymentLinkVerifiedCheckout(Request $request, string $code, PaymentLink $link): ?array
    {
        $checkout = $request->session()->get($this->paymentLinkCheckoutSessionKey($code));
        $email = '';
        $name = '';
        $phone = '';
        $sessionUserId = null;

        if (is_array($checkout) && ! empty($checkout['email'])) {
            if (empty($checkout['expires_at']) || now()->timestamp > (int) $checkout['expires_at']) {
                $request->session()->forget($this->paymentLinkCheckoutSessionKey($code));
            } else {
                $email = mb_strtolower(trim((string) $checkout['email']));
                $name = (string) ($checkout['name'] ?? '');
                $phone = (string) ($checkout['phone'] ?? '');
                $sessionUserId = ! empty($checkout['user_id']) ? (int) $checkout['user_id'] : null;
            }
        }

        if ($email === '') {
            $email = mb_strtolower(trim((string) $link->payer_email));
            $name = (string) ($link->payer_name ?? '');
            $phone = (string) ($link->payer_phone ?? '');
        }

        if ($email === '') {
            return null;
        }

        if ($sessionUserId) {
            return [
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'user_id' => $sessionUserId,
            ];
        }

        $entry = app(PublicBookingEmailVerificationService::class)->getVerified($email);
        if (! $entry || empty($entry['user_id'])) {
            return null;
        }

        return [
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'user_id' => $entry['user_id'],
        ];
    }

    /**
     * @return array{0: PaymentLink, 1: User}
     */
    private function paymentLinkCheckoutContext(Request $request, string $code): array
    {
        $link = PaymentLink::query()->with(['artist.userDetail'])->where('code', $code)->firstOrFail();
        $checkout = $this->paymentLinkVerifiedCheckout($request, $code, $link);
        if (! $checkout) {
            throw new \RuntimeException('Please verify your email before paying.');
        }

        $client = User::query()->find($checkout['user_id']);
        if (! $client) {
            throw new \RuntimeException('Booking user not found. Please verify email again.');
        }

        return [$link, $client];
    }

    private function paymentLinkPendingOtp(Request $request, string $code): ?array
    {
        $pending = $request->session()->get($this->paymentLinkOtpSessionKey($code));
        $fromCache = false;
        if (! is_array($pending) || empty($pending['email'])) {
            $pending = $this->paymentLinkCachedOtp($code);
            $fromCache = true;
        }
        if (! is_array($pending) || empty($pending['email'])) {
            return null;
        }

        $email = mb_strtolower(trim((string) $pending['email']));
        $emailVerification = app(PublicBookingEmailVerificationService::class);
        $otpPayload = $emailVerification->getOtp($email);
        $otpExpired = ! is_array($otpPayload)
            || empty($otpPayload['expires_at'])
            || now()->timestamp > (int) $otpPayload['expires_at'];
        $pendingExpired = empty($pending['expires_at']) || now()->timestamp > (int) $pending['expires_at'];

        if ($otpExpired || $pendingExpired) {
            $request->session()->forget($this->paymentLinkOtpSessionKey($code));
            Cache::forget($this->paymentLinkOtpCacheKey($code));

            return null;
        }

        if ($fromCache) {
            // Restored without this browser's session: show where the code went, never the full
            // details (the client re-enters nothing; the server knows them).
            return [
                'name' => '',
                'email' => '',
                'email_masked' => $this->maskEmail($email),
                'phone' => '',
                'slot_ymd' => $pending['slot_ymd'] ?? null,
                'slot_time' => $pending['slot_time'] ?? null,
                'restored' => true,
                'resend_available_in_seconds' => $emailVerification->cooldownRemainingSeconds($email),
            ];
        }

        return [
            'name' => (string) ($pending['name'] ?? ''),
            'email' => $email,
            'phone' => (string) ($pending['phone'] ?? ''),
            'slot_ymd' => $pending['slot_ymd'] ?? null,
            'slot_time' => $pending['slot_time'] ?? null,
            'resend_available_in_seconds' => $emailVerification->cooldownRemainingSeconds($email),
        ];
    }

    private function paymentLinkArtistHeader(?UserDetail $userDetail): array
    {
        if (! $userDetail) {
            return [
                'name' => 'Artist',
                'initials' => 'AR',
                'avatar_url' => null,
                'username' => '',
                'profile_url' => null,
                'studio_line' => '',
            ];
        }

        $userDetail->loadMissing('user');
        $user = $userDetail->user;
        $first = trim((string) ($user?->first_name ?? ''));
        $last = trim((string) ($user?->last_name ?? ''));
        $name = ($first !== '' && $last !== '')
            ? $first.' '.mb_strtoupper(mb_substr($last, 0, 1)).'.'
            : $userDetail->publicDisplayName();

        $username = trim((string) ($userDetail->user_name ?? ''));
        $studioParts = array_filter([
            $userDetail->resolvedStudioName(),
            trim((string) ($userDetail->city ?? '')),
        ]);

        $avatar = trim((string) ($userDetail->avatar ?? ''));

        return [
            'name' => $name,
            'initials' => $userDetail->publicDisplayInitials(),
            'avatar_url' => $avatar !== '' ? asset($avatar) : null,
            'username' => $username,
            'profile_url' => $username !== '' ? route('public.artist', ['username' => $username]) : null,
            'studio_line' => implode(' · ', $studioParts),
        ];
    }

    private function paymentLinkDurationMinutes(string $duration): int
    {
        return match ($duration) {
            '2h' => 120,
            '3h' => 180,
            '4h' => 240,
            'half-day' => 240,
            'full-day' => 480,
            default => 180,
        };
    }

    private function paymentLinkDurationLabel(string $duration): string
    {
        return match ($duration) {
            'half-day' => 'Half day',
            'full-day' => 'Full day',
            default => $duration,
        };
    }

    private function paymentLinkAutoDates(UserDetail $userDetail, int $durationMinutes): array
    {
        return app(BookingCalendarAvailabilityService::class)
            ->openDatePillsForArtist($userDetail, $durationMinutes);
    }

    private function makePaymentLinkValidator(Request $request)
    {
        $isManagedScheduling = ($request->user()?->userDetail?->scheduling_type ?? '') === 'managed';
        $isDeposit = $request->input('payment_type') === 'deposit';

        $rules = [
            'amount' => ['required', 'string'],
            'payment_type' => ['required', 'in:deposit,full'],
            'title' => ['required', 'string', 'max:255'],
            'session_duration' => ['required', 'in:2h,3h,4h,half-day,full-day'],
            'expires' => ['required', 'in:2 days,3 days,7 days'],
            'total_price' => [Rule::requiredIf($isDeposit), 'nullable', 'string'],
        ];

        if ($isManagedScheduling) {
            $rules['date_time'] = ['required', 'date_format:Y-m-d H:i', 'after:now'];
        }

        $validator = Validator::make($request->all(), $rules, [
            'amount.required' => 'Please enter an amount.',
            'payment_type.required' => 'Please select a payment type.',
            'payment_type.in' => 'Please select a valid payment type.',
            'title.required' => 'Please enter a title.',
            'date_time.required' => 'Please select a date and time.',
            'date_time.date_format' => 'Please select a valid date and time.',
            'date_time.after' => 'Please select a future date and time.',
            'session_duration.required' => 'Please select a session duration.',
            'session_duration.in' => 'Please select a valid session duration.',
            'total_price.required' => 'Please enter a total price.',
            'expires.required' => 'Please select when this link expires.',
            'expires.in' => 'Please select a valid expiration.',
        ]);

        $validator->after(function ($validator) use ($request, $isDeposit) {
            $amountRaw = trim((string) $request->input('amount', ''));
            $amount = $this->parseMoney($amountRaw);

            if ($amountRaw !== '' && $amount === null) {
                $validator->errors()->add('amount', 'Please enter a valid amount.');
            } elseif ($amount !== null && $amount <= 0) {
                $validator->errors()->add('amount', 'Amount must be greater than 0.');
            }

            if (! $isDeposit) {
                return;
            }

            $totalRaw = trim((string) $request->input('total_price', ''));
            if ($totalRaw === '') {
                return;
            }

            $total = $this->parseMoney($totalRaw);
            if ($total === null) {
                $validator->errors()->add('total_price', 'Please enter a valid total price.');

                return;
            }

            if ($amountRaw === '' || $amount === null) {
                $validator->errors()->add('total_price', 'Please enter the amount first.');

                return;
            }

            if ($total <= $amount) {
                $validator->errors()->add('total_price', 'Total price must be greater than the amount.');
            }
        });

        return $validator;
    }

    private function normalizedPaymentLinkData(Request $request): array
    {
        $schedulingType = $request->user()?->userDetail?->scheduling_type ?? '';
        $isDeposit = $request->input('payment_type') === 'deposit';
        $amount = (float) $this->parseMoney((string) $request->input('amount'));
        $total = $isDeposit ? $this->parseMoney((string) $request->input('total_price')) : null;
        $due = ($isDeposit && $total !== null) ? round($total - $amount, 2) : 0.0;
        $expires = trim((string) $request->input('expires'));
        $sessionDuration = (string) $request->input('session_duration');
        $dateTime = null;
        $dateTimeFormatted = null;

        if ($schedulingType === 'managed' && $request->filled('date_time')) {
            $dateTime = Carbon::createFromFormat('Y-m-d H:i', (string) $request->input('date_time'));
            $dateTimeFormatted = $dateTime?->format('D j M, H:i');
        }

        return [
            'amount' => $amount,
            'payment_type' => (string) $request->input('payment_type'),
            'title' => trim((string) $request->input('title')),
            'date_time' => $dateTime,
            'date_time_formatted' => $dateTimeFormatted,
            'session_duration' => $sessionDuration,
            'session_duration_label' => $this->paymentLinkDurationLabel($sessionDuration),
            'total_price' => $isDeposit ? $total : null,
            'due_amount' => $due,
            'expires' => $expires,
            'expires_at' => $this->parseExpiresAt($expires),
            'scheduling_type' => $schedulingType,
        ];
    }

    private function paymentLinkPreview(Request $request): array
    {
        $payload = $this->normalizedPaymentLinkData($request);
        $isDeposit = $payload['payment_type'] === 'deposit';

        return [
            'title' => $payload['title'],
            'payment_type' => $payload['payment_type'],
            'amount_formatted' => MoneyCurrency::format($payload['amount'], Auth::user()?->userDetail?->currency),
            'due_formatted' => $isDeposit
                ? MoneyCurrency::format((float) $payload['due_amount'], Auth::user()?->userDetail?->currency)
                : null,
            'expires' => $payload['expires'],
            'session_duration_label' => $payload['session_duration_label'],
            'date_time_formatted' => $payload['date_time_formatted'],
        ];
    }

    private function buildClientMessage(array $payload, string $displayUrl, string $currencyCode): string
    {
        $kind = $payload['payment_type'] === 'deposit' ? 'deposit' : 'payment';

        return sprintf(
            "Here's your secure %s link for %s — %s, valid %s: %s",
            $kind,
            $payload['title'],
            MoneyCurrency::format((float) $payload['amount'], $currencyCode),
            $payload['expires'],
            $displayUrl
        );
    }

    private function generatePaymentLinkCode(): string
    {
        $chars = 'abcdefghijkmnopqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';

        do {
            $code = '';
            for ($i = 0; $i < 8; $i++) {
                $code .= $chars[random_int(0, strlen($chars) - 1)];
            }
        } while (PaymentLink::query()->where('code', $code)->exists());

        return $code;
    }

    private function parseExpiresAt(string $expires): Carbon
    {
        if (preg_match('/(\d+)\s*(week|weeks|w)\b/i', $expires, $match)) {
            return now()->addWeeks((int) $match[1]);
        }

        if (preg_match('/(\d+)\s*(day|days|d)\b/i', $expires, $match)) {
            return now()->addDays((int) $match[1]);
        }

        if (preg_match('/(\d+)\s*(hour|hours|h)\b/i', $expires, $match)) {
            return now()->addHours((int) $match[1]);
        }

        return now()->addDays(7);
    }

    /**
     * @param  array<string, mixed>|null  $totals
     * @return array{
     *     base: string,
     *     fee: string,
     *     tax: string,
     *     total: string,
     *     show_fee: bool,
     *     show_tax: bool,
     *     tax_label: string,
     *     fee_type: string,
     *     amount_cents: int
     * }|null
     */
    private function paymentLinkCheckoutDisplay(?array $totals, ?string $currency = null): ?array
    {
        if (! is_array($totals)) {
            return null;
        }

        $currencyCode = MoneyCurrency::code($currency);
        $fee = (float) ($totals['platform_fee'] ?? 0);
        $tax = (float) ($totals['tax_amount'] ?? 0);
        $total = (float) ($totals['total_due'] ?? 0);
        $bookingFee = is_array($totals['booking_fee'] ?? null) ? $totals['booking_fee'] : [];

        $feeType = (string) ($bookingFee['fee_type'] ?? 'client');
        if (! in_array($feeType, ['client', 'artist', 'split'], true)) {
            $feeType = 'client';
        }

        return [
            'base' => MoneyCurrency::format((float) ($totals['base_amount'] ?? 0), $currencyCode),
            'fee' => MoneyCurrency::format($fee, $currencyCode),
            'tax' => MoneyCurrency::format($tax, $currencyCode),
            'total' => MoneyCurrency::format($total, $currencyCode),
            'show_fee' => $fee > 0,
            'show_tax' => $tax > 0,
            'tax_label' => (string) ($totals['tax_label'] ?: 'VAT on booking fee (24%)'),
            'fee_name' => $feeType === 'split' ? 'Booking fee (your share)' : 'Booking fee',
            'fee_type' => $feeType,
            'amount_cents' => MoneyCurrency::toStripeAmount($total, $currencyCode),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function paymentLinkCheckoutPayload(PaymentLink $link, ?string $phone): array
    {
        $link->loadMissing(['artist.userDetail.user']);
        $userDetail = $link->artist?->userDetail;
        if (! $userDetail) {
            return [];
        }

        $totals = app(PaymentLinkCheckoutService::class)->checkoutTotals($link, null, $phone);
        $currencyCode = MoneyCurrency::code($userDetail->currency);
        $display = $this->paymentLinkCheckoutDisplay($totals, $currencyCode);
        if (! $display) {
            return [];
        }

        $vatApplies = ! empty($display['show_tax']);
        $feeAmt = (float) ($totals['platform_fee'] ?? 0);
        $taxAmt = (float) ($totals['tax_amount'] ?? 0);
        $depositAmt = (float) ($totals['deposit'] ?? $totals['base_amount'] ?? 0);
        $feeType = (string) ($display['fee_type'] ?? 'client');

        $receiptHtml = "You'll receive a receipt from Inkjin on behalf of the artist for your "
            .'<strong>'.e(MoneyCurrency::format($depositAmt, $currencyCode)).'</strong> deposit';
        if ($feeAmt > 0) {
            $receiptHtml .= ', and a separate Inkjin invoice for the '
                .'<strong>'.e(MoneyCurrency::format($feeAmt, $currencyCode)).'</strong>';
            if ($taxAmt > 0) {
                $receiptHtml .= ' + <strong>'.e(MoneyCurrency::format($taxAmt, $currencyCode)).'</strong> VAT';
            }
            $receiptHtml .= ' booking fee';
        }
        $receiptHtml .= '.';

        return [
            'base_label' => $display['base'],
            'fee_label' => $display['fee'],
            'fee_name' => $display['fee_name'],
            'fee_type' => $feeType,
            'tax_label' => $display['tax'],
            'tax_name' => $display['tax_label'],
            'total_label' => $display['total'],
            'show_fee' => $display['show_fee'],
            'show_tax' => $display['show_tax'],
            'show_iris' => PaymentMethods::showIrisTab($userDetail, $phone),
            'amount_cents' => $display['amount_cents'],
            'currency' => strtolower($currencyCode),
            'receipt_html' => $receiptHtml,
            'artist_covers' => $feeType === 'artist',
            'fee_note' => $feeType === 'artist'
                ? 'No booking fee — your artist covers it.'
                : ("Your payment is paid to the artist for the tattoo service — no Inkjin fee applies to it. Inkjin's booking fee, shown below, is a separate charge"
                    .($vatApplies ? ' and includes VAT.' : '.')),
        ];
    }

    private function parseMoney(?string $value): ?float
    {
        if ($value === null) {
            return null;
        }

        $cleaned = preg_replace('/[^\d.,-]/', '', $value) ?? '';
        $cleaned = str_replace(',', '.', $cleaned);

        if ($cleaned === '' || $cleaned === '.' || $cleaned === '-') {
            return null;
        }

        if (! is_numeric($cleaned)) {
            return null;
        }

        return (float) $cleaned;
    }
}
