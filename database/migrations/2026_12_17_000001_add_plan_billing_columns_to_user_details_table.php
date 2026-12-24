<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Stripe billing for artist plans (platform account, not the artist's Connect account).
     * Card numbers are never stored: only Stripe IDs and what we show (brand, last 4, expiry).
     */
    public function up(): void
    {
        Schema::table('user_details', function (Blueprint $table) {
            $table->string('billing_customer_id')->nullable()->after('plan_billing_period')->index();
            $table->string('billing_payment_method_id')->nullable()->after('billing_customer_id');
            $table->string('billing_card_brand', 30)->nullable()->after('billing_payment_method_id');
            $table->string('billing_card_last4', 4)->nullable()->after('billing_card_brand');
            $table->string('billing_card_exp', 7)->nullable()->after('billing_card_last4');
            $table->string('billing_subscription_id')->nullable()->after('billing_card_exp')->index();
            $table->string('billing_subscription_status', 30)->nullable()->after('billing_subscription_id');
            $table->unsignedBigInteger('billing_subscription_plan_id')->nullable()->after('billing_subscription_status');
            $table->dateTime('billing_current_period_end')->nullable()->after('billing_subscription_plan_id');
            $table->boolean('billing_cancel_at_period_end')->default(false)->after('billing_current_period_end');
            $table->dateTime('billing_payment_failed_at')->nullable()->after('billing_cancel_at_period_end');
        });
    }

    public function down(): void
    {
        Schema::table('user_details', function (Blueprint $table) {
            $table->dropIndex(['billing_customer_id']);
            $table->dropIndex(['billing_subscription_id']);
            $table->dropColumn([
                'billing_customer_id',
                'billing_payment_method_id',
                'billing_card_brand',
                'billing_card_last4',
                'billing_card_exp',
                'billing_subscription_id',
                'billing_subscription_status',
                'billing_subscription_plan_id',
                'billing_current_period_end',
                'billing_cancel_at_period_end',
                'billing_payment_failed_at',
            ]);
        });
    }
};
