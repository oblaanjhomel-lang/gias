<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // When the partner last confirmed their pin as the real site (moving it or "Yes, this is
        // my site"). Null = unconfirmed: any other change of the pin resets it.
        Schema::table('industry_partners', function (Blueprint $table) {
            $table->timestamp('location_confirmed_at')->nullable()->after('geocode_status');
        });

        // A single row: photo check-in settings.
        Schema::create('check_in_settings', function (Blueprint $table) {
            $table->id();
            // How far (metres) a check-in may be from the partner's pin.
            $table->unsignedSmallInteger('radius_m')->default(150);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        DB::table('check_in_settings')->insert(['created_at' => now(), 'updated_at' => now()]);
    }

    public function down(): void
    {
        Schema::dropIfExists('check_in_settings');

        Schema::table('industry_partners', function (Blueprint $table) {
            $table->dropColumn('location_confirmed_at');
        });
    }
};
