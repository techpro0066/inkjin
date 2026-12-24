<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Yearly → monthly is applied at renewal through a Stripe subscription schedule:
     * the schedule's ID and the period the artist moves to once the paid year ends.
     */
    public function up(): void
    {
        Schema::table('user_details', function (Blueprint $table) {
            $table->string('billing_schedule_id')->nullable()->after('billing_subscription_period');
            $table->string('billing_pending_period', 10)->nullable()->after('billing_schedule_id');
        });
    }

    public function down(): void
    {
        Schema::table('user_details', function (Blueprint $table) {
            $table->dropColumn(['billing_schedule_id', 'billing_pending_period']);
        });
    }
};
