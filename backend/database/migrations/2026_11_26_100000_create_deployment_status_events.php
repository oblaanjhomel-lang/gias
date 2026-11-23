<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revision R3: deployments can be reopened, so the one-row-per-deployment closure log becomes a
 * status event log (many per deployment). Existing closure rows become `closed` events; their
 * closed_at becomes occurred_at. Nothing else changes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::rename('deployment_closures', 'deployment_status_events');

        Schema::table('deployment_status_events', function (Blueprint $table) {
            $table->dropUnique('deployment_closures_deployment_id_unique');
            $table->renameColumn('closed_at', 'occurred_at');
            $table->string('type')->default('closed')->after('deployment_id'); // closed | reopened
            $table->text('reason')->nullable()->after('trigger');               // required for reopened
            $table->index(['deployment_id', 'occurred_at']);
        });

        // Existing rows got `closed` from the default; new rows always set it.
        DB::statement('ALTER TABLE deployment_status_events ALTER COLUMN type DROP DEFAULT');
    }

    public function down(): void
    {
        DB::table('deployment_status_events')->where('type', 'reopened')->delete();
        // Keep only the latest close per deployment so the unique index can come back.
        DB::statement('DELETE FROM deployment_status_events e USING deployment_status_events n '
            .'WHERE e.deployment_id = n.deployment_id AND e.id < n.id');

        Schema::table('deployment_status_events', function (Blueprint $table) {
            $table->dropIndex(['deployment_id', 'occurred_at']);
            $table->dropColumn(['type', 'reason']);
            $table->renameColumn('occurred_at', 'closed_at');
            $table->unique('deployment_id', 'deployment_closures_deployment_id_unique');
        });

        Schema::rename('deployment_status_events', 'deployment_closures');
    }
};
