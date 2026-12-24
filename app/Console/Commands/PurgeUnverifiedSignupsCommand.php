<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\AdminUserDeletionService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Accounts that never verified their email are deleted 15 days after signing up: the same delete
 * as the admin's (login and profile anonymised, the email freed to sign up again), without the
 * "account closed" email, since the address was never confirmed. Accounts with any booking,
 * request or subscription are left alone.
 */
class PurgeUnverifiedSignupsCommand extends Command
{
    protected $signature = 'signups:purge-unverified
                            {--days=15 : Delete unverified accounts older than this many days}
                            {--dry-run : List matches without deleting}';

    protected $description = 'Delete accounts that have not verified their email within 15 days of signing up';

    public function handle(AdminUserDeletionService $deletion): int
    {
        $days = max(1, (int) $this->option('days'));
        $dryRun = (bool) $this->option('dry-run');

        $query = User::query()
            ->whereNull('email_verified_at')
            ->whereNull('deleted_at')
            ->where('created_at', '<', now()->subDays($days))
            ->where(fn ($q) => $q->where('role', '!=', 'admin')->orWhereNull('role'));

        // Never touch an account that has real activity.
        foreach ([['bookings', 'user_id'], ['bookings', 'artist_user_id'], ['booking_requests', 'user_id'], ['booking_requests', 'artist_id'],
            ['custom_requests', 'user_id'], ['custom_requests', 'artist_id']] as [$table, $column]) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, $column)) {
                $query->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from($table)->whereColumn("{$table}.{$column}", 'users.id'));
            }
        }
        if (Schema::hasColumn('user_details', 'billing_subscription_id')) {
            $query->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('user_details')
                ->whereColumn('user_details.user_id', 'users.id')
                ->whereNotNull('user_details.billing_subscription_id'));
        }

        $users = $query->orderBy('id')->get();
        if ($users->isEmpty()) {
            $this->info('No unverified accounts older than '.$days.' days.');

            return self::SUCCESS;
        }

        $this->info(($dryRun ? '[dry-run] Would delete ' : 'Deleting ').$users->count().' unverified account(s).');

        $deleted = 0;
        foreach ($users as $user) {
            if ($dryRun) {
                $this->line(" - #{$user->id} {$user->email} ({$user->role}, signed up {$user->created_at})");

                continue;
            }

            try {
                $deletion->delete($user, notify: false);
                $deleted++;
                Log::info('Deleted unverified account', [
                    'user_id' => $user->id,
                    'role' => $user->role,
                    'created_at' => $user->created_at?->toDateTimeString(),
                ]);
            } catch (Throwable $e) {
                Log::warning('Could not delete unverified account', ['user_id' => $user->id, 'error' => $e->getMessage()]);
            }
        }

        if (! $dryRun) {
            $this->info("Deleted {$deleted} unverified account(s).");
        }

        return self::SUCCESS;
    }
}
