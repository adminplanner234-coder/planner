<?php

use App\Support\Usernames;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Assigned areas of the sample accounts: id => [email, area].
     */
    private const SAMPLE_AREAS = [
        'u1' => ['juan.delacruz@demo.local', 'NC Tagbilaran'],
        'u2' => ['maria.santos@demo.local', 'NC Tubigon'],
        'u3' => ['jose.reyes@demo.local', 'NC Jagna'],
        'u4' => ['ana.villanueva@demo.local', 'NC Carmen'],
        'u5' => ['carlo.mendoza@demo.local', 'Provincial Office'],
        'u6' => ['liza.fernandez@demo.local', 'Provincial Office'],
        'u7' => ['ramon.bautista@demo.local', 'Provincial Office'],
        'u8' => ['grace.aquino@demo.local', 'Provincial Office'],
        'u9' => ['paolo.garcia@demo.local', 'Provincial Office'],
        'u10' => ['kristine.ramos@demo.local', 'Provincial Office'],
    ];

    /**
     * Run the migrations.
     *
     * An account is now one person in one assigned area, and signs in with its own username.
     * Someone who handles several areas has several accounts with the same email.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable()->after('name');
            $table->string('area')->default('')->after('username'); // empty for admins, who see every area
            $table->dropUnique(['email']);
            $table->index('email');
        });

        // Existing accounts get a username from their name. The sample accounts get their sample area;
        // for anyone else the area stays empty until an admin picks one on the Users screen.
        $taken = [];
        foreach (DB::table('users')->orderBy('created_at')->orderBy('id')->get(['id', 'name', 'email', 'role']) as $user) {
            [$email, $sampleArea] = self::SAMPLE_AREAS[$user->id] ?? [null, ''];
            $area = $email === $user->email && $user->role !== 'admin' ? $sampleArea : '';
            $taken[] = $username = Usernames::suggest($user->name, $area, $taken) ?: $user->id;
            DB::table('users')->where('id', $user->id)->update(['username' => $username, 'area' => $area]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('username')->nullable(false)->change();
            $table->unique('username');
        });
    }

    /**
     * Reverse the migrations. This fails while several accounts share an email.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['email']);
            $table->unique('email');
            $table->dropUnique(['username']);
            $table->dropColumn(['username', 'area']);
        });
    }
};
