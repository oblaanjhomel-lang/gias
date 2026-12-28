<?php

namespace Database\Seeders;

use App\Models\Institute;
use App\Models\Program;
use Illuminate\Database\Seeder;

/**
 * DNSC's institutes and which programs belong to each: default data for every installation
 * (called from DatabaseSeeder, after ProgramSeeder). Idempotent: matched on `code`.
 */
class InstituteSeeder extends Seeder
{
    /** @var array<string, array{name: string, programs: list<string>}> */
    public const INSTITUTES = [
        'IAAS' => [
            'name' => 'Institute of Applied and Aquatic Sciences',
            'programs' => ['BSMB', 'BSFT', 'BSFAS', 'BSAF'],
        ],
        'IC' => [
            'name' => 'Institute of Computing',
            'programs' => ['BSIS', 'BSIT'],
        ],
        'ITED' => [
            'name' => 'Institute of Teacher Education',
            'programs' => ['BACOMM', 'BSEDSCI', 'BTLED', 'BPED', 'BSEDENG', 'BSEDMATH'],
        ],
        'IBPA' => [
            'name' => 'Institute of Business and Public Affairs',
            'programs' => ['BSTM', 'BSENTREPSPA', 'BSENTREP', 'BSDRM', 'BSSW', 'BPA', 'BPASPA', 'BSCRIM'],
        ],
    ];

    public function run(): void
    {
        foreach (self::INSTITUTES as $code => $data) {
            $institute = Institute::updateOrCreate(['code' => $code], ['name' => $data['name']]);

            Program::query()->whereIn('code', $data['programs'])->update(['institute_id' => $institute->id]);
        }
    }
}
