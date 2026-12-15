<?php

namespace App\Providers;

use App\Models\Booking;
use App\Models\ChatChannel;
use App\Models\User;
use App\Observers\BookingObserver;
use App\Services\StreamChatService;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (! $this->app->runningInConsole()) {
            $request = request();
            if ($request->hasHeader('Host')) {
                URL::forceRootUrl($request->getSchemeAndHttpHost().rtrim($request->getBaseUrl(), '/'));
            }
        }

        Booking::observe(BookingObserver::class);

        // Track last login (password, signed links, remember-me restore). Stored in UTC.
        Event::listen(Login::class, function (Login $event): void {
            if (! $event->user instanceof User) {
                return;
            }

            $now = now();

            try {
                User::query()
                    ->whereKey($event->user->getKey())
                    ->toBase()
                    ->update(['last_login_at' => $now]);
                $event->user->setAttribute('last_login_at', $now);
            } catch (\Throwable $e) {
                Log::warning('Unable to record last login time', [
                    'user_id' => $event->user->getKey(),
                    'error' => $e->getMessage(),
                ]);
            }
        });

        View::composer([
            'layouts.user_dashboard_layout',
            'layouts.artist_dashboard_layout',
            'layouts.components.user_sidebar',
            'layouts.components.artist_sidebar',
        ], function ($view): void {
            $user = Auth::user();

            if (! $user instanceof User || ! in_array($user->role, ['user', 'artist'], true)) {
                $view->with('chatBadgeEnabled', false);
                $view->with('showPayoutSetupBanner', false);
                $view->with('payoutDashboardNotice', null);

                return;
            }

            $streamChat = app(StreamChatService::class);

            $view->with('chatBadgeEnabled', $streamChat->isConfigured()
                && ChatChannel::query()->forUser($user->id)->exists());

            $payoutDashboardNotice = null;
            if ($user->role === 'artist') {
                $userDetail = $user->userDetail;
                if ($userDetail?->relationLoaded('studio') !== true && ($userDetail?->payment_type ?? '') === 'studio_account') {
                    $userDetail?->loadMissing('studio');
                }
                $payoutDashboardNotice = app(\App\Services\ArtistPayoutService::class)
                    ->payoutDashboardNotice($userDetail);
            }

            $view->with('payoutDashboardNotice', $payoutDashboardNotice);
            $view->with('showPayoutSetupBanner', $payoutDashboardNotice !== null);
        });
    }
}
