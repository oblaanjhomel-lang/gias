<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Photo check-in attempts: every attempt is kept (audit trail), passing or not. Within
        // gias.check_in.window_minutes of a slot's first attempt the student may retry; the kept
        // attempt (first passing, else best face score) is linked from its DTR slot below.
        Schema::create('dtr_check_ins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deployment_id')->constrained()->cascadeOnDelete();
            $table->date('log_date');
            $table->string('slot', 6); // am_in | am_out | pm_in | pm_out
            $table->timestamp('attempted_at'); // server time: the slot's time comes from here
            // Liveness: the random prompt the server issued, and whether the phone saw it done in time.
            $table->string('prompt', 12);
            $table->boolean('liveness_passed');
            // Face: similarity (0–1) of the check-in face to the approved enrolment.
            $table->decimal('face_score', 3, 2);
            $table->boolean('face_passed');
            // Location: where the phone was, how far from the partner's pin, against which radius.
            $table->magellanPoint('location', 4326)->nullable();
            $table->unsignedInteger('accuracy_m')->nullable();
            $table->unsignedInteger('distance_m')->nullable();
            $table->unsignedSmallInteger('radius_m');
            $table->boolean('location_passed');
            $table->boolean('pin_confirmed');
            $table->string('photo_path')->nullable(); // private `local` disk
            $table->string('user_agent', 255)->nullable();
            $table->timestamps();

            $table->index(['deployment_id', 'log_date', 'slot']);
        });

        // Which check-in a slot's time came from. Null = typed by hand ("No photo"); editing a
        // checked-in time by hand clears it.
        Schema::table('dtr_entries', function (Blueprint $table) {
            foreach (['am_in', 'am_out', 'pm_in', 'pm_out'] as $slot) {
                $table->foreignId("{$slot}_check_in_id")->nullable()->constrained('dtr_check_ins')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('dtr_entries', function (Blueprint $table) {
            foreach (['am_in', 'am_out', 'pm_in', 'pm_out'] as $slot) {
                $table->dropConstrainedForeignId("{$slot}_check_in_id");
            }
        });

        Schema::dropIfExists('dtr_check_ins');
    }
};
