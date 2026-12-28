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
        // How each indicator's annual target is split between staff and months.
        Schema::create('allocations', function (Blueprint $table) {
            $table->id('seq');
            $table->unsignedSmallInteger('plan_year');
            $table->string('indicator_id', 40);
            $table->string('user_id', 40);
            $table->json('months'); // 12 monthly targets, January first
            $table->timestamps();

            $table->unique(['plan_year', 'indicator_id', 'user_id']);
            $table->foreign(['plan_year', 'indicator_id'])->references(['plan_year', 'id'])->on('indicators')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('allocations');
    }
};
