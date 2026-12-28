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
        // The bell: one notification per person per event.
        Schema::create('user_notifications', function (Blueprint $table) {
            $table->id('seq');
            $table->string('id', 40)->unique();
            $table->string('to_user_id', 40);
            $table->unsignedSmallInteger('year');
            $table->string('type', 20); // submitted | withdrew | approved | returned | reopened | reminder
            $table->string('actor_id', 40)->nullable();
            $table->string('submission_id', 40)->nullable();
            $table->string('indicator_id', 40)->nullable();
            $table->unsignedTinyInteger('month')->nullable();
            $table->text('comment')->nullable();
            $table->dateTime('at');
            $table->boolean('read')->default(false);
            $table->timestamps();

            $table->index(['to_user_id', 'year']);
            $table->foreign('to_user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_notifications');
    }
};
