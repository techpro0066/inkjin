<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\AdminAccountStatusMail;
use App\Models\Booking;
use App\Models\Style;
use App\Models\User;
use App\Models\UserPayout;
use App\Models\UserStudio;
use App\Services\AdminUserDeletionService;
use App\Support\AdminListPagination;
use App\Support\OnboardingProgress;
use App\Support\StudioOnboardingProgress;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class UserController extends Controller
{
    /**
     * Display a listing of users.
     */
    public function index(Request $request)
    {
        $roleFilter = $request->get('role', 'all');
        $search = trim((string) $request->get('q', ''));
        $statusFilter = $request->get('status', 'all');
        $sort = $request->get('sort', 'newest');
        $expandedId = (int) $request->get('expanded', 0);
        $booksFilter = $request->get('books', 'all');
        $payoutsFilter = $request->get('payouts', 'all');
        $perPage = AdminListPagination::perPage($request);

        $query = $this->filteredUsersQuery($request);
        $this->applyUserSort($query, $sort, $roleFilter);

        $paginator = $query->paginate($perPage)->withQueryString();
        $styleLabels = Style::query()->pluck('name', 'name')->all();
        $pageUsers = $paginator->getCollection();
        $bookingStats = $this->bookingStatsForUsers(
            $pageUsers->pluck('id')->all(),
            $roleFilter
        );
        $deleteBlockReasons = app(AdminUserDeletionService::class)
            ->deleteBlockReasonsForUsers($pageUsers);

        $paginator->setCollection(
            $pageUsers
                ->map(fn (User $user) => $this->mapUserForAdminList(
                    $user,
                    $styleLabels,
                    $bookingStats,
                    $deleteBlockReasons[(int) $user->id] ?? null
                ))
                ->values()
        );

        $stats = [
            'total' => User::query()->notDeleted()->where('role', '!=', 'admin')->count(),
            'artists' => User::query()->notDeleted()->where('role', 'artist')->count(),
            'studios' => User::query()->notDeleted()->where('role', 'studio')->count(),
            'clients' => User::query()->notDeleted()->where('role', 'user')->count(),
        ];

        $pageTitle = match ($roleFilter) {
            'artist' => 'Artists',
            'studio' => 'Studios',
            'user' => 'Clients',
            default => 'Users',
        };

        $pageSubtitle = match ($roleFilter) {
            'artist' => number_format($stats['artists']).' artists on the platform',
            'studio' => number_format($stats['studios']).' studios on the platform',
            'user' => number_format($stats['clients']).' clients on the platform',
            default => number_format($stats['total']).' users on the platform',
        };

        return view('admin.users.index', [
            'users' => $paginator,
            'roleFilter' => $roleFilter,
            'search' => $search,
            'statusFilter' => $statusFilter,
            'booksFilter' => $booksFilter,
            'payoutsFilter' => $payoutsFilter,
            'sort' => $sort,
            'expandedId' => $expandedId,
            'stats' => $stats,
            'pageTitle' => $pageTitle,
            'pageSubtitle' => $pageSubtitle,
            'perPage' => $perPage,
        ]);
    }

    /**
     * Download filtered users as CSV (full list, not paginated).
     */
    public function export(Request $request): StreamedResponse
    {
        $roleFilter = $request->get('role', 'all');

        $query = $this->filteredUsersQuery($request);
        // Stable id order for chunked export (avoids gaps from revenue/booking sorts).
        $query->reorder()->orderBy('id');

        $filename = 'users-export-'.now()->format('Y-m-d-His').'.csv';
        $styleLabels = Style::query()->pluck('name', 'name')->all();

        return response()->streamDownload(function () use ($query, $roleFilter, $styleLabels) {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }

            // UTF-8 BOM for Excel
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                'ID',
                'Join Date',
                'Last Login (Greece time)',
                'Name',
                'Email',
                'Phone',
                'Role',
                'Status',
                'Email Verified',
                'Location',
                'Username',
                'Studio',
                'Studio Address',
                'Bookings',
                'Revenue',
                'Designs',
                'Portfolio Items',
                'Availability Slots',
                'Acquisition Source',
                'Books',
                'Connected Instagram',
                'Smart Pricing',
                'Guest Spots',
                'FAQ',
                'Google Calendar',
                'Payment Type',
                'Payment Status',
                'Styles',
                'Social',
                'Currency',
                'Timezone',
            ]);

            $query->chunkById(200, function (Collection $chunk) use ($out, $roleFilter, $styleLabels) {
                $stats = $this->bookingStatsForUsers($chunk->pluck('id')->all(), $roleFilter);
                foreach ($chunk as $user) {
                    /** @var User $user */
                    $row = $this->mapUserForAdminList($user, $styleLabels, $stats);
                    $social = '';
                    if (! empty($row['social']) && is_array($row['social'])) {
                        $social = collect($row['social'])
                            ->map(fn ($s) => trim(($s['label'] ?? '').': '.($s['url'] ?? '')))
                            ->filter()
                            ->implode(' | ');
                    }

                    fputcsv($out, [
                        $row['id'],
                        $row['join_date'],
                        $row['last_login'],
                        $row['name'],
                        $row['email'],
                        $row['phone'],
                        $this->roleLabel($row['role'] ?? ''),
                        $row['status'],
                        ! empty($row['email_verified']) ? 'Yes' : 'No',
                        $row['location'],
                        $row['username'] ?? '',
                        $row['studio'] ?? '',
                        $row['studio_address'] ?? '',
                        $row['bookings'],
                        number_format((float) $row['revenue'], 2, '.', ''),
                        $row['designs'],
                        $row['portfolio_items'],
                        $row['availability_slots'],
                        in_array($row['role'], ['artist', 'studio'], true) ? ($row['acquisition_source'] ?? '—') : '',
                        $row['role'] === 'artist' ? ($row['books_mode'] ?? '—') : '',
                        in_array($row['role'], ['artist', 'studio'], true) ? (! empty($row['instagram_connected']) ? 'Yes' : 'No') : '',
                        $row['role'] === 'artist' ? (! empty($row['smart_pricing_on']) ? 'On' : 'Off') : '',
                        $row['role'] === 'artist' ? (! empty($row['guest_spots_on']) ? 'On' : 'Off') : '',
                        $row['role'] === 'artist' ? (! empty($row['faq_on']) ? 'On' : 'Off') : '',
                        $row['role'] === 'artist'
                            ? (! empty($row['google_calendar_connected'])
                                ? ('Connected'.(! empty($row['google_calendar_email']) ? ' ('.$row['google_calendar_email'].')' : ''))
                                : 'Not connected')
                            : '',
                        $row['payment_type'] ?? '',
                        $row['payment_status'] ?? '',
                        is_array($row['styles'] ?? null) ? implode(', ', $row['styles']) : '',
                        $social,
                        $row['currency'] ?? '',
                        $row['timezone'] ?? '',
                    ]);
                }
            });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    private function filteredUsersQuery(Request $request): Builder
    {
        $roleFilter = $request->get('role', 'all');
        $search = trim((string) $request->get('q', ''));
        $statusFilter = $request->get('status', 'all');
        $booksFilter = strtolower(trim((string) $request->get('books', 'all')));
        $payoutsFilter = strtolower(trim((string) $request->get('payouts', 'all')));

        $userDetailWith = Schema::hasColumn('user_details', 'studio_id')
            ? ['userDetail.studio']
            : ['userDetail'];

        $query = User::query()
            ->notDeleted()
            ->with(array_merge($userDetailWith, [
                'consentFormSetting',
                'userStudios' => fn ($q) => $q->where('status', UserStudio::STATUS_ACTIVE)
                    ->with('studio')
                    ->orderBy('id'),
                'payouts' => fn ($q) => $q->where('is_active', true)->orderByDesc('id'),
                'ownedStudio' => fn ($q) => $q->withCount('portfolios')->with([
                    'userStudios' => fn ($linkQuery) => $linkQuery
                        ->whereIn('status', [
                            UserStudio::STATUS_ACTIVE,
                            UserStudio::STATUS_JOIN_PENDING,
                            UserStudio::STATUS_SPLIT_PROPOSED,
                        ])
                        ->with(['user.userDetail'])
                        ->orderByRaw('CASE status WHEN '.UserStudio::STATUS_ACTIVE.' THEN 0 WHEN '.UserStudio::STATUS_SPLIT_PROPOSED.' THEN 1 ELSE 2 END')
                        ->orderBy('id'),
                ]),
                'guestSpots' => fn ($q) => $q->orderByDesc('from_date')->orderByDesc('id'),
            ]))
            ->withCount(['artistDesigns', 'portfolios', 'availabilities'])
            ->where('role', '!=', 'admin');

        if ($roleFilter !== 'all') {
            $query->where('role', $roleFilter);
        }

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('first_name', 'like', "%{$search}%")
                    ->orWhere('last_name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone_number', 'like', "%{$search}%")
                    ->orWhereHas('ownedStudio', function ($studioQuery) use ($search) {
                        $studioQuery->where('name', 'like', "%{$search}%")
                            ->orWhere('username', 'like', "%{$search}%")
                            ->orWhere('city', 'like', "%{$search}%")
                            ->orWhere('country', 'like', "%{$search}%");
                    })
                    ->orWhereHas('userDetail', function ($detailQuery) use ($search) {
                        $detailQuery->where(function ($detailFields) use ($search) {
                            $detailFields->where('user_name', 'like', "%{$search}%");
                            if (Schema::hasColumn('user_details', 'city')) {
                                $detailFields->orWhere('city', 'like', "%{$search}%");
                            }
                            if (Schema::hasColumn('user_details', 'country')) {
                                $detailFields->orWhere('country', 'like', "%{$search}%");
                            }
                            // Legacy columns — dropped after workplaces migration on some DBs.
                            if (Schema::hasColumn('user_details', 'studio_name')) {
                                $detailFields->orWhere('studio_name', 'like', "%{$search}%");
                            }
                        });
                        // Legacy FK user_details.studio_id — may be removed on live.
                        if (Schema::hasColumn('user_details', 'studio_id')) {
                            $detailQuery->orWhereHas('studio', function ($studioQuery) use ($search) {
                                $studioQuery->where('name', 'like', "%{$search}%");
                            });
                        }
                    })
                    ->orWhereHas('userStudios', function ($linkQuery) use ($search) {
                        $linkQuery->where(function ($linkOrStudio) use ($search) {
                            if (Schema::hasColumn('user_studios', 'studio_name')) {
                                $linkOrStudio->where('studio_name', 'like', "%{$search}%");
                            }
                            $linkOrStudio->orWhereHas('studio', function ($studioQuery) use ($search) {
                                $studioQuery->where('name', 'like', "%{$search}%")
                                    ->orWhere('username', 'like', "%{$search}%")
                            ->orWhere('city', 'like', "%{$search}%")
                            ->orWhere('country', 'like', "%{$search}%");
                            });
                        });
                    });
            });
        }

        if ($statusFilter === 'active') {
            $query->where(function ($q) {
                $q->where(function ($artist) {
                    $artist->where('role', 'artist')->where('on_boarding', 'yes');
                })->orWhere(function ($studio) {
                    $studio->where('role', 'studio')->where('on_boarding', 'yes');
                })->orWhere(function ($client) {
                    $client->where('role', 'user')->whereNotNull('email_verified_at');
                });
            });
        } elseif ($statusFilter === 'pending_onboarding') {
            $query->where(function ($q) {
                $q->where(function ($artist) {
                    $artist->where('role', 'artist')->where(function ($onboarding) {
                        $onboarding->whereNull('on_boarding')->orWhere('on_boarding', '!=', 'yes');
                    });
                })->orWhere(function ($studio) {
                    $studio->where('role', 'studio')->where(function ($onboarding) {
                        $onboarding->whereNull('on_boarding')->orWhere('on_boarding', '!=', 'yes');
                    });
                })->orWhere(function ($client) {
                    $client->where('role', 'user')->whereNull('email_verified_at');
                });
            });
        } elseif (preg_match('/^step_([1-6])$/', (string) $statusFilter, $stepMatch)) {
            $step = (int) $stepMatch[1];
            $query->where('role', 'artist')
                ->where(function ($onboarding) {
                    $onboarding->whereNull('on_boarding')->orWhere('on_boarding', '!=', 'yes');
                })
                ->whereHas('userDetail', function (Builder $detailQuery) use ($step) {
                    $detailQuery->where('current_step', $step);
                });
        }

        if (in_array($booksFilter, ['open', 'closed'], true)) {
            $query->where('role', 'artist')
                ->whereHas('userDetail', function (Builder $detailQuery) use ($booksFilter) {
                    if ($booksFilter === 'closed') {
                        $detailQuery->where('availability_status', 'closed');

                        return;
                    }

                    $detailQuery->whereIn('availability_status', [
                        'design_custom',
                        'design_only',
                        'custom_only',
                    ]);
                });
        }

        if (in_array($payoutsFilter, ['connected', 'not_connected'], true)) {
            $query->where('role', 'artist');
            if ($payoutsFilter === 'connected') {
                $query->whereHas('payouts', function (Builder $payoutQuery) {
                    $payoutQuery->where('is_active', true)
                        ->where(function (Builder $connected) {
                            $connected->where('type', 'inkjin_account')
                                ->orWhere('status', 'approved');
                        });
                });
            } else {
                $query->whereDoesntHave('payouts', function (Builder $payoutQuery) {
                    $payoutQuery->where('is_active', true)
                        ->where(function (Builder $connected) {
                            $connected->where('type', 'inkjin_account')
                                ->orWhere('status', 'approved');
                        });
                });
            }
        }

        return $query;
    }

    /**
     * Deactivate or reactivate an artist/studio public presence.
     */
    public function toggleDeactivated(Request $request, int $id): JsonResponse
    {
        $user = User::query()->notDeleted()->findOrFail($id);

        if (! in_array($user->role, ['artist', 'studio'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Only artist and studio accounts can be deactivated.',
            ], 422);
        }

        $shouldDeactivate = $request->boolean('deactivate', ! $user->isDeactivated());
        $email = trim((string) $user->email);
        $firstName = trim((string) ($user->first_name ?: 'there')) ?: 'there';

        $user->forceFill([
            'deactivated_at' => $shouldDeactivate ? now() : null,
            'remember_token' => $shouldDeactivate ? null : $user->remember_token,
        ])->save();

        if ($shouldDeactivate && \Illuminate\Support\Facades\Schema::hasTable('sessions')) {
            \Illuminate\Support\Facades\DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        if ($email !== '') {
            try {
                Mail::to($email)->send(new AdminAccountStatusMail(
                    firstName: $firstName,
                    supportEmail: (string) (config('mail.from.address') ?: 'support@inkjin.com'),
                    deactivated: $shouldDeactivate,
                    loginUrl: route('login'),
                ));
            } catch (Throwable $e) {
                Log::warning('Admin account status email failed', [
                    'user_id' => $user->id,
                    'deactivated' => $shouldDeactivate,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        $label = $user->role === 'studio' ? 'Studio' : 'Artist';

        return response()->json([
            'success' => true,
            'deactivated' => $user->isDeactivated(),
            'message' => $shouldDeactivate
                ? $label.' deactivated. Public page is hidden, dashboard login still works, new payment links are blocked, and a notification email was sent.'
                : $label.' activated. Public page and new payment links are available again, and a notification email was sent.',
        ]);
    }

    /**
     * Close a user account (non-admin) and email them a notice.
     */
    public function destroy(int $id, AdminUserDeletionService $deletionService): JsonResponse
    {
        $user = User::query()->findOrFail($id);

        if ($user->role === 'admin') {
            abort(404);
        }

        if ((int) auth()->id() === (int) $user->id) {
            return response()->json([
                'success' => false,
                'message' => 'You cannot delete your own account.',
            ], 422);
        }

        if ($user->isDeleted()) {
            return response()->json([
                'success' => false,
                'message' => 'This account is already deleted.',
            ], 422);
        }

        try {
            $deleted = $deletionService->delete($user);
        } catch (\InvalidArgumentException $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        } catch (Throwable $e) {
            Log::error('Admin user delete failed', [
                'user_id' => $id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Could not delete this user. Please try again.',
            ], 500);
        }

        return response()->json([
            'success' => true,
            'message' => 'Account closed. Bookings and payouts were kept. A notification email was sent to '.$deleted['email'].'.',
            'user' => $deleted,
        ]);
    }

    /**
     * Get user details for modal/API.
     */
    public function show($id): JsonResponse
    {
        $user = User::with([
            'userDetail.studio',
            'ownedStudio.userStudios' => fn ($q) => $q
                ->whereIn('status', [
                    UserStudio::STATUS_ACTIVE,
                    UserStudio::STATUS_JOIN_PENDING,
                    UserStudio::STATUS_SPLIT_PROPOSED,
                ])
                ->with(['user.userDetail'])
                ->orderBy('id'),
            'availabilities',
        ])->findOrFail($id);

        if ($user->role === 'admin') {
            abort(404);
        }

        $userDetail = $user->userDetail;
        $timezone = $userDetail ? ($userDetail->timezone ?? 'UTC') : 'UTC';

        $availabilities = $user->availabilities->map(function ($availability) use ($timezone, $userDetail) {
            if ($userDetail && $timezone !== 'UTC') {
                try {
                    $startTime = Carbon::createFromFormat('Y-m-d H:i:s', date('Y-m-d').' '.$availability->start_time, 'UTC')
                        ->setTimezone($timezone)
                        ->format('H:i');
                    $endTime = Carbon::createFromFormat('Y-m-d H:i:s', date('Y-m-d').' '.$availability->end_time, 'UTC')
                        ->setTimezone($timezone)
                        ->format('H:i');

                    return [
                        'id' => $availability->id,
                        'day_of_week' => $availability->day_of_week,
                        'start_time' => $startTime,
                        'end_time' => $endTime,
                    ];
                } catch (\Exception $e) {
                    return [
                        'id' => $availability->id,
                        'day_of_week' => $availability->day_of_week,
                        'start_time' => $availability->start_time,
                        'end_time' => $availability->end_time,
                    ];
                }
            }

            return [
                'id' => $availability->id,
                'day_of_week' => $availability->day_of_week,
                'start_time' => $availability->start_time,
                'end_time' => $availability->end_time,
            ];
        });

        return response()->json([
            'success' => true,
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'email' => $user->email,
                'phone_number' => $user->phone_number,
                'role' => $user->role,
                'email_verified_at' => $user->email_verified_at,
                'on_boarding' => $user->on_boarding,
                'created_at' => $user->created_at,
                'hear_about_us' => $user->hear_about_us,
                'acquisition_source' => in_array($user->role, ['artist', 'studio'], true)
                    ? $this->formatAcquisitionSource($user->hear_about_us)
                    : null,
            ],
            'userDetail' => $this->userDetailPayload($userDetail),
            'studio' => $this->ownedStudioPayload($user->ownedStudio),
            'availabilities' => $availabilities,
        ]);
    }

    /**
     * @param  array<int|string, string>  $styleLabels
     * @param  array<int, array{bookings:int,revenue:float}>  $bookingStats
     * @return array<string, mixed>
     */
    /**
     * Admin-facing timestamps are shown in Greece time (EET/EEST, DST-aware).
     */
    private const ADMIN_DISPLAY_TIMEZONE = 'Europe/Athens';

    private function adminDisplayTime(?\DateTimeInterface $time, string $format): string
    {
        if ($time === null) {
            return 'Never';
        }

        return Carbon::instance($time)->setTimezone(self::ADMIN_DISPLAY_TIMEZONE)->format($format);
    }

    private function mapUserForAdminList(
        User $user,
        array $styleLabels,
        array $bookingStats,
        ?string $deleteBlockReason = null
    ): array {

        $detail = $user->userDetail;
        $ownedStudio = $user->ownedStudio;
        $isArtist = $user->role === 'artist';
        $isStudio = $user->role === 'studio';
        $stats = $bookingStats[$user->id] ?? ['bookings' => 0, 'revenue' => 0.0];

        $studioLinks = [];
        $defaultRevenueArtistPercent = null;

        if ($isStudio) {
            $locationParts = array_filter([
                trim((string) ($ownedStudio?->city ?? '')),
                trim((string) ($ownedStudio?->country ?? '')),
            ]);
            $avatar = $ownedStudio?->image_url ?: ($ownedStudio?->logo_url ?: $detail?->avatar);
            $phone = $user->phone_number
                ?: ($ownedStudio?->business_phone ?: ($detail?->mobile_number ?: '—'));
            $username = $ownedStudio?->username ?: $detail?->user_name;
            $studioName = trim((string) ($ownedStudio?->name ?? '')) ?: '—';
            $studioAddress = $this->composeAddressLine([
                'street_number' => $ownedStudio?->street_number,
                'street_name' => $ownedStudio?->street_name,
                'address' => $ownedStudio?->address,
                'postal_code' => $ownedStudio?->postal_code,
                'city' => $ownedStudio?->city,
                'state' => $ownedStudio?->state,
                'country' => $ownedStudio?->country,
            ]) ?: trim((string) ($detail?->studio_address ?? ''));
            $currency = $ownedStudio?->currency ?: $detail?->currency;
            $timezone = $ownedStudio?->timezone ?: $detail?->timezone;
            $styles = $this->resolveStyleLabels($ownedStudio?->tattoo_styles, $styleLabels);
            $social = $this->resolveStudioSocialLinks($ownedStudio);
            $instagramConnected = filled($ownedStudio?->instagram_access_token);
            [$paymentType, $paymentStatus] = $this->resolveStudioPaymentDisplay($ownedStudio);
            $defaultRevenueArtistPercent = $ownedStudio?->default_revenue_artist_percent;
            $studioLinks = $this->mapStudioArtistLinks($ownedStudio?->userStudios ?? collect());
        } else {
        $locationParts = array_filter([
            trim((string) ($detail?->city ?? '')),
            trim((string) ($detail?->country ?? '')),
        ]);
            $avatar = $detail?->avatar;
            $phone = $user->phone_number ?: ($detail?->mobile_number ?: '—');
            $username = $detail?->user_name;
            $studioName = ($detail?->resolvedStudioName() ?: '—');
            $studioAddress = $detail
                ? (trim((string) $detail->publicStudioAddressLine())
                    ?: $this->composeAddressLine([
                        'street_number' => $detail->street_number,
                        'street_name' => $detail->street_name,
                        'address' => $detail->studio_address,
                        'postal_code' => $detail->postal_code,
                        'city' => $detail->city,
                        'state' => $detail->state,
                        'country' => $detail->country,
                    ]))
                : '';
            $currency = $detail?->currency;
            $timezone = $detail?->timezone;
            $styles = $isArtist ? $this->resolveStyleLabels($detail?->tattoo_styles, $styleLabels) : [];
            $social = $isArtist ? $this->resolveSocialLinks($detail) : [];
            $instagramConnected = $isArtist ? filled($detail?->instagram_access_token) : null;
            [$paymentType, $paymentStatus] = $isArtist
                ? $this->resolveArtistPaymentDisplay($user, $detail)
                : [null, null];
            if ($isArtist) {
                $studioLinks = $this->mapArtistStudioLinks($user->userStudios);
                if ($studioLinks !== [] && ($studioName === '—' || $studioName === '')) {
                    $studioName = $studioLinks[0]['studio_name'] ?? '—';
                }
                if (($studioAddress === '' || $studioAddress === null) && $studioLinks !== []) {
                    $studioAddress = (string) ($studioLinks[0]['address'] ?? '');
                }
            }
        }

        $location = $locationParts !== [] ? implode(', ', $locationParts) : '—';

        $status = $this->resolveUserStatus($user);
        $onboardingProgress = null;
        if ($user->on_boarding !== 'yes') {
            if ($isArtist) {
                $onboardingProgress = OnboardingProgress::for($detail);
            } elseif ($isStudio) {
                $onboardingProgress = StudioOnboardingProgress::for($user, $ownedStudio);
            }
        }

        return [
            'id' => $user->id,
            'name' => $isStudio
                ? (trim((string) ($ownedStudio?->name ?? '')) ?: ($user->name ?: 'N/A'))
                : ($user->name ?: 'N/A'),
            'initials' => strtoupper(substr($user->first_name ?? 'U', 0, 1).substr($user->last_name ?? '', 0, 1)),
            'avatar' => $avatar,
            'email' => $user->email,
            'phone' => $phone,
            'role' => $user->role,
            'role_label' => $this->roleLabel($user->role),
            'username' => $username,
            'studio' => $studioName,
            'location' => $location,
            'styles' => $styles,
            'social' => $social,
            'instagram' => ($isArtist || $isStudio) ? $this->instagramFromSocial($social) : null,
            'bookings' => (int) $stats['bookings'],
            'revenue' => (float) $stats['revenue'],
            'designs' => $isArtist ? (int) $user->artist_designs_count : 0,
            'portfolio_items' => $isArtist
                ? (int) $user->portfolios_count
                : ($isStudio ? (int) ($ownedStudio?->portfolios_count ?? 0) : 0),
            'availability_slots' => $isArtist ? (int) $user->availabilities_count : 0,
            'status' => $status['label'],
            'status_key' => $status['key'],
            'join_date' => $user->created_at?->format('Y-m-d') ?? '—',
            'join_date_label' => $user->created_at?->format('M j, Y') ?? '—',
            'last_login' => $this->adminDisplayTime($user->last_login_at, 'Y-m-d H:i T'),
            'last_login_label' => $this->adminDisplayTime($user->last_login_at, 'M j, Y g:i A T'),
            'email_verified' => (bool) $user->email_verified_at,
            'on_boarding_complete' => $user->on_boarding === 'yes',
            'onboarding_progress' => $onboardingProgress,
            'scheduling_type' => $detail?->scheduling_type,
            'scheduling_mode' => $isArtist ? $this->formatSchedulingMode($detail?->scheduling_type) : null,
            'books_mode' => $isArtist ? $this->formatBooksMode($detail?->availability_status) : null,
            'availability_status' => $detail?->availability_status,
            'instagram_connected' => $instagramConnected,
            'smart_pricing_on' => $isArtist ? (($detail?->pricing_type ?? 'manual') === 'smart') : null,
            'guest_spots_on' => $isArtist ? (bool) ($detail?->display_guest_spots ?? false) : null,
            'faq_on' => $isArtist ? (bool) ($detail?->display_faq ?? false) : null,
            'consent_form_on' => $isArtist ? (bool) ($user->consentFormSetting?->send_automatically ?? false) : null,
            'payment_type' => $paymentType,
            'payment_status' => $paymentStatus,
            'google_calendar_connected' => $isArtist ? ! empty($detail?->google_calendar_token) : null,
            'google_calendar_email' => $isArtist ? $this->resolveGoogleCalendarEmail($detail) : null,
            'studio_address' => $studioAddress !== '' ? $studioAddress : null,
            'studio_type' => $isStudio ? ($ownedStudio?->studio_type ?: null) : null,
            'studio_email' => $isStudio ? ($ownedStudio?->contact_email ?: $ownedStudio?->email) : null,
            'studio_phone' => $isStudio ? ($ownedStudio?->business_phone ?: null) : null,
            'studio_maps' => $isStudio
                ? ($ownedStudio?->google_maps_link ?: null)
                : ($isArtist ? ($detail?->google_maps_link ?: null) : null),
            'default_revenue_artist_percent' => $isStudio ? $defaultRevenueArtistPercent : null,
            'default_revenue_split_label' => $isStudio
                ? $this->formatRevenueSplitLabel($defaultRevenueArtistPercent)
                : null,
            'studio_links' => ($isArtist || $isStudio) ? $studioLinks : [],
            'joined_artists' => $isStudio ? $studioLinks : [],
            'joined_artists_count' => $isStudio ? count($studioLinks) : 0,
            'guest_spots' => $isArtist ? $this->mapArtistGuestSpots($user->guestSpots ?? collect()) : [],
            'currency' => $currency,
            'timezone' => $timezone,
            'acquisition_source' => ($isArtist || $isStudio)
                ? $this->formatAcquisitionSource($user->hear_about_us)
                : null,
            'acquisition_source_key' => ($isArtist || $isStudio)
                ? (trim((string) ($user->hear_about_us ?? '')) ?: null)
                : null,
            'delete_block_reason' => $deleteBlockReason,
            'is_deactivated' => $user->isDeactivated(),
            'deactivated_at' => $user->deactivated_at?->toIso8601String(),
        ];
    }

    /**
     * @param  Collection<int, UserStudio>|iterable<int, UserStudio>  $links
     * @return list<array<string, mixed>>
     */
    private function mapArtistStudioLinks($links): array
    {
        $items = [];
        foreach ($links as $link) {
            if (! $link instanceof UserStudio) {
                continue;
            }
            if ((int) $link->status !== UserStudio::STATUS_ACTIVE) {
                continue;
            }

            $studio = $link->studio;
            $studioName = trim((string) ($studio?->name ?: $link->studio_name ?: ''));
            $artistPercent = $link->revenue_split;
            $address = $this->composeAddressLine([
                'street_number' => $link->street_number ?: $studio?->street_number,
                'street_name' => $link->street_name ?: $studio?->street_name,
                'address' => $link->studio_address ?: $studio?->address,
                'postal_code' => $link->postal_code ?: $studio?->postal_code,
                'city' => $link->city ?: $studio?->city,
                'state' => $link->state ?: $studio?->state,
                'country' => $link->country ?: $studio?->country,
            ]);
            $relationship = trim((string) ($link->relationship ?? ''));
            if ($relationship !== '') {
                $relationship = ucwords(str_replace('_', ' ', $relationship));
            }

            $items[] = [
                'studio_name' => $studioName !== '' ? $studioName : '—',
                'studio_id' => $link->studio_id ? (int) $link->studio_id : null,
                'studio_username' => trim((string) ($studio?->username ?? '')) ?: null,
                'address' => $address !== '' ? $address : null,
                'city' => trim((string) ($link->city ?: $studio?->city ?: '')) ?: null,
                'country' => trim((string) ($link->country ?: $studio?->country ?: '')) ?: null,
                'maps_link' => trim((string) ($link->google_maps_link ?: $studio?->google_maps_link ?: '')) ?: null,
                'artist_percent' => $artistPercent !== null ? (int) $artistPercent : null,
                'studio_percent' => $artistPercent !== null ? max(0, 100 - (int) $artistPercent) : null,
                'is_payout_split' => $link->isRevenueSplitPayout(),
                'split_label' => $this->formatRevenueSplitLabel($artistPercent),
                'relationship' => $relationship !== '' ? $relationship : null,
                'connection_type' => $link->connection_type ?: null,
                'is_bookpay_studio' => (int) ($link->studio_id ?? 0) > 0,
            ];
        }

        return $items;
    }

    /**
     * @param  Collection<int, \App\Models\GuestSpot>|iterable<int, \App\Models\GuestSpot>  $spots
     * @return list<array<string, mixed>>
     */
    private function mapArtistGuestSpots($spots): array
    {
        $items = [];
        foreach ($spots as $spot) {
            if (! $spot instanceof \App\Models\GuestSpot) {
                continue;
            }

            $spot->ensureCompletedStatus();
            $city = trim((string) ($spot->city ?? ''));
            $country = trim((string) ($spot->country ?? ''));
            $studioName = trim((string) ($spot->studio_name ?? ''));
            $address = $this->composeAddressLine([
                'street_number' => $spot->street_number ?? null,
                'street_name' => $spot->street_name ?? null,
                'address' => $spot->studio_address ?? null,
                'postal_code' => $spot->postal_code ?? null,
                'city' => $spot->studio_city ?: $city,
                'state' => $spot->studio_state ?? null,
                'country' => $spot->studio_country ?: $country,
            ]);
            $dates = '';
            if ($spot->from_date && $spot->to_date) {
                $dates = $spot->from_date->format('M j, Y').' – '.$spot->to_date->format('M j, Y');
            } elseif ($spot->from_date) {
                $dates = $spot->from_date->format('M j, Y');
            }

            $capacity = (int) ($spot->number_of_spots ?? 0);
            $remaining = $spot->tracksSpotCapacity() ? (int) ($spot->remaining_spots ?? 0) : null;

            $items[] = [
                'id' => (int) $spot->id,
                'city' => $city !== '' ? $city : '—',
                'country' => $country !== '' ? $country : null,
                'studio_name' => $studioName !== '' ? $studioName : null,
                'address' => $address !== '' ? $address : null,
                'dates' => $dates !== '' ? $dates : null,
                'status' => (string) ($spot->effectiveStatusKey() ?? $spot->status ?? '—'),
                'slots_total' => $capacity > 0 ? $capacity : null,
                'slots_remaining' => $remaining,
            ];
        }

        return $items;
    }

    /**
     * @param  array{street_number?:mixed,street_name?:mixed,address?:mixed,postal_code?:mixed,city?:mixed,state?:mixed,country?:mixed}  $parts
     */
    private function composeAddressLine(array $parts): string
    {
        $street = trim(trim((string) ($parts['street_number'] ?? '')).' '.trim((string) ($parts['street_name'] ?? '')));
        if ($street === '') {
            $street = trim((string) ($parts['address'] ?? ''));
        }

        $cityLine = implode(', ', array_values(array_filter([
            trim((string) ($parts['postal_code'] ?? '')),
            trim((string) ($parts['city'] ?? '')),
            trim((string) ($parts['state'] ?? '')),
            trim((string) ($parts['country'] ?? '')),
        ], fn (string $part) => $part !== '')));

        return trim(implode(', ', array_values(array_filter([$street, $cityLine], fn (string $part) => $part !== ''))));
    }

    /**
     * @return array{0:?string,1:?string} [payment_type_label, payment_status_label]
     */
    private function resolveArtistPaymentDisplay(User $user, $detail): array
    {
        $typeKey = trim((string) ($detail?->payment_type ?? ''));
        $active = null;
        if ($user->relationLoaded('payouts')) {
            $active = $user->payouts->first();
        } elseif ($detail) {
            $active = $detail->activePayout();
        }

        if ($typeKey === '' && filled($active?->stripe_account_id)) {
            $typeKey = UserPayout::TYPE_ARTIST;
        }

        $typeLabel = match ($typeKey) {
            UserPayout::TYPE_ARTIST => 'Artist Stripe',
            UserPayout::TYPE_STUDIO => 'Studio revenue split',
            UserPayout::TYPE_INKJIN => 'Inkjin account',
            '' => 'Not set',
            default => ucwords(str_replace('_', ' ', $typeKey)),
        };

        // Studio revenue split: the artist's share still goes to the artist's own Stripe account,
        // so the status below is the artist's Stripe status, as for a direct artist account.
        if (! $active || ! filled($active->stripe_account_id)) {
            return [$typeLabel === 'Not set' ? 'Artist Stripe' : $typeLabel, 'Not connected'];
        }

        if (! empty($active->stripe_requirement)) {
            return [$typeLabel, 'Action required'];
        }

        return [$typeLabel, $this->formatPayoutStatusLabel($active->status)];
    }

    /**
     * @param  \App\Models\Studio|null  $ownedStudio
     * @return array{0:?string,1:?string}
     */
    private function resolveStudioPaymentDisplay($ownedStudio): array
    {
        $payout = $ownedStudio?->activePayout();
        if ($payout && filled($payout->stripe_account_id)) {
            $status = ! empty($payout->stripe_requirement)
                ? 'Action required'
                : $this->formatPayoutStatusLabel($payout->status);

            return ['Stripe', $status];
        }

        if ($ownedStudio && method_exists($ownedStudio, 'hasSkippedStripeSetup') && $ownedStudio->hasSkippedStripeSetup()) {
            return ['Skipped', 'Skipped'];
        }

        return ['Stripe', 'Not connected'];
    }

    private function formatPayoutStatusLabel(mixed $status): string
    {
        $key = strtolower(trim((string) ($status ?? '')));

        return match ($key) {
            UserPayout::STATUS_APPROVED => 'Active',
            UserPayout::STATUS_PENDING => 'Pending',
            UserPayout::STATUS_DRAFT => 'Draft',
            UserPayout::STATUS_DISCONNECTED => 'Disconnected',
            UserPayout::STATUS_REJECTED => 'Rejected',
            'skipped' => 'Skipped',
            '' => 'Connected',
            default => ucfirst($key),
        };
    }

    /**
     * @param  Collection<int, UserStudio>|iterable<int, UserStudio>  $links
     * @return list<array{artist_name:string,artist_id:?int,artist_percent:?int,studio_percent:?int,is_payout_split:bool,split_label:string,relationship:?string}>
     */
    private function mapStudioArtistLinks($links): array
    {
        $items = [];
        foreach ($links as $link) {
            if (! $link instanceof UserStudio) {
                continue;
            }

            $status = (int) $link->status;
            if (! in_array($status, [
                UserStudio::STATUS_ACTIVE,
                UserStudio::STATUS_JOIN_PENDING,
                UserStudio::STATUS_SPLIT_PROPOSED,
            ], true)) {
                continue;
            }

            $artist = $link->user;
            $artistName = trim((string) ($artist?->name ?? ''));
            if ($artistName === '') {
                $artistName = trim((string) ($artist?->email ?? '')) ?: 'Artist #'.($link->user_id ?: '—');
            }
            $username = trim((string) ($artist?->userDetail?->user_name ?? ''));
            $artistPercent = $link->revenue_split;
            $relationship = trim((string) ($link->relationship ?? ''));
            if ($relationship !== '') {
                $relationship = str_replace('_', ' ', $relationship);
                $relationship = ucwords($relationship);
            }

            $items[] = [
                'artist_name' => $artistName,
                'artist_id' => $link->user_id ? (int) $link->user_id : null,
                'artist_email' => trim((string) ($artist?->email ?? '')) ?: null,
                'artist_username' => $username !== '' ? '@'.$username : null,
                'artist_percent' => $artistPercent !== null ? (int) $artistPercent : null,
                'studio_percent' => $artistPercent !== null ? max(0, 100 - (int) $artistPercent) : null,
                'is_payout_split' => $link->isRevenueSplitPayout(),
                'split_label' => $this->formatRevenueSplitLabel($artistPercent),
                'relationship' => $relationship !== '' ? $relationship : null,
                'status' => $status,
                'status_label' => match ($status) {
                    UserStudio::STATUS_ACTIVE => 'Joined',
                    UserStudio::STATUS_JOIN_PENDING => 'Join pending',
                    UserStudio::STATUS_SPLIT_PROPOSED => 'Split proposed',
                    default => 'Linked',
                },
                'joined_via' => $this->formatJoinedVia($link->joined_via ?? null),
                'connection_type' => $link->connection_type ?: null,
            ];
        }

        return $items;
    }

    private function formatJoinedVia(mixed $joinedVia): ?string
    {
        $key = trim((string) ($joinedVia ?? ''));
        if ($key === '') {
            return null;
        }

        return match ($key) {
            UserStudio::JOINED_VIA_INVITE => 'Invite',
            UserStudio::JOINED_VIA_JOIN_REQUEST => 'Join request',
            UserStudio::JOINED_VIA_DIRECT => 'Direct',
            default => ucwords(str_replace('_', ' ', $key)),
        };
    }

    private function formatRevenueSplitLabel(mixed $artistPercent): string
    {
        if ($artistPercent === null || $artistPercent === '') {
            return 'No revenue split';
        }

        $artist = max(0, min(100, (int) $artistPercent));
        $studio = 100 - $artist;

        return "{$artist}% artist / {$studio}% studio";
    }

    private function roleLabel(?string $role): string
    {
        return match ($role) {
            'artist' => 'Artist',
            'studio' => 'Studio',
            'user' => 'Client',
            default => ucfirst((string) $role),
        };
    }

    private function resolveGoogleCalendarEmail($detail): ?string
    {
        if (! $detail) {
            return null;
        }

        return $detail->resolvedGoogleCalendarEmail();
    }

    private function formatBooksMode(?string $availabilityStatus): string
    {
        return match (strtolower(trim((string) $availabilityStatus))) {
            'design_custom' => 'Open (Available Designs + Custom)',
            'design_only' => 'Open (Available Designs Only)',
            'custom_only' => 'Open (Custom Only)',
            'closed' => 'Books Closed',
            default => '—',
        };
    }

    private function formatSchedulingMode(?string $schedulingType): string
    {
        return match (strtolower(trim((string) $schedulingType))) {
            'auto' => 'Auto',
            'managed' => 'Managed',
            default => '—',
        };
    }

    private function formatAcquisitionSource(?string $source): string
    {
        $key = strtolower(trim((string) $source));
        if ($key === '') {
            return '—';
        }

        return match ($key) {
            'instagram' => 'Instagram',
            'friend' => 'Friend / Referral',
            'inkjin_team' => 'Inkjin team',
            'google' => 'Google / Search',
            'ai' => 'AI (ChatGPT, Claude, Gemini, etc.)',
            'convention' => 'Tattoo Convention',
            'blog' => 'Blog / Article',
            'tiktok' => 'TikTok',
            'other' => 'Other',
            default => ucwords(str_replace(['_', '-'], ' ', $key)),
        };
    }

    /**
     * @return array{label:string,key:string}
     */
    private function resolveUserStatus(User $user): array
    {
        if ($user->isDeactivated() && in_array($user->role, ['artist', 'studio'], true)) {
            return ['label' => 'Deactivated', 'key' => 'deactivated'];
        }

        if (in_array($user->role, ['artist', 'studio'], true)) {
            return $user->on_boarding === 'yes'
                ? ['label' => 'Active', 'key' => 'active']
                : ['label' => 'Pending Onboarding', 'key' => 'pending_onboarding'];
        }

        return $user->email_verified_at
            ? ['label' => 'Active', 'key' => 'active']
            : ['label' => 'Pending Onboarding', 'key' => 'pending_onboarding'];
    }

    /**
     * @param  mixed  $tattooStyles
     * @param  array<int|string, string>  $styleLabels
     * @return list<string>
     */
    private function resolveStyleLabels($tattooStyles, array $styleLabels): array
    {
        if (! is_array($tattooStyles)) {
            return [];
        }

        $styles = [];
        $primary = $tattooStyles['primary_style'] ?? null;
        if (is_string($primary) && $primary !== '') {
            $styles[] = $styleLabels[$primary] ?? ucwords(str_replace('-', ' ', $primary));
        }

        $others = $tattooStyles['other_styles'] ?? [];
        if (! is_array($others) && array_is_list($tattooStyles)) {
            $others = $tattooStyles;
        }

        foreach ($others as $style) {
            if (! is_string($style) || $style === '') {
                continue;
            }
            $styles[] = $styleLabels[$style] ?? ucwords(str_replace('-', ' ', $style));
        }

        return array_values(array_unique($styles));
    }

    /**
     * @return list<array{label:string,url:string,handle:?string}>
     */
    private function resolveSocialLinks($detail): array
    {
        if (! $detail) {
            return [];
        }

        $links = is_array($detail->social_links) ? $detail->social_links : [];
        $platforms = [
            'website' => 'Website',
            'instagram' => 'Instagram',
            'tiktok' => 'TikTok',
            'youtube' => 'YouTube',
            'facebook' => 'Facebook',
        ];

        $items = [];
        foreach ($platforms as $key => $label) {
            $url = trim((string) ($links[$key] ?? ''));
            if ($url === '') {
                continue;
            }
            $items[] = [
                'label' => $label,
                'url' => $url,
                'handle' => $key === 'instagram' ? $this->instagramHandleFromUrl($url) : null,
            ];
        }

        // Connected Instagram account when no manual social link was saved.
        $connectedUsername = trim((string) ($detail->instagram_username ?? ''));
        if ($connectedUsername !== '') {
            $alreadyHasInstagram = collect($items)->contains(fn (array $item) => $item['label'] === 'Instagram');
            if (! $alreadyHasInstagram) {
                $items[] = [
                    'label' => 'Instagram',
                    'url' => 'https://www.instagram.com/'.ltrim($connectedUsername, '@/'),
                    'handle' => '@'.ltrim($connectedUsername, '@/'),
                ];
            }
        }

        return $items;
    }

    /**
     * @return array{url:string,handle:string}|null
     */
    private function resolveInstagram($detail): ?array
    {
        return $this->instagramFromSocial($this->resolveSocialLinks($detail));
    }

    /**
     * @param  list<array{label:string,url:string,handle:?string}>  $social
     * @return array{url:string,handle:string}|null
     */
    private function instagramFromSocial(array $social): ?array
    {
        foreach ($social as $item) {
            if (($item['label'] ?? '') === 'Instagram') {
                return [
                    'url' => $item['url'],
                    'handle' => $item['handle'] ?: $item['url'],
                ];
            }
        }

        return null;
    }

    /**
     * @return list<array{label:string,url:string,handle:?string}>
     */
    private function resolveStudioSocialLinks($studio): array
    {
        if (! $studio) {
            return [];
        }

        $links = is_array($studio->links) ? $studio->links : [];
        $platforms = [
            'website' => 'Website',
            'instagram' => 'Instagram',
            'tiktok' => 'TikTok',
            'youtube' => 'YouTube',
            'facebook' => 'Facebook',
        ];

        $items = [];
        foreach ($platforms as $key => $label) {
            $url = trim((string) ($links[$key] ?? ''));
            if ($url === '') {
                continue;
            }
            $items[] = [
                'label' => $label,
                'url' => $url,
                'handle' => $key === 'instagram' ? $this->instagramHandleFromUrl($url) : null,
            ];
        }

        $connectedUsername = trim((string) ($studio->instagram_username ?? ''));
        if ($connectedUsername !== '') {
            $alreadyHasInstagram = collect($items)->contains(fn (array $item) => $item['label'] === 'Instagram');
            if (! $alreadyHasInstagram) {
                $items[] = [
                    'label' => 'Instagram',
                    'url' => 'https://www.instagram.com/'.ltrim($connectedUsername, '@/'),
                    'handle' => '@'.ltrim($connectedUsername, '@/'),
                ];
            }
        }

        return $items;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function ownedStudioPayload($studio): ?array
    {
        if (! $studio) {
            return null;
        }

        return [
            'id' => $studio->id,
            'name' => $studio->name,
            'username' => $studio->username,
            'email' => $studio->email,
            'contact_email' => $studio->contact_email,
            'business_phone' => $studio->business_phone,
            'address' => $studio->address,
            'city' => $studio->city,
            'state' => $studio->state,
            'postal_code' => $studio->postal_code,
            'country' => $studio->country,
            'google_maps_link' => $studio->google_maps_link,
            'studio_type' => $studio->studio_type,
            'currency' => $studio->currency,
            'timezone' => $studio->timezone,
            'default_revenue_artist_percent' => $studio->default_revenue_artist_percent,
            'instagram_username' => $studio->instagram_username,
            'instagram_connected' => filled($studio->instagram_access_token),
            'stripe_skipped' => $studio->hasSkippedStripeSetup(),
            'stripe_account_id' => $studio->resolveStripeAccountId(),
        ];
    }

    private function instagramHandleFromUrl(string $url): ?string
    {
        $path = trim((string) (parse_url($url, PHP_URL_PATH) ?? ''), '/');
        if ($path === '') {
            return null;
        }

        $segment = explode('/', $path)[0] ?? '';
        $segment = trim($segment);
        if ($segment === '') {
            return null;
        }

        return '@'.ltrim($segment, '@/');
    }

    /**
     * @param  list<int>  $userIds
     * @return array<int, array{bookings:int,revenue:float}>
     */
    private function bookingStatsForUsers(array $userIds, string $roleFilter): array
    {
        if ($userIds === []) {
            return [];
        }

        $stats = [];

        if (! in_array($roleFilter, ['user', 'studio'], true)) {
            $artistRows = Booking::query()
                ->selectRaw('artist_user_id as user_id')
                ->selectRaw('COUNT(*) as bookings')
                ->selectRaw('COALESCE(SUM(total_amount_paid), 0) as revenue')
                ->whereIn('artist_user_id', $userIds)
                ->whereIn('status', ['confirmed', 'completed'])
                ->groupBy('artist_user_id')
                ->get();

            foreach ($artistRows as $row) {
                $stats[(int) $row->user_id] = [
                    'bookings' => (int) $row->bookings,
                    'revenue' => (float) $row->revenue,
                ];
            }
        }

        if (! in_array($roleFilter, ['artist', 'studio'], true)) {
            $clientRows = Booking::query()
                ->selectRaw('user_id')
                ->selectRaw('COUNT(*) as bookings')
                ->selectRaw('COALESCE(SUM(total_amount_paid), 0) as revenue')
                ->whereIn('user_id', $userIds)
                ->whereIn('status', ['confirmed', 'completed', 'cancelled', 'no_show'])
                ->groupBy('user_id')
                ->get();

            foreach ($clientRows as $row) {
                $userId = (int) $row->user_id;
                if (! isset($stats[$userId])) {
                    $stats[$userId] = ['bookings' => 0, 'revenue' => 0.0];
                }
                $stats[$userId]['bookings'] += (int) $row->bookings;
                $stats[$userId]['revenue'] += (float) $row->revenue;
            }
        }

        return $stats;
    }

    /**
     * @param  Builder<User>  $query
     */
    private function applyUserSort(Builder $query, string $sort, string $roleFilter): void
    {
        $usersTable = $query->getModel()->getTable();
        $bookingsTable = (new Booking)->getTable();

        if ($sort === 'name') {
            $query->orderBy($usersTable.'.first_name')->orderBy($usersTable.'.last_name');

            return;
        }

        if ($sort === 'bookings' || $sort === 'revenue') {
            $metric = $sort === 'bookings'
                ? 'COUNT(*)'
                : 'COALESCE(SUM(total_amount_paid), 0)';

            if ($roleFilter === 'artist') {
                $expression = "(
                    SELECT {$metric}
                    FROM {$bookingsTable}
                    WHERE {$bookingsTable}.artist_user_id = {$usersTable}.id
                      AND {$bookingsTable}.status IN ('confirmed', 'completed')
                )";
            } elseif ($roleFilter === 'user') {
                $expression = "(
                    SELECT {$metric}
                    FROM {$bookingsTable}
                    WHERE {$bookingsTable}.user_id = {$usersTable}.id
                      AND {$bookingsTable}.status IN ('confirmed', 'completed', 'cancelled', 'no_show')
                )";
            } else {
                $expression = "(
                    COALESCE((
                        SELECT {$metric}
                        FROM {$bookingsTable}
                        WHERE {$bookingsTable}.artist_user_id = {$usersTable}.id
                          AND {$bookingsTable}.status IN ('confirmed', 'completed')
                    ), 0)
                    +
                    COALESCE((
                        SELECT {$metric}
                        FROM {$bookingsTable}
                        WHERE {$bookingsTable}.user_id = {$usersTable}.id
                          AND {$bookingsTable}.status IN ('confirmed', 'completed', 'cancelled', 'no_show')
                    ), 0)
                )";
            }

            $query->orderByRaw("{$expression} DESC")
                ->orderByDesc($usersTable.'.created_at');

            return;
        }

        $query->orderByDesc($usersTable.'.created_at');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function userDetailPayload($userDetail): ?array
    {
        if (! $userDetail) {
            return null;
        }

        return [
            'user_name' => $userDetail->user_name,
            'avatar' => $userDetail->avatar,
            'mobile_number' => $userDetail->mobile_number,
            'studio_name' => $userDetail->studio_name,
            'studio_address' => $userDetail->studio_address,
            'street_name' => $userDetail->street_name,
            'street_number' => $userDetail->street_number,
            'city' => $userDetail->city,
            'state' => $userDetail->state,
            'postal_code' => $userDetail->postal_code,
            'country' => $userDetail->country,
            'google_maps_link' => $userDetail->google_maps_link,
            'workspace_type' => $userDetail->workspace_type,
            'currency' => $userDetail->currency,
            'timezone' => $userDetail->timezone,
            'date_time_format' => $userDetail->date_time_format,
            'minimum_deposit_amount' => $userDetail->minimum_deposit_amount,
            'minimum_deposit_type' => $userDetail->minimum_deposit_type,
            'cancellation_window' => $userDetail->cancellation_window,
            'reschedule_times' => $userDetail->reschedule_times,
            'scheduling_type' => $userDetail->scheduling_type,
            'payment_type' => $userDetail->payment_type,
            'payment_status' => $userDetail->payment_status,
            'require_consultation' => (bool) $userDetail->require_consultation,
            'session_type' => $userDetail->session_type,
            'session_duration_minutes' => $userDetail->session_duration_minutes,
            'consultation_timing' => $userDetail->consultation_timing,
            'google_calendar_connected' => ! empty($userDetail->google_calendar_token),
            'current_step' => $userDetail->current_step,
            'completed_steps' => $userDetail->completed_steps,
        ];
    }
}
