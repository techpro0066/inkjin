<?php

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withSchedule(function (Schedule $schedule): void {
        $schedule->command('artist-payouts:process')->daily();
        $schedule->command('artist-referrals:process-rewards')->hourly();
        $schedule->command('artists:send-payout-setup-reminders')->daily();
        $schedule->command('signups:purge-unverified-bots')->hourly();
        $schedule->command('signups:purge-unverified')->dailyAt('03:30')->withoutOverlapping();
        $schedule->command('payment-links:send-session-reminders')->hourly();
        $schedule->command('payment-links:send-expiry-reminders')->hourly();
        $schedule->command('consents:send-due')->everyFifteenMinutes();
        $schedule->command('bookings:send-appointment-reminders')->everyFifteenMinutes();
        $schedule->command('bookings:send-cancellation-window-reminders')->everyFifteenMinutes();
        $schedule->command('chat:send-message-emails')->everyMinute();
        $schedule->command('guest-spots:expire-holds')->everyFiveMinutes();
        $schedule->command('plans:expire-trials')->everyFifteenMinutes()->withoutOverlapping();
        $schedule->command('studio-invites:expire')->hourly()->withoutOverlapping();
        $schedule->command('stripe:sync-requirements')->everyFiveMinutes();
    })
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectUsersTo(fn (Request $request) => authenticated_home_url($request->user()));
        $middleware->authenticateSessions();

        $middleware->web(append: [
            \App\Http\Middleware\EnsureAccountIsActive::class,
        ]);

        $middleware->alias([
            'onboarding' => \App\Http\Middleware\CheckOnboarding::class,
            'artist' => \App\Http\Middleware\CheckArtist::class,
            'studio' => \App\Http\Middleware\CheckStudio::class,
            'admin' => \App\Http\Middleware\CheckAdmin::class,
            'user' => \App\Http\Middleware\CheckUser::class,
            'client_password' => \App\Http\Middleware\RequireClientPasswordComplete::class,
        ]);

        $middleware->validateCsrfTokens(except: [
            'webhooks/viva',
            'webhooks/stream-chat',
            'webhooks/stripe-billing',
            'auth/instagram/deauthorize',
            // Public pages may be reverse-proxied from inkjin.com while APIs hit bookpay.inkjin.com.
            // Session cookies are not shared across that hop, so CSRF tokens cannot be validated.
            'api/public/*',
            // Signed studio invite / payout links are opened from email. Accept logs the user in and
            // regenerates the session, which invalidates the page CSRF token before Stripe continue.
            // These routes are already protected by the signed URL middleware.
            'studio/payout-info/*',
            'studio/payout-link/*',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (\Throwable $e, Request $request) {
            if (! $e instanceof HttpExceptionInterface || $e->getStatusCode() !== 419) {
                return null;
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Your session has expired. Please refresh the page and try again.',
                ], 419);
            }

            $appUrl = rtrim((string) config('app.url'), '/');
            $previous = url()->previous();
            $current = url()->current();

            if (
                is_string($previous)
                && $previous !== ''
                && filter_var($previous, FILTER_VALIDATE_URL)
                && str_starts_with($previous, $appUrl)
                && $previous !== $current
            ) {
                return redirect()->to($previous)->with(
                    'status',
                    'Your session expired. Please submit the form again.'
                );
            }

            if ($request->user()) {
                return redirect()->to(authenticated_home_url($request->user()))->with(
                    'status',
                    'Your session expired. Please try again.'
                );
            }

            return redirect()->guest(route('login'))->with(
                'status',
                'Your session expired. Please sign in again.'
            );
        });
    })->create();
