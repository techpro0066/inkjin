<?php

namespace App\Console\Commands;

use App\Models\UserDetail;
use App\Models\UserPayout;
use App\Services\StripeConnectService;
use App\Support\StripeConnectCountries;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;

class SyncUserDetailCurrenciesCommand extends Command
{
    protected $signature = 'user-details:sync-stripe-currency
                            {--dry-run : Report changes without writing}
                            {--no-stripe-api : Only use bank-country mapping (skip Stripe API)}';

    protected $description = 'Set user_details.currency from the active Stripe payout account; null when no active Stripe account';

    public function handle(StripeConnectService $stripeConnect): int
    {
        if (! Schema::hasTable('user_details') || ! Schema::hasColumn('user_details', 'currency')) {
            $this->error('user_details.currency is not available.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $useStripeApi = ! (bool) $this->option('no-stripe-api') && $stripeConnect->isConfigured();
        $stats = $this->syncAll($stripeConnect, $useStripeApi, $dryRun);

        $this->info(sprintf(
            'user_details currency sync%s: scanned=%d updated=%d set_null=%d unchanged=%d failed=%d',
            $dryRun ? ' (dry-run)' : '',
            $stats['scanned'],
            $stats['updated'],
            $stats['set_null'],
            $stats['unchanged'],
            $stats['failed'],
        ));

        return self::SUCCESS;
    }

    /**
     * @return array{scanned:int,updated:int,set_null:int,unchanged:int,failed:int}
     */
    public function syncAll(StripeConnectService $stripeConnect, bool $useStripeApi, bool $dryRun = false): array
    {
        $stats = [
            'scanned' => 0,
            'updated' => 0,
            'set_null' => 0,
            'unchanged' => 0,
            'failed' => 0,
        ];

        UserDetail::query()
            ->orderBy('id')
            ->chunkById(200, function ($details) use ($stripeConnect, $useStripeApi, $dryRun, &$stats) {
                foreach ($details as $detail) {
                    $stats['scanned']++;
                    try {
                        $result = $this->syncOne($detail, $stripeConnect, $useStripeApi, $dryRun);
                        $stats[$result]++;
                    } catch (\Throwable $e) {
                        $stats['failed']++;
                        $this->warn('Failed user_detail #'.$detail->id.': '.$e->getMessage());
                    }
                }
            });

        return $stats;
    }

    /**
     * @return 'updated'|'set_null'|'unchanged'
     */
    private function syncOne(
        UserDetail $detail,
        StripeConnectService $stripeConnect,
        bool $useStripeApi,
        bool $dryRun
    ): string {
        $active = null;
        if (Schema::hasTable('user_payouts') && $detail->user_id) {
            $active = UserPayout::activeForUser((int) $detail->user_id);
        }

        $accountId = trim((string) ($active?->stripe_account_id ?? ''));
        $hasActiveStripe = $active && $accountId !== '';

        $nextCurrency = null;
        if ($hasActiveStripe) {
            if ($useStripeApi) {
                $nextCurrency = $stripeConnect->resolveCurrencyForAccount($accountId);
            }
            if ($nextCurrency === null) {
                $country = strtoupper(trim((string) ($active->payout_bank_country ?? '')));
                $nextCurrency = $country !== ''
                    ? StripeConnectCountries::currencyForCountry($country)
                    : null;
            }
            if ($nextCurrency !== null) {
                $nextCurrency = strtoupper(trim($nextCurrency));
            }
        }

        $previous = $detail->currency !== null && $detail->currency !== ''
            ? strtoupper(trim((string) $detail->currency))
            : null;

        if ($previous === $nextCurrency) {
            return 'unchanged';
        }

        if (! $dryRun) {
            $detail->currency = $nextCurrency;
            $detail->save();
        }

        return $nextCurrency === null ? 'set_null' : 'updated';
    }
}
