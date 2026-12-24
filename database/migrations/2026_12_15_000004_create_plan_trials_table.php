<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * History of free trials started by accounts. The plan an account is on right now
     * lives in user_details.plan_id; this table records every trial (used or not).
     */
    public function up(): void
    {
        if (Schema::hasTable('plan_trials')) {
            return;
        }

        Schema::create('plan_trials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            // Kept nullable so trial history survives if an admin deletes a plan.
            $table->foreignId('plan_id')->nullable()->constrained('plans')->nullOnDelete();
            // Plan the account was on before the trial (NULL = Founding / no plan).
            $table->foreignId('previous_plan_id')->nullable()->constrained('plans')->nullOnDelete();
            // Snapshot of the plan's trial length at start, so later admin edits don't change it.
            $table->unsignedSmallInteger('trial_days');
            $table->dateTime('started_at');
            $table->dateTime('ends_at');
            // active | converted (upgraded) | expired (ended without upgrading) | cancelled
            $table->string('status', 20)->default('active');
            $table->dateTime('ended_at')->nullable();
            $table->timestamps();

            // One trial per plan per account.
            $table->unique(['user_id', 'plan_id']);
            // Lets a scheduled job find trials that have run out.
            $table->index(['status', 'ends_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('plan_trials');
    }
};
