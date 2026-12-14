<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            if (! Schema::hasColumn('bookings', 'stripe_charge_id')) {
                $table->string('stripe_charge_id', 255)->nullable()->after('payment_intent_id');
            }
            if (! Schema::hasColumn('bookings', 'stripe_funds_status')) {
                $table->string('stripe_funds_status', 32)->default('unknown')->after('stripe_charge_id');
            }
            if (! Schema::hasColumn('bookings', 'stripe_funds_available_at')) {
                $table->timestamp('stripe_funds_available_at')->nullable()->after('stripe_funds_status');
            }
            if (! Schema::hasColumn('bookings', 'stripe_settlement_synced_at')) {
                $table->timestamp('stripe_settlement_synced_at')->nullable()->after('stripe_funds_available_at');
            }
            if (! Schema::hasColumn('bookings', 'payout_funds_summary')) {
                $table->string('payout_funds_summary', 32)->default('none')->after('stripe_settlement_synced_at');
            }
        });

        Schema::table('balance_collections', function (Blueprint $table) {
            if (! Schema::hasColumn('balance_collections', 'stripe_charge_id')) {
                $table->string('stripe_charge_id', 255)->nullable()->after('payment_intent_id');
            }
            if (! Schema::hasColumn('balance_collections', 'stripe_funds_status')) {
                $table->string('stripe_funds_status', 32)->default('unknown')->after('stripe_charge_id');
            }
            if (! Schema::hasColumn('balance_collections', 'stripe_funds_available_at')) {
                $table->timestamp('stripe_funds_available_at')->nullable()->after('stripe_funds_status');
            }
            if (! Schema::hasColumn('balance_collections', 'stripe_settlement_synced_at')) {
                $table->timestamp('stripe_settlement_synced_at')->nullable()->after('stripe_funds_available_at');
            }
        });

        Schema::table('artist_payouts', function (Blueprint $table) {
            if (! Schema::hasColumn('artist_payouts', 'funds_status_at_attempt')) {
                $table->string('funds_status_at_attempt', 32)->nullable()->after('failure_reason');
            }
            if (! Schema::hasColumn('artist_payouts', 'funds_blocked_reason')) {
                $table->string('funds_blocked_reason', 64)->nullable()->after('funds_status_at_attempt');
            }
        });
    }

    public function down(): void
    {
        Schema::table('artist_payouts', function (Blueprint $table) {
            foreach (['funds_blocked_reason', 'funds_status_at_attempt'] as $column) {
                if (Schema::hasColumn('artist_payouts', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('balance_collections', function (Blueprint $table) {
            foreach ([
                'stripe_settlement_synced_at',
                'stripe_funds_available_at',
                'stripe_funds_status',
                'stripe_charge_id',
            ] as $column) {
                if (Schema::hasColumn('balance_collections', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('bookings', function (Blueprint $table) {
            foreach ([
                'payout_funds_summary',
                'stripe_settlement_synced_at',
                'stripe_funds_available_at',
                'stripe_funds_status',
                'stripe_charge_id',
            ] as $column) {
                if (Schema::hasColumn('bookings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};