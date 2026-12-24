<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\ArtistPayoutService;
use App\Support\AdminListPagination;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class BookingsController extends Controller
{
    public function index(Request $request): View
    {
        $filters = $this->validatedFilters($request);
        $perPage = $filters['per_page'];

        $query = Booking::query()
            ->with(['user', 'artist', 'tattoo'])
            ->latest('created_at');

        $this->applyFilters($query, $filters);

        $total = (clone $query)->count();

        return view('admin.bookings.index', [
            'bookings' => $query->paginate($perPage)->withQueryString(),
            'filters' => $filters,
            'total' => $total,
            'perPage' => $perPage,
            'statuses' => [
                'pending',
                'confirmed',
                'completed',
                'cancelled',
                'no_show',
                'rescheduled',
            ],
            'types' => [
                'flash' => 'Flash',
                'custom' => 'Custom',
                'payment_link' => 'Payment link',
            ],
        ]);
    }

    public function show(Booking $booking): View
    {
        $booking->load(['user', 'artist.userDetail', 'tattoo', 'paymentLink', 'latestBalanceCollection', 'studio']);

        return view('admin.bookings.show', [
            'booking' => $booking,
            'payoutAnalysis' => $this->payoutAnalysis($booking),
            'cancellation' => $this->cancellationInfo($booking),
        ]);
    }

    /**
     * Stripe fee and who gets what, from the same breakdown the artist sees (so the numbers match).
     *
     * @return array{stripe_fee: float, payout: float, artist: float, studio: float, artist_percent: int, studio_percent: int, has_split: bool, studio_name: ?string}|null
     */
    private function payoutAnalysis(Booking $booking): ?array
    {
        try {
            $payouts = app(ArtistPayoutService::class);
            $artistDetail = $booking->artist?->userDetail;
            $breakdown = $payouts->bookingDetailsMoneyBreakdown($booking, $artistDetail);
            $artistPercent = $breakdown['has_split'] ? $payouts->resolvePayoutArtistPercent($booking, $artistDetail) : 100;
            $artist = (float) $breakdown['you_get_amount'];
            $studio = (float) $breakdown['studio_gets_amount'];

            return [
                'stripe_fee' => (float) $breakdown['stripe_fee_amount'],
                'payout' => round($artist + $studio, 2),
                'artist' => $artist,
                'studio' => $studio,
                'artist_percent' => $artistPercent,
                'studio_percent' => max(0, 100 - $artistPercent),
                'has_split' => (bool) $breakdown['has_split'],
                'studio_name' => trim((string) ($booking->studio?->name ?? '')) ?: null,
            ];
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * Until when the booking can be cancelled for free; the payout waits for this date.
     *
     * @return array{label: string, passed: bool}|null
     */
    private function cancellationInfo(Booking $booking): ?array
    {
        $deadline = app(ArtistPayoutService::class)->cancellationDeadlineAt($booking);
        if (! $deadline) {
            return null;
        }

        return [
            'label' => $deadline->copy()->timezone('Europe/Athens')->format('M j, Y · H:i').' (Greece time)',
            'passed' => now()->gte($deadline),
        ];
    }

    /**
     * @return array{q: string, status: string, type: string, from: ?string, to: ?string, per_page: int}
     */
    private function validatedFilters(Request $request): array
    {
        $validated = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(['all', 'pending', 'confirmed', 'completed', 'cancelled', 'no_show', 'rescheduled'])],
            'type' => ['nullable', Rule::in(['all', 'flash', 'custom', 'payment_link'])],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'per_page' => ['nullable', 'integer', Rule::in(AdminListPagination::OPTIONS)],
        ]);

        return [
            'q' => trim((string) ($validated['q'] ?? '')),
            'status' => (string) ($validated['status'] ?? 'all'),
            'type' => (string) ($validated['type'] ?? 'all'),
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
            'per_page' => AdminListPagination::perPage($request),
        ];
    }

    /**
     * @param  Builder<Booking>  $query
     * @param  array{q: string, status: string, type: string, from: ?string, to: ?string, per_page: int}  $filters
     */
    private function applyFilters(Builder $query, array $filters): void
    {
        if ($filters['status'] !== 'all') {
            $query->where('status', $filters['status']);
        }

        if ($filters['from']) {
            $query->whereDate('created_at', '>=', $filters['from']);
        }

        if ($filters['to']) {
            $query->whereDate('created_at', '<=', $filters['to']);
        }

        if ($filters['type'] === 'payment_link') {
            $query->where('custom_tattoo_details', 'like', '%"payment_link_id"%');
        } elseif ($filters['type'] === 'custom') {
            $query->where(function (Builder $q) {
                $q->where('custom_tattoo_details', 'like', '%"custom_request_id"%')
                    ->orWhere(function (Builder $inner) {
                        $inner->where('booking_type', 'custom')
                            ->whereNull('tattoo_id')
                            ->where(function (Builder $details) {
                                $details->whereNull('custom_tattoo_details')
                                    ->orWhere('custom_tattoo_details', 'not like', '%"payment_link_id"%');
                            });
                    });
            });
        } elseif ($filters['type'] === 'flash') {
            $query->where(function (Builder $q) {
                $q->whereNull('custom_tattoo_details')
                    ->orWhere(function (Builder $details) {
                        $details->where('custom_tattoo_details', 'not like', '%"payment_link_id"%')
                            ->where('custom_tattoo_details', 'not like', '%"custom_request_id"%');
                    });
            })->where(function (Builder $q) {
                $q->where('booking_type', 'flash')
                    ->orWhereNotNull('tattoo_id');
            });
        }

        if ($filters['q'] !== '') {
            $search = $filters['q'];
            $query->where(function (Builder $query) use ($search) {
                if (ctype_digit($search)) {
                    $query->orWhere('id', (int) $search);
                }

                $digits = preg_replace('/\D+/', '', $search);
                if ($digits !== null && $digits !== '' && ctype_digit($digits)) {
                    $query->orWhere('id', (int) $digits);
                }

                $query->orWhereHas('user', function (Builder $userQuery) use ($search) {
                    $userQuery->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                })->orWhereHas('artist', function (Builder $artistQuery) use ($search) {
                    $artistQuery->where('first_name', 'like', "%{$search}%")
                        ->orWhere('last_name', 'like', "%{$search}%")
                        ->orWhere('email', 'like', "%{$search}%");
                });
            });
        }
    }
}
