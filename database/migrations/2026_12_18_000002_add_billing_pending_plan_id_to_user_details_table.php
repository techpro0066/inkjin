<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Downgrades wait for the renewal date: the plan the artist moves to then (with billing_pending_period). */
    public function up(): void
    {
        Schema::table('user_details', function (Blueprint $table) {
            $table->unsignedBigInteger('billing_pending_plan_id')->nullable()->after('billing_schedule_id');
        });
    }

    public function down(): void
    {
        Schema::table('user_details', function (Blueprint $table) {
            $table->dropColumn('billing_pending_plan_id');
        });
    }
};
