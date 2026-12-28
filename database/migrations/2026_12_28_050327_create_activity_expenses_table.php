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
        // An activity's budget: one line for each type of expense, with its own fund source.
        Schema::create('activity_expenses', function (Blueprint $table) {
            $table->id('seq');
            $table->string('id', 40)->unique();
            $table->string('activity_id', 40);
            $table->string('uacs', 20)->default(''); // UACS object code; empty for a budget saved before types existed
            $table->string('expense')->default(''); // the type's name when it was saved
            $table->decimal('amount', 15, 2);
            $table->string('source')->default(''); // fund source
            $table->timestamps();

            $table->foreign('activity_id')->references('id')->on('activities')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('activity_expenses');
    }
};
