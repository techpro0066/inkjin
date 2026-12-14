<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Services\BookingStripeFundsService;
use App\Support\StripeFundsStatus;
use Illuminate\Console\Command;

class SyncBookingStripeFundsCommand extends Command
{
    protected $signature = 'bookings:sync-stripe-funds {--limit=200 : Max bookings to sync}';

    protected $description = 'Refresh Stripe incoming/available settlement status for gated bookings';

    public function handle(BookingStripeFundsService $funds): int
    {
        $limit = max(1, (int) $this->option('limit'));
        $synced = 0;

        Booking::query()
            ->where('payment_status', 'paid')
            ->whereIn('payout_funds_summary', [
                StripeFundsStatus::SUMMARY_INCOMING,
                StripeFundsStatus::SUMMARY_PARTIAL,
                StripeFundsStatus::SUMMARY_NONE,
            ])
            ->orderByDesc('id')
            ->limit($limit)
            ->get()
            ->each(function (Booking $booking) use ($funds, &$synced) {
                if (! $funds->gateAppliesToBooking($booking)) {
                    return;
                }

                $funds->syncBooking($booking);
                $synced++;
            });

        $this->info("Synced Stripe funds status for {$synced} booking(s).");

        return self::SUCCESS;
    }
}