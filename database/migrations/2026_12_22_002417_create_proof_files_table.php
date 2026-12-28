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
        // Proof files uploaded with reports. The file itself is kept in storage/app/private/proofs.
        Schema::create('proof_files', function (Blueprint $table) {
            $table->string('id', 40)->primary();
            $table->string('user_id', 40)->nullable();
            $table->string('path');
            $table->string('name');
            $table->unsignedBigInteger('size');
            $table->string('mime')->nullable();
            $table->string('description', 255)->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('proof_files');
    }
};
