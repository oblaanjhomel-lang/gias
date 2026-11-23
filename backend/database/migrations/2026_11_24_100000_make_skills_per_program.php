<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 5R: skills belong to a program; partners accept programs and set needs per program.
 *
 * Existing data: every skill and every partner need moves to BSIT (the original skills list
 * was the BSIT/IT list), and each partner that had needs now accepts BSIT.
 */
return new class extends Migration
{
    public function up(): void
    {
        $bsit = DB::table('programs')->where('code', 'BSIT')->value('id');
        $hasData = DB::table('skills')->exists() || DB::table('partner_skill')->exists();
        if ($hasData && $bsit === null) {
            throw new RuntimeException('Existing skills must move to the BSIT program, but no program with code BSIT exists. Run the ProgramSeeder first.');
        }

        // 1. skills.program_id
        Schema::table('skills', function (Blueprint $table) {
            $table->foreignId('program_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            $table->dropUnique(['name']);
        });
        DB::table('skills')->update(['program_id' => $bsit]);
        Schema::table('skills', function (Blueprint $table) {
            $table->foreignId('program_id')->nullable(false)->change();
            $table->unique(['program_id', 'name']);
        });

        // 2. partner_programs
        Schema::create('partner_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('industry_partner_id')->constrained()->cascadeOnDelete();
            $table->foreignId('program_id')->constrained()->cascadeOnDelete();
            $table->unique(['industry_partner_id', 'program_id']);
        });
        $partnersWithNeeds = DB::table('partner_skill')->distinct()->pluck('industry_partner_id');
        DB::table('partner_programs')->insert(
            $partnersWithNeeds->map(fn ($id) => ['industry_partner_id' => $id, 'program_id' => $bsit])->all(),
        );

        // 3. partner_skill.program_id
        Schema::table('partner_skill', function (Blueprint $table) {
            $table->foreignId('program_id')->nullable()->after('industry_partner_id')->constrained()->cascadeOnDelete();
            $table->dropUnique(['industry_partner_id', 'skill_id']);
        });
        DB::table('partner_skill')->update(['program_id' => $bsit]);
        Schema::table('partner_skill', function (Blueprint $table) {
            $table->foreignId('program_id')->nullable(false)->change();
            $table->unique(['industry_partner_id', 'program_id', 'skill_id']);
        });

        // 5. partner_trait_preferences (informational only)
        Schema::create('partner_trait_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('industry_partner_id')->constrained()->cascadeOnDelete();
            $table->string('trait', 30);
            $table->unique(['industry_partner_id', 'trait']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_trait_preferences');

        Schema::table('partner_skill', function (Blueprint $table) {
            $table->dropUnique(['industry_partner_id', 'program_id', 'skill_id']);
            $table->dropConstrainedForeignId('program_id');
            $table->unique(['industry_partner_id', 'skill_id']);
        });

        Schema::dropIfExists('partner_programs');

        Schema::table('skills', function (Blueprint $table) {
            $table->dropUnique(['program_id', 'name']);
            $table->dropConstrainedForeignId('program_id');
            $table->unique('name');
        });
    }
};
