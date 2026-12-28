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
        // One row per plan year. Each year keeps its own indicators, targets, reports and activities.
        Schema::create('plans', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->string('status', 20)->default('draft'); // draft | published
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plans');
    }
};
