<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The amount a commission was taken from (the total booking price), for checking fee_total later. */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->decimal('fee_base', 10, 2)->nullable()->after('fee_rate');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropColumn('fee_base');
        });
    }
};
