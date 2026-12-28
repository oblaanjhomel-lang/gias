<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Institute;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Demo Institute Deans (local / e2e only): demo.dean.{institute}@dnsc.edu.ph, password
 * "password". An institute that already has an active dean is left alone. Called from
 * DemoSeeder; safe to run on its own and to re-run.
 */
class DemoDeanSeeder extends Seeder
{
    private const NAMES = [
        'IAAS' => 'Rosalinda Magbanua',
        'IC' => 'Victor Alinsug',
        'ITED' => 'Teresita Camporedondo',
        'IBPA' => 'Leandro Escobido',
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'e2e'])) {
            throw new RuntimeException('DemoDeanSeeder only runs when APP_ENV=local (or e2e). It creates accounts with the password "password".');
        }

        $this->call(InstituteSeeder::class);

        foreach (self::NAMES as $code => $name) {
            $institute = Institute::query()->where('code', $code)->firstOrFail();
            $email = 'demo.dean.'.strtolower($code).'@dnsc.edu.ph';

            $taken = User::query()
                ->where('role', UserRole::Dean)
                ->where('status', UserStatus::Active)
                ->where('institute_id', $institute->id)
                ->where('email', '!=', $email)
                ->exists();
            if ($taken) {
                continue;
            }

            User::query()->firstOrNew(['email' => $email])->forceFill([
                'name' => $name,
                'password' => Hash::make('password'),
                'role' => UserRole::Dean,
                'status' => UserStatus::Active,
                'program_id' => null,
                'institute_id' => $institute->id,
                'email_verified_at' => now(),
            ])->save();
        }
    }
}
