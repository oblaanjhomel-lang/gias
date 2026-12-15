<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A student's enrolled face for photo check-in (1:1 verification), with their consent.
        // The face template is encrypted at rest; the selfie lives on the private `local` disk.
        // Both are wiped when the enrolment is returned or replaced, when the student withdraws
        // consent, and when the account is deactivated.
        Schema::create('face_enrolments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained()->cascadeOnDelete();
            $table->string('status'); // FaceEnrolmentStatus
            $table->text('embedding')->nullable(); // encrypted JSON array of floats
            $table->string('photo_path')->nullable();
            $table->string('consent_version');
            $table->timestamp('consented_at');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();

            $table->index(['student_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('face_enrolments');
    }
};
