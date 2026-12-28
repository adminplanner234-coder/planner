<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // The indicators of each plan year (the 61 rows of the Excel template).
        Schema::create('indicators', function (Blueprint $table) {
            $table->id('seq');
            $table->unsignedSmallInteger('plan_year');
            $table->string('id', 40); // "i4": the same id in every year it was copied to
            $table->unsignedInteger('no');
            $table->string('category', 30);
            $table->string('division', 20);
            $table->text('name');
            $table->double('baseline')->nullable();
            $table->double('target')->nullable(); // percentages are fractions: 0.95 = 95%
            $table->string('type', 20); // count | amount | stock | percent | level
            $table->string('parent_id', 40)->nullable(); // the indicator this one rolls up into
            $table->json('computed')->nullable(); // {"kind":"sum"} or {"kind":"ratio","num":..,"den":..}
            $table->json('target_from')->nullable(); // {"of":..,"factor":..} or {"of":..,"factorOf":..}
            $table->timestamps();

            $table->unique(['plan_year', 'id']);
            $table->foreign('plan_year')->references('year')->on('plans')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('indicators');
    }
};
