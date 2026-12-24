<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Which admin plan the account is currently on. NULL = no plan assigned yet
     * (e.g. Founding accounts, or before plan selection is built).
     */
    public function up(): void
    {
        if (Schema::hasColumn('user_details', 'plan_id')) {
            return;
        }

        Schema::table('user_details', function (Blueprint $table) {
            $table->foreignId('plan_id')
                ->nullable()
                ->default(null)
                ->constrained('plans')
                ->nullOnDelete();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('user_details', 'plan_id')) {
            return;
        }

        Schema::table('user_details', function (Blueprint $table) {
            $table->dropConstrainedForeignId('plan_id');
        });
    }
};
