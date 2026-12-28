<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * The password an admin gave an employee account, encrypted with APP_KEY, so the Users screen can show
     * it again. It stays empty for admins, and for passwords set before this column existed.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->text('issued_password')->nullable()->after('password');
        });
    }

    /**
     * Reverse the migrations. Nobody loses access: signing in only uses the hashed password.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('issued_password');
        });
    }
};
