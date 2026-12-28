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
        // Activities & budget: what staff plan to do to reach each target.
        Schema::create('activities', function (Blueprint $table) {
            $table->id('seq');
            $table->string('id', 40)->unique();
            $table->unsignedSmallInteger('plan_year');
            $table->string('user_id', 40)->nullable();
            $table->string('indicator_id', 40);
            $table->text('activity');
            $table->unsignedTinyInteger('from_month');
            $table->unsignedTinyInteger('to_month');
            $table->decimal('budget', 15, 2)->nullable();
            $table->string('source')->nullable(); // fund source
            $table->timestamps();

            $table->foreign(['plan_year', 'indicator_id'])->references(['plan_year', 'id'])->on('indicators')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activities');
    }
};
