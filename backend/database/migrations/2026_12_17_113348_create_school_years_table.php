<?php

use App\Support\AcademicTerm;
use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * School years, set by the admin (SchoolYearService). At most one is current; its students are
 * the ones in the current lists. Starting a new year archives the previous year's students.
 *
 * On an existing database, the school year of today's date becomes the current one and every
 * active or pending student is put in it. A fresh (empty) database starts with none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_years', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('ay_start')->unique(); // 2027 = AY 2027–2028
            $table->boolean('is_current')->default(false);
            $table->timestamp('started_at')->nullable();
            $table->foreignId('started_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
        DB::statement('CREATE UNIQUE INDEX school_years_one_current ON school_years (is_current) WHERE is_current');

        Schema::table('students', function (Blueprint $table) {
            $table->foreignId('school_year_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });

        if (DB::table('users')->exists()) {
            $ayStart = AcademicTerm::forDate(CarbonImmutable::now(config('gias.local_timezone')))->ayStart;
            $id = DB::table('school_years')->insertGetId([
                'ay_start' => $ayStart,
                'is_current' => true,
                'started_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('students')
                ->whereIn('user_id', DB::table('users')->where('role', 'student')->whereIn('status', ['active', 'pending'])->select('id'))
                ->update(['school_year_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropConstrainedForeignId('school_year_id');
        });
        Schema::dropIfExists('school_years');
    }
};
