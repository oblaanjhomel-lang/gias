<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 5R revision: GIAS has NO personality test. Each program has one skills assessment,
 * and a student has one (non-voided) attempt.
 *  - Deletes every personality questionnaire with its items, options, attempts and answers,
 *    and every partner's preferred traits (the table is dropped).
 *  - Drops the kind / trait / reverse_keyed / likert / consent_at columns; assessment items
 *    must now name a skill.
 *  - Re-keys the unique indexes: (program_id, version); one published per program_id;
 *    one non-voided attempt per student_id.
 * Skills assessments, their attempts and student_skill rows are kept unchanged.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('assessment_attempts')->where('kind', 'personality')->delete(); // answers cascade
        DB::table('assessments')->where('kind', 'personality')->delete();         // items, options cascade

        DB::statement('drop index if exists assessments_one_published');
        DB::statement('drop index if exists assessment_attempts_one_live');

        Schema::table('assessments', function (Blueprint $table) {
            $table->dropUnique(['program_id', 'kind', 'version']);
            $table->dropColumn('kind');
            $table->unique(['program_id', 'version']);
        });
        DB::statement("create unique index assessments_one_published on assessments (program_id) where status = 'published'");

        Schema::table('assessment_items', function (Blueprint $table) {
            $table->dropColumn(['trait', 'reverse_keyed']);
        });
        DB::statement('alter table assessment_items alter column skill_id set not null');

        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->dropColumn(['kind', 'consent_at']);
        });
        DB::statement("create unique index assessment_attempts_one_live on assessment_attempts (student_id) where status <> 'voided'");

        Schema::table('assessment_answers', function (Blueprint $table) {
            $table->dropColumn('likert');
        });

        Schema::dropIfExists('partner_trait_preferences');
    }

    /**
     * Restores the columns and indexes (as skills-only data); the deleted personality data and
     * trait preferences can't be brought back.
     */
    public function down(): void
    {
        Schema::create('partner_trait_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('industry_partner_id')->constrained()->cascadeOnDelete();
            $table->string('trait', 30);
            $table->unique(['industry_partner_id', 'trait']);
            $table->timestamps();
        });

        Schema::table('assessment_answers', function (Blueprint $table) {
            $table->unsignedTinyInteger('likert')->nullable();
        });

        DB::statement('drop index if exists assessment_attempts_one_live');
        Schema::table('assessment_attempts', function (Blueprint $table) {
            $table->string('kind', 20)->default('skills');
            $table->timestamp('consent_at')->nullable();
        });
        DB::statement("create unique index assessment_attempts_one_live on assessment_attempts (student_id, kind) where status <> 'voided'");

        DB::statement('alter table assessment_items alter column skill_id drop not null');
        Schema::table('assessment_items', function (Blueprint $table) {
            $table->string('trait', 30)->nullable();
            $table->boolean('reverse_keyed')->default(false);
        });

        DB::statement('drop index if exists assessments_one_published');
        Schema::table('assessments', function (Blueprint $table) {
            $table->dropUnique(['program_id', 'version']);
            $table->string('kind', 20)->default('skills');
            $table->unique(['program_id', 'kind', 'version']);
        });
        DB::statement("create unique index assessments_one_published on assessments (program_id, kind) where status = 'published'");
    }
};
