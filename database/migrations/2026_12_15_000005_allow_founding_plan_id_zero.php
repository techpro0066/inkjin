<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * plan_id = 0 means "Founding plan" (not a row in `plans`), so the foreign keys to `plans`
 * are replaced with plain indexes. Existing founding artists are backfilled to 0.
 */
return new class extends Migration
{
    private const FOUNDING_CUTOFF = '2027-01-01 00:00:00';

    public function up(): void
    {
        $this->dropForeignIfExists('user_details', 'user_details_plan_id_foreign', 'plan_id');
        $this->dropForeignIfExists('plan_trials', 'plan_trials_previous_plan_id_foreign', 'previous_plan_id');

        // Artists who signed up before the cutoff are on the Founding plan.
        DB::table('user_details')
            ->whereNull('plan_id')
            ->whereIn('user_id', function ($query) {
                $query->select('id')
                    ->from('users')
                    ->where('role', 'artist')
                    ->where('created_at', '<', self::FOUNDING_CUTOFF);
            })
            ->update(['plan_id' => 0]);
    }

    public function down(): void
    {
        DB::table('user_details')->where('plan_id', 0)->update(['plan_id' => null]);
        DB::table('plan_trials')->where('previous_plan_id', 0)->update(['previous_plan_id' => null]);

        Schema::table('user_details', function (Blueprint $table) {
            $table->dropIndex('user_details_plan_id_index');
            $table->foreign('plan_id')->references('id')->on('plans')->nullOnDelete();
        });
        Schema::table('plan_trials', function (Blueprint $table) {
            $table->dropIndex('plan_trials_previous_plan_id_index');
            $table->foreign('previous_plan_id')->references('id')->on('plans')->nullOnDelete();
        });
    }

    private function dropForeignIfExists(string $table, string $foreignKey, string $column): void
    {
        $hasForeign = collect(Schema::getForeignKeys($table))
            ->contains(fn (array $fk) => ($fk['name'] ?? '') === $foreignKey);

        Schema::table($table, function (Blueprint $blueprint) use ($hasForeign, $foreignKey, $table, $column) {
            if ($hasForeign) {
                $blueprint->dropForeign($foreignKey);
                // MySQL keeps the FK's index under the FK name; drop it and add a clearly named one.
                $blueprint->dropIndex($foreignKey);
            }
            $blueprint->index($column, "{$table}_{$column}_index");
        });
    }
};
