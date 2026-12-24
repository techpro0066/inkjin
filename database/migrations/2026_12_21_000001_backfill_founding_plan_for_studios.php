<?php

use App\Support\FoundingPlan;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Studios now choose (and pay for) plans like artists. Studios that signed up before the Founding
 * cutoff and have no plan saved yet are Founding (user_details.plan_id = 0), as artists are.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('user_details')
            ->whereNull('plan_id')
            ->whereIn('user_id', DB::table('users')
                ->select('id')
                ->where('role', 'studio')
                ->where('created_at', '<', FoundingPlan::CUTOFF))
            ->update(['plan_id' => FoundingPlan::PLAN_ID]);
    }

    public function down(): void
    {
        // Data backfill: nothing to undo (Founding studios keep plan_id = 0).
    }
};
