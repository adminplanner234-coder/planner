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
        // Monthly accomplishment reports.
        Schema::create('submissions', function (Blueprint $table) {
            $table->id('seq');
            $table->string('id', 40)->unique();
            $table->unsignedSmallInteger('plan_year');
            $table->string('user_id', 40);
            $table->string('indicator_id', 40);
            $table->unsignedTinyInteger('month'); // 0 = January ... 11 = December
            $table->double('value')->nullable();
            $table->text('remarks')->nullable();
            $table->json('attachments')->nullable(); // proof files: [{id, name, size, type, description}]
            $table->string('status', 20); // draft | submitted | returned | approved
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('reviewed_at')->nullable();
            $table->string('reviewer_id', 40)->nullable();
            $table->text('comment')->nullable(); // the admin's comment when returning a report
            $table->timestamps();

            $table->unique(['plan_year', 'user_id', 'indicator_id', 'month']);
            $table->index(['plan_year', 'status']);
            $table->foreign(['plan_year', 'indicator_id'])->references(['plan_year', 'id'])->on('indicators')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('submissions');
    }
};
