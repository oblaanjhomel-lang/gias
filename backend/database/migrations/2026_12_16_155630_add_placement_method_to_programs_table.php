<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * How a program places its students: skills (skills test + recommendations, the default) or
 * random_draw (no skills test; GIAS draws students in random order and gives each the nearest
 * partner with an open slot).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->string('placement_method', 20)->default('skills')->after('required_ojt_hours');
        });
    }

    public function down(): void
    {
        Schema::table('programs', function (Blueprint $table) {
            $table->dropColumn('placement_method');
        });
    }
};
