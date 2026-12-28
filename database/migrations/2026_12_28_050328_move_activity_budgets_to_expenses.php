<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * An activity stands on its own now (it isn't tied to an indicator), and its budget is the total
     * of its expenses. A budget typed as one amount becomes one expense whose type isn't chosen yet.
     */
    public function up(): void
    {
        foreach (DB::table('activities')->where('budget', '>', 0)->orderBy('seq')->get() as $activity) {
            DB::table('activity_expenses')->insert([
                'id' => 'b'.$activity->id,
                'activity_id' => $activity->id,
                'amount' => $activity->budget,
                'source' => (string) $activity->source,
                'created_at' => $activity->created_at,
                'updated_at' => $activity->updated_at,
            ]);
            DB::table('activities')->where('seq', $activity->seq)->update(['source' => null]); // it's on the expense now
        }

        // History entries about activities no longer mention an indicator.
        DB::table('audit_logs')->where('action', 'like', 'activity.%')->chunkById(500, function ($entries) {
            foreach ($entries as $entry) {
                $refs = json_decode((string) $entry->refs, true) ?: [];
                unset($refs['indicatorId'], $refs['indicatorName']);
                DB::table('audit_logs')->where('seq', $entry->seq)->update(['refs' => json_encode((object) $refs)]);
            }
        }, 'seq');

        Schema::table('activities', function (Blueprint $table) {
            $table->dropForeign(['plan_year', 'indicator_id']);
        });
        // MySQL keeps the index it made for the foreign key.
        if (Schema::hasIndex('activities', 'activities_plan_year_indicator_id_foreign')) {
            Schema::table('activities', function (Blueprint $table) {
                $table->dropIndex('activities_plan_year_indicator_id_foreign');
            });
        }
        Schema::table('activities', function (Blueprint $table) {
            $table->dropColumn(['indicator_id', 'budget']);
            $table->foreign('plan_year')->references('year')->on('plans')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations. Each budget goes back to one amount with one fund source;
     * which indicator an activity was for can't be restored, so indicator_id comes back empty.
     */
    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table) {
            $table->dropForeign(['plan_year']);
        });
        Schema::table('activities', function (Blueprint $table) {
            $table->string('indicator_id', 40)->nullable()->after('user_id');
            $table->decimal('budget', 15, 2)->nullable()->after('to_month');
            $table->foreign(['plan_year', 'indicator_id'])->references(['plan_year', 'id'])->on('indicators')->cascadeOnDelete();
        });

        foreach (DB::table('activity_expenses')->orderBy('seq')->get()->groupBy('activity_id') as $activityId => $expenses) {
            DB::table('activities')->where('id', $activityId)->update(['budget' => $expenses->sum('amount'), 'source' => $expenses->first()->source]);
        }
    }
};
