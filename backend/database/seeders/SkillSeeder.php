<?php

namespace Database\Seeders;

use App\Models\Program;
use App\Models\Skill;
use Illuminate\Database\Seeder;

/**
 * The starting BSIT skills list (Module 5R: skills belong to a program). Other programs'
 * skills are added by their OJT Coordinators (or by the DemoSeeder). Needs ProgramSeeder first.
 */
class SkillSeeder extends Seeder
{
    public const PROGRAM = 'BSIT';

    public const SKILLS = [
        'Web development (PHP/Laravel)',
        'Frontend (Vue/React)',
        'Database & SQL',
        'Networking',
        'Technical support',
        'Hardware troubleshooting',
        'GIS & mapping',
        'Data analysis',
        'Graphic & UI design',
        'Mobile development',
        'Cybersecurity basics',
        'Technical writing',
    ];

    public function run(): void
    {
        $program = Program::query()->where('code', self::PROGRAM)->first();
        if (! $program) {
            return; // nothing to attach the skills to yet
        }

        foreach (self::SKILLS as $name) {
            // firstOrCreate keeps an admin's / coordinator's is_active choice on re-run
            Skill::firstOrCreate(['program_id' => $program->id, 'name' => $name]);
        }
    }
}
