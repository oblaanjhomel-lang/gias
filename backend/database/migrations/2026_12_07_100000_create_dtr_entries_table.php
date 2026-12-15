<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revision R5: Daily Time Record. Each day's AM / PM arrival and departure live in dtr_entries;
 * a weekly report's total_hours is the sum of its week's entries (server-computed).
 *
 * Data: every existing weekly report is DELETED (demo data only; DemoSeeder recreates them with
 * DTR entries). weekly_reports.daily_hours is dropped, and tasks becomes nullable because the
 * server auto-creates a week's draft when its first DTR entry is logged.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('weekly_reports')->delete();

        Schema::table('weekly_reports', function (Blueprint $table) {
            $table->dropColumn('daily_hours');
            $table->text('tasks')->nullable()->change();
        });

        Schema::create('dtr_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('deployment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('weekly_report_id')->constrained('weekly_reports')->cascadeOnDelete();
            $table->date('log_date');
            $table->time('am_in')->nullable();
            $table->time('am_out')->nullable();
            $table->time('pm_in')->nullable();
            $table->time('pm_out')->nullable();
            $table->unsignedSmallInteger('minutes'); // computed by the server
            $table->string('remarks', 255)->nullable();
            // Logged more than gias.dtr.late_entry_days after log_date (informational only).
            $table->boolean('late_entry')->default(false);
            $table->timestamps();

            $table->unique(['deployment_id', 'log_date']);
            $table->index('weekly_report_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('dtr_entries');

        DB::table('weekly_reports')->whereNull('tasks')->update(['tasks' => '']);
        Schema::table('weekly_reports', function (Blueprint $table) {
            $table->jsonb('daily_hours')->default('{}');
            $table->text('tasks')->nullable(false)->change();
        });
    }
};
