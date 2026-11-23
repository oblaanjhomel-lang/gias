<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revision R2: deployments close automatically (active → completed → closed).
 * `status` is a plain string column, so `closed` needs no schema change; existing rows are untouched.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('deployments', function (Blueprint $table) {
            $table->timestamp('closed_at')->nullable()->after('completion_note');
        });

        Schema::create('deployment_closures', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deployment_id')->unique()->constrained()->cascadeOnDelete();
            $table->timestamp('closed_at');
            $table->string('trigger'); // report_signed | report_returned | evaluation_reviewed | deployment_completed
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('snapshot'); // signed_hours, required_hours, pending_reports, final_evaluation_status
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('deployment_closures');

        Schema::table('deployments', function (Blueprint $table) {
            $table->dropColumn('closed_at');
        });
    }
};
