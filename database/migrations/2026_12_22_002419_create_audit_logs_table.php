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
        // History: one entry per action, shown on the History screen.
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id('seq');
            $table->string('id', 40)->unique();
            $table->dateTime('at');
            $table->string('user_id', 40)->nullable(); // who did it
            $table->unsignedSmallInteger('year')->index(); // the plan year it belongs to
            $table->string('action', 40); // report.submitted, review.approved, user.added...
            $table->json('refs')->nullable(); // what it was about, so History can filter and link
            $table->text('detail')->nullable();
            $table->timestamps();

            $table->index(['year', 'at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
    }
};
