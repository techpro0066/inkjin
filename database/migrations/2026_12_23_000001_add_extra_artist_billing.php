<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Studios pay for artists above their plan's included number.
     *  - billing_extra_artists: extra spots paid for the current period (charged when added).
     *  - billing_extra_artists_next: extra spots billed at the next renewal (lower after a removal).
     *  - studio_artist_charges: one row per "artist added" charge, for support and checks.
     */
    public function up(): void
    {
        Schema::table('user_details', function (Blueprint $table) {
            if (! Schema::hasColumn('user_details', 'billing_extra_artists')) {
                $table->unsignedSmallInteger('billing_extra_artists')->default(0)->after('billing_pending_plan_id');
            }
            if (! Schema::hasColumn('user_details', 'billing_extra_artists_next')) {
                $table->unsignedSmallInteger('billing_extra_artists_next')->default(0)->after('billing_extra_artists');
            }
        });

        if (! Schema::hasTable('studio_artist_charges')) {
            Schema::create('studio_artist_charges', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('studio_user_id')->index();
                $table->unsignedBigInteger('studio_id')->nullable()->index();
                $table->unsignedBigInteger('artist_user_id')->nullable();
                $table->string('artist_email')->nullable();
                $table->unsignedBigInteger('plan_id')->nullable();
                $table->string('billing_period', 10)->nullable();
                $table->unsignedSmallInteger('spots')->default(1);
                $table->unsignedInteger('days_left')->nullable();
                $table->unsignedInteger('days_in_period')->nullable();
                $table->decimal('amount', 10, 2);
                $table->string('currency', 3);
                $table->string('stripe_invoice_id')->nullable();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('studio_artist_charges');
        Schema::table('user_details', function (Blueprint $table) {
            $table->dropColumn(['billing_extra_artists', 'billing_extra_artists_next']);
        });
    }
};
