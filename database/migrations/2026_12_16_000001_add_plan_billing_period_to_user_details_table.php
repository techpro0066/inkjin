<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Billing period the artist chose for their paid plan: 'monthly' or 'annual'.
     * NULL when there is nothing to bill (Founding, a €0 plan, or no plan).
     */
    public function up(): void
    {
        Schema::table('user_details', function (Blueprint $table) {
            $table->string('plan_billing_period', 10)->nullable()->after('plan_id');
        });
    }

    public function down(): void
    {
        Schema::table('user_details', function (Blueprint $table) {
            $table->dropColumn('plan_billing_period');
        });
    }
};
