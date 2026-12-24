<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Billing period of the Stripe subscription (monthly / annual), kept even after switching to a free plan. */
    public function up(): void
    {
        Schema::table('user_details', function (Blueprint $table) {
            $table->string('billing_subscription_period', 10)->nullable()->after('billing_subscription_plan_id');
        });
    }

    public function down(): void
    {
        Schema::table('user_details', function (Blueprint $table) {
            $table->dropColumn('billing_subscription_period');
        });
    }
};
