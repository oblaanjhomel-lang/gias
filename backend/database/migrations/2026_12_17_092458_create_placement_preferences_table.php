<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Student-preference placement: a student's ranked choices of Industry Partner (1 = first
 * choice, at most 3). submitted_at orders the students when the coordinator places by
 * preference: earlier choices are served first.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('placement_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->foreignId('industry_partner_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('choice');
            $table->timestamp('submitted_at');
            $table->timestamps();

            $table->unique(['student_id', 'choice']);
            $table->unique(['student_id', 'industry_partner_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('placement_preferences');
    }
};
