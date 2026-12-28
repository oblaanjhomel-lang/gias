<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Institutes group the programs. An Institute Dean (users.role = dean) belongs to one institute,
 * and an institute has at most one ACTIVE dean. InstituteSeeder adds DNSC's institutes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('institutes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique();
            $table->string('name');
            $table->timestamps();
        });

        Schema::table('programs', function (Blueprint $table) {
            $table->foreignId('institute_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('institute_id')->nullable()->after('program_id')->constrained()->nullOnDelete();
        });

        DB::statement("CREATE UNIQUE INDEX users_one_active_dean_per_institute ON users (institute_id) WHERE role = 'dean' AND status = 'active'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS users_one_active_dean_per_institute');
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('institute_id'));
        Schema::table('programs', fn (Blueprint $table) => $table->dropConstrainedForeignId('institute_id'));
        Schema::dropIfExists('institutes');
    }
};
