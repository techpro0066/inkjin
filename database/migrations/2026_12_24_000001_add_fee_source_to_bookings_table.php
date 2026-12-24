<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Whose plan set the fee: 'artist' (their own plan) or 'studio' (the Bookpay studio the booking is at). */
    public function up(): void
    {
        if (Schema::hasColumn('bookings', 'fee_source')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->string('fee_source', 10)->nullable()->after('fee_plan_name');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('bookings', 'fee_source')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('fee_source');
        });
    }
};
