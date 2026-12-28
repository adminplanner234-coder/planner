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
        // Reminders the admin sent to staff with missing reports.
        Schema::create('reminders', function (Blueprint $table) {
            $table->id('seq');
            $table->string('id', 40)->unique();
            $table->dateTime('at');
            $table->unsignedSmallInteger('year');
            $table->json('user_ids');
            $table->unsignedTinyInteger('month');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('reminders');
    }
};
