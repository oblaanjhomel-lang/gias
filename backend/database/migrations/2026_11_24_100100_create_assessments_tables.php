<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Module 5R: per-program skills assessment and personality questionnaire.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('program_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20); // skills | personality
            $table->unsignedInteger('version');
            $table->string('title', 150);
            $table->text('instructions')->nullable();
            $table->unsignedSmallInteger('time_limit_minutes')->nullable(); // skills only, 5–180
            $table->unsignedTinyInteger('beginner_min')->default(40);
            $table->unsignedTinyInteger('intermediate_min')->default(60);
            $table->unsignedTinyInteger('advanced_min')->default(80);
            $table->string('status', 20)->default('draft'); // draft | published | archived
            $table->timestamp('published_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['program_id', 'kind', 'version']);
        });
        DB::statement("create unique index assessments_one_published on assessments (program_id, kind) where status = 'published'");

        Schema::create('assessment_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->text('prompt');
            $table->foreignId('skill_id')->nullable()->constrained()->restrictOnDelete(); // skills kind
            $table->string('trait', 30)->nullable(); // personality kind
            $table->boolean('reverse_keyed')->default(false);
            $table->timestamps();

            $table->index(['assessment_id', 'position']);
        });

        Schema::create('assessment_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_item_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->string('label', 500);
            $table->boolean('is_correct')->default(false);
        });

        Schema::create('assessment_attempts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            // Copied from the assessment so "one attempt per student per kind" is a plain index.
            $table->foreignId('program_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 20);
            $table->string('status', 20)->default('in_progress'); // in_progress | submitted | voided
            $table->timestamp('started_at');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->boolean('auto_submitted')->default(false);
            $table->timestamp('consent_at')->nullable();
            $table->jsonb('item_order');
            $table->jsonb('option_order');
            $table->decimal('score_percent', 5, 2)->nullable();
            $table->jsonb('results')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->text('void_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'expires_at']);
        });
        DB::statement("create unique index assessment_attempts_one_live on assessment_attempts (student_id, kind) where status <> 'voided'");

        Schema::create('assessment_answers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('assessment_attempt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assessment_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('assessment_option_id')->nullable()->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('likert')->nullable(); // 1–5
            $table->timestamp('answered_at');

            $table->unique(['assessment_attempt_id', 'assessment_item_id']);
        });

        // Self-rated skill levels are no longer valid: from Module 5R a student's levels come
        // ONLY from their program's skills assessment. Every row is deleted and each new row
        // records the attempt it came from.
        DB::table('student_skill')->delete();
        Schema::table('student_skill', function (Blueprint $table) {
            $table->foreignId('assessment_attempt_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('student_skill', function (Blueprint $table) {
            $table->dropConstrainedForeignId('assessment_attempt_id');
        });
        Schema::dropIfExists('assessment_answers');
        Schema::dropIfExists('assessment_attempts');
        Schema::dropIfExists('assessment_options');
        Schema::dropIfExists('assessment_items');
        Schema::dropIfExists('assessments');
    }
};
