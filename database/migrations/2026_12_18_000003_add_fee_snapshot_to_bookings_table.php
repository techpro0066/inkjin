<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Bookpay fee terms copied onto each booking when it's made, so later plan / rate / payer changes
     * never change an existing booking. NULL fee_model = booked before this existed (old rules apply).
     * The client's part stays in platform_fee.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->unsignedBigInteger('fee_plan_id')->nullable()->after('platform_fee'); // 0 = Founding
            $table->string('fee_plan_name', 100)->nullable()->after('fee_plan_id');
            $table->string('fee_model', 15)->nullable()->after('fee_plan_name');      // flat | commission | none
            $table->decimal('fee_rate', 5, 2)->nullable()->after('fee_model');        // commission % (null for flat)
            $table->decimal('fee_total', 10, 2)->nullable()->after('fee_rate');       // Bookpay's whole fee
            $table->string('fee_payer', 10)->nullable()->after('fee_total');          // client | artist | split | none
            $table->decimal('fee_artist_amount', 10, 2)->nullable()->after('fee_payer'); // taken from the payout
            $table->boolean('fee_waived')->default(false)->after('fee_artist_amount');   // referral waiver used
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn(['fee_plan_id', 'fee_plan_name', 'fee_model', 'fee_rate', 'fee_total', 'fee_payer', 'fee_artist_amount', 'fee_waived']);
        });
    }
};
