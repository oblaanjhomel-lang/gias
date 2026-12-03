<?php

namespace Tests\Concerns;

use App\Enums\AssessmentStatus;
use App\Enums\AttemptStatus;
use App\Enums\DeploymentStatus;
use App\Enums\GeocodeStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Deployment;
use App\Models\IndustryPartner;
use App\Models\Program;
use App\Models\Skill;
use App\Models\Student;
use App\Models\User;
use Clickbar\Magellan\Data\Geometries\Point;
use Database\Seeders\SkillSeeder;

/**
 * Small, explicit fixtures for the recommendation / placement tests.
 *
 * Module 5R: the skills below are BSIT skills; partners accept BSIT by default and their needs
 * are BSIT needs. A fixture student is "ready" by default: a submitted skills attempt exists,
 * and the given levels are stored as coming from that attempt.
 */
trait BuildsRecommendationFixtures
{
    protected const TAGUM = [7.4478, 125.8078];

    protected const PANABO = [7.3081, 125.6841];

    protected const DAVAO = [7.0731, 125.6128];

    protected const SKILL_CODES = [
        'web' => 'Web development (PHP/Laravel)',
        'frontend' => 'Frontend (Vue/React)',
        'database' => 'Database & SQL',
        'networking' => 'Networking',
        'gis' => 'GIS & mapping',
        'data' => 'Data analysis',
        'ui' => 'Graphic & UI design',
        'writing' => 'Technical writing',
    ];

    protected User $admin;

    protected User $coordinator;

    protected Program $bsit;

    protected Program $bsab;

    protected function setUpFixtures(): void
    {
        $this->bsit = Program::create(['code' => 'BSIT', 'name' => 'BS Information Technology']);
        $this->bsab = Program::create(['code' => 'BSAB', 'name' => 'BS Agribusiness']);
        $this->seed(SkillSeeder::class); // the 12 BSIT skills
        $this->admin = User::factory()->role(UserRole::Admin)->create();
        $this->coordinator = User::factory()->role(UserRole::Coordinator)->create(['program_id' => $this->bsit->id]);
    }

    protected function skill(string $code): Skill
    {
        return Skill::where('program_id', $this->bsit->id)->where('name', self::SKILL_CODES[$code])->firstOrFail();
    }

    /**
     * @param  array<string, int>  $needs  code => importance (BSIT needs)
     * @param  list<Program>|null  $accepts  programs accepted (default: BSIT)
     */
    protected function partner(string $company, ?array $at, int $slots, array $needs = [], UserStatus $status = UserStatus::Active, ?array $accepts = null): IndustryPartner
    {
        $partner = IndustryPartner::factory()
            ->for(User::factory()->role(UserRole::Partner)->status($status))
            ->create([
                'company_name' => $company,
                'intern_slots' => $slots,
                'location' => $at ? Point::makeGeodetic($at[0], $at[1]) : null,
                'geocode_status' => $at ? GeocodeStatus::Manual : GeocodeStatus::Failed,
            ]);

        $partner->programs()->attach(array_map(fn (Program $p) => $p->id, $accepts ?? [$this->bsit]));

        foreach ($needs as $code => $importance) {
            $partner->skills()->attach($this->skill($code)->id, ['importance' => $importance, 'program_id' => $this->bsit->id]);
        }

        return $partner;
    }

    /**
     * @param  array<string, int>  $skills  code => level (BSIT skills)
     * @param  bool  $ready  a submitted skills attempt (needed to be recommended / placed)
     */
    protected function student(Program $program, ?array $home, array $skills = [], UserStatus $status = UserStatus::Active, string $name = '', bool $ready = true): Student
    {
        $student = Student::factory()
            ->for(User::factory()->role(UserRole::Student)->status($status)->state(
                ['program_id' => $program->id] + ($name !== '' ? ['name' => $name] : []),
            ))
            ->create(['home_location' => $home ? Point::makeGeodetic($home[0], $home[1]) : null]);

        if (! $ready) {
            return $student;
        }

        $attempt = $this->submittedAttempt($student, $program);

        foreach ($skills as $code => $level) {
            $student->skills()->attach($this->skill($code)->id, ['level' => $level, 'assessment_attempt_id' => $attempt->id]);
        }

        return $student;
    }

    /**
     * A submitted attempt on the program's fixture skills test (created on first use).
     *
     * @param  list<array<string, mixed>>  $results
     */
    protected function submittedAttempt(Student $student, Program $program, array $results = []): AssessmentAttempt
    {
        $assessment = $this->fixtureAssessment($program);

        return AssessmentAttempt::create([
            'assessment_id' => $assessment->id,
            'student_id' => $student->id,
            'program_id' => $program->id,
            'status' => AttemptStatus::Submitted,
            'started_at' => now()->subHour(),
            'submitted_at' => now()->subMinutes(30),
            'item_order' => [],
            'option_order' => (object) [],
            'results' => $results,
        ]);
    }

    /**
     * A published (item-less) skills test, enough to hang fixture attempts on.
     */
    protected function fixtureAssessment(Program $program): Assessment
    {
        return Assessment::query()->firstOrCreate(
            ['program_id' => $program->id, 'version' => 1],
            ['title' => 'Fixture skills test', 'status' => AssessmentStatus::Published, 'published_at' => now()],
        );
    }

    protected function deploy(Student $student, IndustryPartner $partner, DeploymentStatus $status = DeploymentStatus::Active): Deployment
    {
        return Deployment::create([
            'student_id' => $student->id,
            'industry_partner_id' => $partner->id,
            'status' => $status,
            'start_date' => '2026-09-01',
        ]);
    }
}
