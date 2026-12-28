<?php

namespace Database\Seeders;

use App\Enums\AssessmentStatus;
use App\Enums\AttemptStatus;
use App\Enums\DeploymentStatus;
use App\Enums\EvaluationStatus;
use App\Enums\EvaluationType;
use App\Enums\GeocodeStatus;
use App\Enums\Province;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Enums\WeeklyReportStatus;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Deployment;
use App\Models\DeploymentStatusEvent;
use App\Models\DtrEntry;
use App\Models\Evaluation;
use App\Models\IndustryPartner;
use App\Models\Program;
use App\Models\RecommendationFeedback;
use App\Models\SchoolYear;
use App\Models\Skill;
use App\Models\Student;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Services\AttemptService;
use App\Services\DtrService;
use App\Services\EvaluationService;
use App\Services\WeeklyReportService;
use App\Support\AcademicTerm;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Clickbar\Magellan\Data\Geometries\Point;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

/**
 * Demo data for the GIS map: coordinators, partners with real coordinates, students and
 * deployments. LOCAL (and the Playwright e2e database) ONLY, and not called from DatabaseSeeder:
 *
 *   php artisan db:seed --class=DemoSeeder
 *
 * Idempotent (updateOrCreate on email) and deterministic (fixed random seed).
 * Every demo account's password is "password".
 *
 * Module 5R: every program gets its skills and a published skills test
 * (DemoAssessmentBank); partners accept programs and set needs per program;
 * students' skill levels come from their seeded attempts. Placed students are all "ready".
 */
class DemoSeeder extends Seeder
{
    private const PASSWORD = 'password';

    private const START_DATE = '2026-09-01';

    /**
     * Active partners: [company, city, province, lat, lng, slots, interns to deploy].
     * Interns total 45: Mabini is full; Water District, PPDO, Kapalong and Dujali are nearly full.
     */
    private const PARTNERS = [
        ['Davao Agri-Ventures Packing Plant', 'Panabo City', Province::DavaoDelNorte, 7.3081, 125.6841, 12, 6],
        ['Tagum City IT Solutions Hub', 'Tagum City', Province::DavaoDelNorte, 7.4478, 125.8078, 15, 9],
        ['Northern Davao Water District', 'Tagum City', Province::DavaoDelNorte, 7.4390, 125.7960, 6, 5],
        ['Provincial Planning & Development Office', 'Tagum City', Province::DavaoDelNorte, 7.4520, 125.8140, 8, 6],
        ['Samal Island Resort & Hospitality Group', 'Island Garden City of Samal', Province::DavaoDelNorte, 7.0500, 125.7167, 10, 4],
        ['Mindanao Food Processing Corp.', 'Panabo City', Province::DavaoDelNorte, 7.3210, 125.6640, 9, 3],
        ['Carmen Municipal Agriculture Office', 'Carmen', Province::DavaoDelNorte, 7.3450, 125.7060, 5, 2],
        ['Sto. Tomas Cooperative Bank', 'Sto. Tomas', Province::DavaoDelNorte, 7.5333, 125.6167, 6, 0],
        ['Davao City Digital Services Inc.', 'Davao City', Province::DavaoCity, 7.1907, 125.4553, 20, 2],
        ['Southern Mindanao Medical Center', 'Davao City', Province::DavaoCity, 7.0770, 125.5100, 7, 1],
        ['Kapalong Agri-Tech Cooperative', 'Kapalong', Province::DavaoDelNorte, 7.5833, 125.7000, 4, 2],
        ['Nabunturan Rural Development Office', 'Nabunturan', Province::DavaoDeOro, 7.6047, 125.9645, 5, 0],
        ['Mati Coastal Resource Center', 'Mati City', Province::DavaoOriental, 6.9550, 126.2167, 4, 0],
        ['Mabini Mining Community Relations Office', 'Mabini', Province::DavaoDeOro, 7.3167, 125.8500, 3, 3],
        ['B.E. Dujali LGU MIS Division', 'B.E. Dujali', Province::DavaoDelNorte, 7.4333, 125.6833, 4, 2],
        ['Asuncion Integrated Farm School', 'Asuncion', Province::DavaoDelNorte, 7.5833, 125.7500, 5, 0],
    ];

    /** Pending (awaiting approval): [company, city, province, lat, lng, slots]. */
    private const PENDING_PARTNERS = [
        ['Digos Valley Food Corp.', 'Digos City', Province::DavaoDelSur, 6.7496, 125.3572, 6],
        ['Malita Agro-Industrial Estate', 'Malita', Province::DavaoOccidental, 6.4123, 125.6111, 8],
    ];

    /** Active partner whose address could not be geocoded. */
    private const UNLOCATED_PARTNER = ['Pantukan Coastal Enterprises', 'Pantukan', Province::DavaoDeOro, 5];

    /** Students' home towns: [city, province, lat, lng]. Homes get a small random jitter. */
    private const TOWNS = [
        ['Tagum City', Province::DavaoDelNorte, 7.4478, 125.8078],
        ['Panabo City', Province::DavaoDelNorte, 7.3081, 125.6841],
        ['Carmen', Province::DavaoDelNorte, 7.3600, 125.7050],
        ['Sto. Tomas', Province::DavaoDelNorte, 7.5333, 125.6167],
        ['Kapalong', Province::DavaoDelNorte, 7.5833, 125.7000],
        ['New Corella', Province::DavaoDelNorte, 7.5866, 125.8237],
        ['B.E. Dujali', Province::DavaoDelNorte, 7.4333, 125.6833],
        ['Asuncion', Province::DavaoDelNorte, 7.5833, 125.7500],
        ['Davao City', Province::DavaoCity, 7.0731, 125.6128],
        ['Island Garden City of Samal', Province::DavaoDelNorte, 7.0500, 125.7167],
    ];

    private const STUDENT_COUNT = 60;

    /** The last students get no home location (geocode failed) and stay unplaced. */
    private const STUDENTS_WITHOUT_HOME = 2;

    private const FIRST_NAMES = [
        'Andrea', 'Bryan', 'Camille', 'Daniel', 'Erika', 'Francis', 'Grace', 'Harold',
        'Ivy', 'Jerome', 'Kristine', 'Lorenzo', 'Mae', 'Nathaniel', 'Olivia',
    ];

    private const LAST_NAMES = ['Dela Cruz', 'Reyes', 'Santos', 'Bautista', 'Garcia', 'Mendoza', 'Villanueva', 'Ramos'];

    private const COORDINATOR_NAMES = [
        'Rosalie Abarquez', 'Edgardo Lumbay', 'Marivic Tan', 'Joel Sumalinog', 'Cherry Mae Ocampo', 'Ramil Dagohoy',
    ];

    private const CONTACT_NAMES = [
        'Liza Mercado', 'Arnel Cabrera', 'Jocelyn Uy', 'Ronaldo Pacquing', 'Teresita Lim', 'Manuel Yap',
    ];

    private string $passwordHash;

    public function run(): void
    {
        if (! app()->environment(['local', 'e2e'])) {
            throw new RuntimeException('DemoSeeder only runs when APP_ENV=local (or e2e, the Playwright database). It creates demo accounts with the password "password".');
        }

        mt_srand(20261119); // same data on every run

        $this->call([ProgramSeeder::class, InstituteSeeder::class, SkillSeeder::class, DemoDeanSeeder::class]);
        $this->passwordHash = Hash::make(self::PASSWORD); // hash once; the model cast keeps hashed values

        DB::transaction(function () {
            $programs = Program::query()->orderBy('code')->get();
            $coordinators = $this->coordinators($programs);
            $partners = $this->partners();
            $schoolYear = $this->schoolYear();
            $students = $this->students($programs, $schoolYear);
            $deployments = $this->deployments($students, $partners, $coordinators);
            $tests = $this->programTests($programs, $coordinators);
            mt_srand(20261124); // tests are only built on the first run: re-seed so later data stays the same
            $this->partnerProfiles($programs);
            $this->studentAttempts($students, $tests);
            $this->weeklyReports($deployments);
            $this->evaluations($deployments);
            $this->closures($deployments);
            $this->algorithmData($deployments);
            $this->history($programs, $partners, $coordinators);
            $this->feedback($students, $coordinators);
        });
    }

    // ---- Module 5R: per-program skills, skills tests, partner profiles and attempts ----

    /** Student indexes 0..47 (80 %, every placed student among them) have SUBMITTED the test. */
    private const SUBMITTED_UNTIL = 48;

    /** Student index with an attempt still in progress (an untimed program's test). */
    private const IN_PROGRESS = 52;

    private const TESTS_PUBLISHED_AT = '2026-08-03 09:00:00';

    /**
     * Per program: its skills (from DemoAssessmentBank) and a published skills test with every
     * bank question (4 options each). A program that already has a published test keeps it
     * (re-runs don't create new versions).
     *
     * @param  array<int, int>  $coordinators  program id => coordinator user id
     * @return array<int, Assessment> program id => published skills test
     */
    private function programTests(Collection $programs, array $coordinators): array
    {
        $tests = [];
        foreach ($programs as $program) {
            $bank = DemoAssessmentBank::forProgram($program->code);
            $skillIds = [];
            foreach (array_keys($bank) as $name) {
                $skill = Skill::firstOrCreate(['program_id' => $program->id, 'name' => $name]);
                $skill->update(['is_active' => true]);
                $skillIds[$name] = $skill->id;
            }

            $published = Assessment::query()
                ->where('program_id', $program->id)->where('status', AssessmentStatus::Published)->first();
            if ($published) {
                $tests[$program->id] = $published;

                continue;
            }

            $test = Assessment::create([
                'program_id' => $program->id,
                'version' => (int) Assessment::query()->where('program_id', $program->id)->max('version') + 1,
                'title' => "{$program->code} skills assessment",
                'instructions' => 'Choose the best answer for each question. Your level in each skill comes from your score.',
                'time_limit_minutes' => DemoAssessmentBank::TIME_LIMITS[$program->code] ?? null,
                'status' => AssessmentStatus::Published,
                'published_at' => self::TESTS_PUBLISHED_AT,
                'created_by' => $coordinators[$program->id] ?? null,
            ] + config('gias.assessments.bands'));

            $position = 1;
            foreach ($bank as $skill => $questions) {
                foreach ($questions as $q) {
                    $item = $test->items()->create(['position' => $position++, 'prompt' => $q[0], 'skill_id' => $skillIds[$skill]]);
                    $options = [[$q[1], true], [$q[2], false], [$q[3], false], [$q[4], false]];
                    for ($i = count($options) - 1; $i > 0; $i--) { // deterministic shuffle
                        $j = mt_rand(0, $i);
                        [$options[$i], $options[$j]] = [$options[$j], $options[$i]];
                    }
                    foreach ($options as $p => [$label, $correct]) {
                        $item->options()->create(['position' => $p + 1, 'label' => $label, 'is_correct' => $correct]);
                    }
                }
            }
            $tests[$program->id] = $test;
        }

        return $tests;
    }

    /**
     * Demo partners: the programs they accept and the skills needed per program.
     */
    private function partnerProfiles(Collection $programs): void
    {
        $programIds = $programs->pluck('id', 'code');
        $partners = IndustryPartner::query()
            ->whereHas('user', fn ($q) => $q->where('email', 'like', '%@demo.gias.test'))
            ->get()
            ->keyBy('company_name');

        foreach (DemoAssessmentBank::PARTNERS as $company => $profile) {
            $partner = $partners->get($company);
            if (! $partner) {
                continue;
            }

            $partner->programs()->sync(array_map(fn (string $code) => $programIds[$code], array_keys($profile['programs'])));
            DB::table('partner_skill')->where('industry_partner_id', $partner->id)->delete();
            foreach ($profile['programs'] as $code => $needs) {
                $skillIds = Skill::query()->where('program_id', $programIds[$code])->pluck('id', 'name');
                foreach ($needs as $skill => $importance) {
                    DB::table('partner_skill')->insert([
                        'industry_partner_id' => $partner->id,
                        'program_id' => $programIds[$code],
                        'skill_id' => $skillIds[$skill],
                        'importance' => $importance,
                    ]);
                }
            }
        }
    }

    /**
     * Rebuilds the demo students' attempts (their skill levels come only from these):
     * submitted (varied answers), one in progress, the rest not started.
     *
     * @param  list<Student>  $students
     * @param  array<int, Assessment>  $tests  program id => published skills test
     */
    private function studentAttempts(array $students, array $tests): void
    {
        AssessmentAttempt::query()->whereIn('student_id', array_map(fn (Student $s) => $s->id, $students))->delete();
        $scoring = app(AttemptService::class);

        foreach ($students as $i => $student) {
            $test = $tests[$student->user->program_id];

            if ($i < self::SUBMITTED_UNTIL) {
                $this->demoAttempt($scoring, $student, $test, CarbonImmutable::parse('2026-08-10 09:00:00')->addDays($i % 14));
            } elseif ($i === self::IN_PROGRESS) {
                $this->demoAttempt($scoring, $student, $test, CarbonImmutable::now()->subMinutes(10), finish: false);
            }
        }
    }

    /**
     * One attempt with deterministic, student-specific answers: each skill gets an "ability"
     * (25–95 % chance per question), so levels vary.
     */
    private function demoAttempt(AttemptService $scoring, Student $student, Assessment $test, CarbonImmutable $at, bool $finish = true): void
    {
        $items = $test->items()->with('options')->get();
        $order = $items->pluck('id')->all();
        for ($k = count($order) - 1; $k > 0; $k--) {
            $j = mt_rand(0, $k);
            [$order[$k], $order[$j]] = [$order[$j], $order[$k]];
        }
        $optionOrder = [];
        foreach ($items as $item) {
            $ids = $item->options->pluck('id')->all();
            for ($k = count($ids) - 1; $k > 0; $k--) {
                $j = mt_rand(0, $k);
                [$ids[$k], $ids[$j]] = [$ids[$j], $ids[$k]];
            }
            $optionOrder[(string) $item->id] = $ids;
        }

        $attempt = AssessmentAttempt::create([
            'assessment_id' => $test->id,
            'student_id' => $student->id,
            'program_id' => $test->program_id,
            'status' => AttemptStatus::InProgress,
            'started_at' => $at,
            'expires_at' => $test->time_limit_minutes ? $at->addMinutes($test->time_limit_minutes) : null,
            'item_order' => $order,
            'option_order' => (object) $optionOrder,
        ]);

        $answers = [];
        $ability = [];
        foreach ($items as $n => $item) {
            if (! $finish && $n >= intdiv($items->count(), 2)) {
                break; // in progress: about half answered so far
            }
            $ability[$item->skill_id] ??= mt_rand(25, 95);
            $option = mt_rand(1, 100) <= $ability[$item->skill_id]
                ? $item->options->firstWhere('is_correct', true)
                : $item->options->where('is_correct', false)->values()->get(mt_rand(0, 2));
            $answers[] = [
                'assessment_attempt_id' => $attempt->id, 'assessment_item_id' => $item->id,
                'assessment_option_id' => $option->id, 'answered_at' => $at,
            ];
        }
        DB::table('assessment_answers')->insert($answers);

        if ($finish) {
            $scoring->finalize($attempt, auto: false);
            $attempt->update(['submitted_at' => $at->addMinutes(25)]);
        }
    }

    /**
     * One active coordinator per program, unless a real one is already active there.
     *
     * @return array<int, int> program id => coordinator user id
     */
    private function coordinators(Collection $programs): array
    {
        $byProgram = [];

        foreach ($programs->values() as $i => $program) {
            $email = 'demo.coordinator.'.strtolower($program->code).'@dnsc.edu.ph';

            $existing = User::query()
                ->where('role', UserRole::Coordinator)
                ->where('status', UserStatus::Active)
                ->where('program_id', $program->id)
                ->where('email', '!=', $email)
                ->first();

            if ($existing) { // keep the one-active-coordinator-per-program rule
                $byProgram[$program->id] = $existing->id;

                continue;
            }

            $byProgram[$program->id] = $this->user($email, [
                'name' => self::COORDINATOR_NAMES[$i % count(self::COORDINATOR_NAMES)],
                'role' => UserRole::Coordinator,
                'status' => UserStatus::Active,
                'program_id' => $program->id,
            ])->id;
        }

        return $byProgram;
    }

    /**
     * @return list<array{profile: IndustryPartner, interns: int}>
     */
    private function partners(): array
    {
        $result = [];
        $n = 0;

        foreach (self::PARTNERS as [$company, $city, $province, $lat, $lng, $slots, $interns]) {
            $profile = $this->partner(++$n, UserStatus::Active, $company, $city, $province, $slots, $lat, $lng);
            $result[] = ['profile' => $profile, 'interns' => $interns];
        }

        foreach (self::PENDING_PARTNERS as [$company, $city, $province, $lat, $lng, $slots]) {
            $this->partner(++$n, UserStatus::Pending, $company, $city, $province, $slots, $lat, $lng);
        }

        [$company, $city, $province, $slots] = self::UNLOCATED_PARTNER;
        $this->partner(++$n, UserStatus::Active, $company, $city, $province, $slots, null, null);

        return $result;
    }

    private function partner(
        int $n, UserStatus $status, string $company, string $city, Province $province, int $slots, ?float $lat, ?float $lng,
    ): IndustryPartner {
        $contact = self::CONTACT_NAMES[$n % count(self::CONTACT_NAMES)];

        $user = $this->user(sprintf('partner%02d@demo.gias.test', $n), [
            'name' => $contact,
            'role' => UserRole::Partner,
            'status' => $status,
            'program_id' => null,
        ]);

        return IndustryPartner::updateOrCreate(['user_id' => $user->id], [
            'company_name' => $company,
            'contact_person' => $contact,
            'contact_number' => sprintf('0917%07d', 1000000 + $n * 7919),
            'address' => 'Poblacion',
            'city' => $city,
            'province' => $province,
            'intern_slots' => $slots,
            'location' => $lat !== null ? Point::makeGeodetic($lat, $lng) : null,
            'geocode_status' => $lat !== null ? GeocodeStatus::Manual : GeocodeStatus::Failed,
            // Demo partners have confirmed their pins (photo check-in).
            'location_confirmed_at' => $lat !== null ? now() : null,
        ]);
    }

    /**
     * @return list<Student>
     */
    /**
     * The demo's school year (the AY of START_DATE). It becomes current unless the admin has
     * already started another one.
     */
    private function schoolYear(): SchoolYear
    {
        $year = SchoolYear::query()->firstOrCreate(
            ['ay_start' => AcademicTerm::forDate(self::START_DATE)->ayStart],
            ['started_at' => now()],
        );
        if (! SchoolYear::query()->where('is_current', true)->exists()) {
            $year->update(['is_current' => true]);
        }

        return $year;
    }

    private function students(Collection $programs, SchoolYear $schoolYear): array
    {
        $students = [];
        $programList = $programs->values();

        for ($i = 0; $i < self::STUDENT_COUNT; $i++) {
            [$city, $province, $lat, $lng] = self::TOWNS[$i % count(self::TOWNS)];
            $hasHome = $i < self::STUDENT_COUNT - self::STUDENTS_WITHOUT_HOME;
            $first = self::FIRST_NAMES[$i % count(self::FIRST_NAMES)];
            $last = self::LAST_NAMES[intdiv($i, count(self::FIRST_NAMES)) % count(self::LAST_NAMES)];
            $jitterLat = mt_rand(-150, 150) / 10000; // ±0.015° ≈ ±1.7 km
            $jitterLng = mt_rand(-150, 150) / 10000;

            $user = $this->user(sprintf('student%02d@demo.gias.test', $i + 1), [
                'name' => "{$first} {$last}",
                'role' => UserRole::Student,
                'status' => UserStatus::Active,
                'program_id' => $programList[$i % $programList->count()]->id,
            ]);

            $students[] = Student::updateOrCreate(['user_id' => $user->id], [
                'student_number' => sprintf('DEMO-2026-%04d', $i + 1),
                'year_level' => 3 + ($i % 2),
                'contact_number' => sprintf('0918%07d', ($i * 104729 + 2000000) % 10000000),
                'address' => 'Purok '.(1 + $i % 7),
                'city' => $city,
                'province' => $province,
                'home_location' => $hasHome ? Point::makeGeodetic($lat + $jitterLat, $lng + $jitterLng) : null,
                'geocode_status' => $hasHome ? GeocodeStatus::Located : GeocodeStatus::Failed,
                'school_year_id' => $schoolYear->id,
            ]);
        }

        return $students;
    }

    /**
     * Fill partners in PARTNERS order with the first students; the rest stay unplaced.
     *
     * @param  list<Student>  $students
     * @param  list<array{profile: IndustryPartner, interns: int}>  $partners
     * @param  array<int, int>  $coordinators
     */
    /**
     * @return list<Deployment> in student order (index = student index)
     */
    private function deployments(array $students, array $partners, array $coordinators): array
    {
        $next = 0;
        $deployments = [];

        foreach ($partners as ['profile' => $partner, 'interns' => $interns]) {
            for ($k = 0; $k < min($interns, $partner->intern_slots); $k++) {
                $index = $next++;
                $student = $students[$index];
                $assignedBy = $coordinators[$student->user->program_id] ?? null;

                if (in_array($index, self::COMPLETED_STUDENTS, true)) {
                    // Finished an earlier (summer) term, so it has enough signed hours. closures() then
                    // closes two of them; ONE_SIGNATURE_AWAY stays completed.
                    $deployments[] = Deployment::updateOrCreate(
                        ['student_id' => $student->id, 'industry_partner_id' => $partner->id],
                        [
                            'status' => DeploymentStatus::Completed,
                            'start_date' => self::COMPLETED_START_DATE,
                            'end_date' => self::COMPLETED_END_DATE,
                            'assigned_by' => $assignedBy,
                            'completed_at' => self::COMPLETED_END_DATE.' 17:00:00',
                            'completed_by' => $assignedBy,
                            'completion_note' => $index === self::ONE_SIGNATURE_AWAY
                                ? 'Marked completed before the last week was countersigned; the partner will sign it.'
                                : null,
                            'closed_at' => null,
                        ],
                    );

                    continue;
                }

                $deployments[] = Deployment::updateOrCreate(
                    ['student_id' => $student->id, 'status' => DeploymentStatus::Active],
                    [
                        'industry_partner_id' => $partner->id,
                        'start_date' => self::START_DATE,
                        'end_date' => null,
                        'assigned_by' => $assignedBy,
                    ],
                );
            }
        }

        // Unplaced students: make sure no stale active deployment survives a re-run.
        foreach (array_slice($students, $next) as $student) {
            Deployment::query()
                ->where('student_id', $student->id)
                ->where('status', DeploymentStatus::Active)
                ->delete();
        }

        return $deployments;
    }

    // Weekly reports (Module 6)

    /**
     * Student indexes whose (summer-term) deployment is completed. Revision R2: closures() closes
     * CLOSED_BY (index => trigger); ONE_SIGNATURE_AWAY stays completed with its last week
     * submitted, one countersignature away from closing (to demo the warning).
     */
    private const COMPLETED_STUDENTS = [0, 10, 19];

    private const CLOSED_BY = [0 => 'evaluation_reviewed', 10 => 'report_signed'];

    private const ONE_SIGNATURE_AWAY = 19;

    private const COMPLETED_START_DATE = '2026-06-02';

    private const COMPLETED_END_DATE = '2026-08-31'; // end of week 13

    /** Student indexes (among the deployed) with a special reporting state. */
    private const AWAITING_SIGNATURE = [1, 2, 3, 4];

    private const RETURNED = [5, 6];

    private const OVERDUE = [7, 8, 9];

    /** Revision R5: Philippine holidays in the demo terms. Most interns don't log them; some work a half day. */
    private const HOLIDAYS = ['2026-06-12', '2026-08-21', '2026-08-31', '2026-11-02', '2026-11-30'];

    /** Revision R5: these interns logged one day of week 3 late (the "Late entry" chip). */
    private const LATE_ENTRY_STUDENTS = [21, 22, 23];

    private const TASKS = [
        'Encoded field survey data into the office database and cleaned duplicate records.',
        'Assisted the IT staff with network troubleshooting and printer setup across departments.',
        'Prepared weekly summary reports and charts for the supervisor’s Monday meeting.',
        'Updated the office website announcements and fixed layout issues on mobile.',
        'Joined site visits, took notes and drafted the trip report with photos.',
        'Digitized paper forms into spreadsheets and checked them against the originals.',
        'Helped staff with computer problems and logged each ticket and its fix.',
        'Mapped client locations and prepared a simple map for the planning team.',
    ];

    private const LEARNINGS = [
        'Learned how the office keeps records and why consistent naming matters.',
        'Practiced explaining technical fixes to non-technical staff.',
        'Saw how data from the field turns into decisions in planning meetings.',
        null,
    ];

    private const RETURN_NOTE = 'Please list the specific tasks you did each day instead of a one-line summary, then resubmit.';

    /**
     * Weekly reports for the demo deployments, using the same week-period rule as the API.
     * Revision R5: each report's hours are its week's DTR entries (total_hours = their sum).
     * "L" is the last week that has fully ended (local calendar):
     *  - most: weeks 1..L−1 signed (latest ends 8–14 days ago, so on track)
     *  - AWAITING_SIGNATURE: 1..L−1 signed, week L submitted
     *  - RETURNED: 1..L−1 signed, week L returned with a note
     *  - OVERDUE: only 1..L−3 signed (latest ends 22–28 days ago)
     *  - COMPLETED_STUDENTS: weeks 1..13 signed, exact 8-hour weekdays (520 h ≥ 486);
     *    ONE_SIGNATURE_AWAY's week 13 is still submitted (480 h signed)
     *
     * @param  list<Deployment>  $deployments
     */
    private function weeklyReports(array $deployments): void
    {
        $today = WeeklyReportService::today();

        foreach ($deployments as $i => $deployment) {
            $partnerUserId = $deployment->industryPartner->user_id;
            $completed = $deployment->status === DeploymentStatus::Completed;

            if ($completed) {
                $plan = array_fill_keys(range(1, 13), WeeklyReportStatus::Signed);
                if ($i === self::ONE_SIGNATURE_AWAY) {
                    $plan[13] = WeeklyReportStatus::Submitted;
                }
            } else {
                $lastEnded = 0;
                while (WeeklyReportService::periodFor($deployment->start_date, $lastEnded + 1)[1]->toDateString() < $today) {
                    $lastEnded++;
                }

                $signedThrough = in_array($i, self::OVERDUE, true) ? $lastEnded - 3 : $lastEnded - 1;
                $plan = $signedThrough > 0 ? array_fill_keys(range(1, $signedThrough), WeeklyReportStatus::Signed) : [];

                if (in_array($i, self::AWAITING_SIGNATURE, true)) {
                    $plan[$lastEnded] = WeeklyReportStatus::Submitted;
                } elseif (in_array($i, self::RETURNED, true)) {
                    $plan[$lastEnded] = WeeklyReportStatus::Returned;
                }
            }

            $mode = match (true) {
                $completed => 'exact',
                in_array($i, self::FINAL_READY, true) => 'saturdays',
                default => 'varied',
            };

            DtrEntry::query()->where('deployment_id', $deployment->id)->delete();
            $entries = [];

            foreach ($plan as $week => $status) {
                [$start, $end] = WeeklyReportService::periodFor($deployment->start_date, $week);
                $days = $this->demoWeek($i, $week, $start, $mode);

                $report = WeeklyReport::updateOrCreate(
                    ['deployment_id' => $deployment->id, 'week_number' => $week],
                    [
                        'period_start' => $start,
                        'period_end' => $end,
                        'total_hours' => round(array_sum(array_column($days, 'minutes')) / 60, 2),
                        'tasks' => self::TASKS[($i + $week) % count(self::TASKS)],
                        'learnings' => self::LEARNINGS[($i + $week) % count(self::LEARNINGS)],
                        'status' => $status,
                        'submitted_at' => $end->addDay()->setTime(17, 0),
                        'signed_by' => $status === WeeklyReportStatus::Signed ? $partnerUserId : null,
                        'signed_at' => $status === WeeklyReportStatus::Signed ? $end->addDays(2)->setTime(10, 0) : null,
                        'return_note' => $status === WeeklyReportStatus::Returned ? self::RETURN_NOTE : null,
                    ],
                );

                foreach ($days as $day) {
                    $entries[] = ['deployment_id' => $deployment->id, 'weekly_report_id' => $report->id] + $day;
                }
            }
            DB::table('dtr_entries')->insert($entries);

            // Re-runs on a later day: drop weeks the plan no longer has (their entries cascade).
            WeeklyReport::query()
                ->where('deployment_id', $deployment->id)
                ->whereNotIn('week_number', array_keys($plan) ?: [0])
                ->delete();
        }
    }

    /**
     * One week of DTR rows (dtr_entries columns, without the ids). Modes:
     *  - exact: 08:00–12:00 / 13:00–17:00 on weekdays (the completed summer interns: 40 h)
     *  - saturdays: exact weekdays plus Saturday 08:00–12:30 (interns who need an open FINAL
     *    evaluation: 44.5 h weeks, 445 h ≥ 90 % of 486)
     *  - varied: weekdays 08:00–12:00 / 13:00–17:00 ± 15 min, some half days and field work, a
     *    Saturday morning every fourth week, holidays mostly off (a few half days with "Holiday")
     * Deterministic (crc32 of index and date), so mt_rand's sequence is untouched.
     *
     * @return list<array<string, mixed>>
     */
    private function demoWeek(int $index, int $week, CarbonImmutable $start, string $mode): array
    {
        $rows = [];

        for ($d = 0; $d < 7; $d++) {
            $date = $start->addDays($d);
            $ymd = $date->toDateString();
            $hash = crc32("{$index}|{$ymd}");
            $remarks = null;
            $times = null;

            if ($date->isSunday()) {
                continue;
            }

            if ($mode !== 'varied') {
                if ($date->isSaturday()) {
                    $times = $mode === 'saturdays' ? ['08:00', '12:30', null, null] : null;
                } else {
                    $times = ['08:00', '12:00', '13:00', '17:00'];
                }
            } elseif ($date->isSaturday()) {
                $times = ($index + $week) % 4 === 0 ? ['08:00', '12:00', null, null] : null;
            } elseif (in_array($ymd, self::HOLIDAYS, true)) {
                [$times, $remarks] = $index % 3 === 0 ? [['08:00', '12:00', null, null], 'Holiday: reported for a half day'] : [null, null];
            } elseif ($hash % 17 === 0) {
                [$times, $remarks] = [['08:00', '12:00', null, null], 'Half day: afternoon class at DNSC'];
            } else {
                $arrive = 465 + 5 * ($hash % 7);            // 07:45–08:15
                $leave = 1020 + 5 * (intdiv($hash, 7) % 4); // 17:00–17:15
                $times = [self::clock($arrive), '12:00', '13:00', self::clock($leave)];
                $remarks = $hash % 23 === 1 ? 'Field work at client site' : null;
            }

            if ($times === null) {
                continue;
            }

            $fields = array_combine(DtrEntry::TIME_FIELDS, $times);
            $late = in_array($index, self::LATE_ENTRY_STUDENTS, true) && $week === 3 && $date->isWednesday();
            $loggedAt = $date->setTime(17, 30)->addDays($late ? 5 : 0);

            $rows[] = [
                'log_date' => $ymd,
                ...$fields,
                'minutes' => DtrService::minutes($fields),
                'remarks' => $remarks,
                'late_entry' => $late,
                'created_at' => $loggedAt,
                'updated_at' => $loggedAt,
            ];
        }

        return $rows;
    }

    /** 465 → "07:45" */
    private static function clock(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    // Evaluations (Module 7)

    /** Final evaluation states (student indexes); these interns log 44.5 h weeks (445 h ≥ 437.4). */
    private const FINAL_SUBMITTED = [11, 12, 13];

    private const FINAL_DRAFT = [14, 15];

    private const FINAL_RETURNED = [16];

    private const FINAL_READY = [11, 12, 13, 14, 15, 16];

    /** Past 50% but the partner hasn't started the midterm yet. */
    private const MIDTERM_NOT_STARTED = [17, 18];

    private const EVALUATION_COMMENTS = [
        'Reliable and quick to learn our systems. Asks good questions.',
        'Works carefully and finishes tasks on time. Could speak up more in meetings.',
        'Shows initiative; took over the weekly report without being asked.',
        'Good attitude. Needs more practice explaining technical issues to staff.',
    ];

    private const EVALUATION_RETURN_NOTE = 'Please add a comment explaining the low Communication rating before I review it.';

    /**
     * Midterms reviewed for most deployments past 50%; finals in each state; the completed
     * deployment has both reviewed. Seeded only where the type is open (same rule as the API).
     *
     * @param  list<Deployment>  $deployments
     */
    private function evaluations(array $deployments): void
    {
        $service = app(EvaluationService::class);
        $criteria = EvaluationService::criteria();
        $snapshot = collect($criteria)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values()->all();

        foreach ($deployments as $i => $deployment) {
            $deployment = $deployment->fresh(); // signed hours from the reports just seeded
            $plan = [];

            if (! in_array($i, self::MIDTERM_NOT_STARTED, true) && $service->openState($deployment, EvaluationType::Midterm)['open']) {
                $plan['midterm'] = EvaluationStatus::Reviewed;
            }
            if ($deployment->status === DeploymentStatus::Completed) {
                $plan['final'] = EvaluationStatus::Reviewed;
            } elseif ($service->openState($deployment, EvaluationType::Final)['open']) {
                $plan['final'] = match (true) {
                    in_array($i, self::FINAL_SUBMITTED, true) => EvaluationStatus::Submitted,
                    in_array($i, self::FINAL_DRAFT, true) => EvaluationStatus::Draft,
                    in_array($i, self::FINAL_RETURNED, true) => EvaluationStatus::Returned,
                    default => null,
                };
            }

            foreach (array_filter($plan) as $type => $status) {
                $ratings = $this->demoRatings($i, $type);
                if ($status === EvaluationStatus::Draft) {
                    $ratings = array_slice($ratings, 0, 3 + $i % 3, true); // partly rated
                }
                $complete = $status !== EvaluationStatus::Draft;
                $mean = $complete ? round(array_sum($ratings) / count($ratings), 2) : null;
                $reviewed = $status === EvaluationStatus::Reviewed;
                $coordinatorRating = $reviewed ? 3 + ($i % 3) : null;
                $when = match (true) {
                    $type === 'midterm' => $deployment->start_date->toImmutable()->addWeeks(6),
                    // Finished (summer) deployments: final rated a few days before the end date.
                    $deployment->status === DeploymentStatus::Completed => $deployment->end_date->toImmutable()->subDays(5)->setTime(10, 0),
                    default => now()->toImmutable()->subDays(2),
                };

                Evaluation::updateOrCreate(
                    ['deployment_id' => $deployment->id, 'type' => $type],
                    [
                        'ratings' => $ratings,
                        'criteria_snapshot' => $complete ? $snapshot : null,
                        'partner_mean' => $mean,
                        'comment' => $i % 2 === 0 ? self::EVALUATION_COMMENTS[$i % count(self::EVALUATION_COMMENTS)] : null,
                        'status' => $status,
                        'submitted_by' => $complete ? $deployment->industryPartner->user_id : null,
                        'submitted_at' => $complete ? $when : null,
                        'coordinator_rating' => $coordinatorRating,
                        'coordinator_note' => $reviewed && $i % 3 === 0 ? 'Weekly reports complete and on time.' : null,
                        'final_rating' => $reviewed ? EvaluationService::finalRating($mean, $coordinatorRating) : null,
                        'reviewed_by' => $reviewed ? $deployment->assigned_by : null,
                        'reviewed_at' => $reviewed ? $when->addDays(3) : null,
                        'return_note' => $status === EvaluationStatus::Returned ? self::EVALUATION_RETURN_NOTE : null,
                    ],
                );
            }

            Evaluation::query()
                ->where('deployment_id', $deployment->id)
                ->whereNotIn('type', array_keys(array_filter($plan)) ?: ['none'])
                ->delete();
        }
    }

    // Closing and reopening (Revisions R2, R3)

    /** R3: closed → reopened → week 9 unlocked → re-signed → closed again. */
    private const FULL_HISTORY = 10;

    private const FULL_HISTORY_REASON = 'Week 9 hours entered as 80 instead of 8';

    /** R3: closed, then reopened and still open, so the partner sees it and "Close now" can be demoed. */
    private const REOPENED_NOW = 0;

    private const REOPENED_NOW_REASON = 'The partner asked to correct the supervisor name on the final evaluation';

    /**
     * CLOSED_BY deployments get their status events as if the named action had been the last one
     * (written directly, so no notifications are sent while seeding). FULL_HISTORY then goes
     * through a reopen and closes again; REOPENED_NOW stays reopened (completed, all conditions
     * met). ONE_SIGNATURE_AWAY stays completed: countersigning its week 13 closes it.
     *
     * @param  list<Deployment>  $deployments
     */
    private function closures(array $deployments): void
    {
        foreach ($deployments as $i => $deployment) {
            DeploymentStatusEvent::query()->where('deployment_id', $deployment->id)->delete();
            if (! array_key_exists($i, self::CLOSED_BY)) {
                continue;
            }

            $trigger = self::CLOSED_BY[$i];
            $deployment = $deployment->fresh(['student.user.program', 'industryPartner', 'final', 'weeklyReports']);
            $reports = $deployment->weeklyReports->keyBy('week_number');
            $partnerUserId = $deployment->industryPartner->user_id;
            $coordinatorId = $deployment->assigned_by;
            [$closedAt, $actorId] = $trigger === 'report_signed'
                ? [$reports[13]->signed_at, $reports[13]->signed_by]
                : [$deployment->final->reviewed_at, $deployment->final->reviewed_by];
            $snapshot = [
                'signed_hours' => round((float) $deployment->weeklyReports->where('status', WeeklyReportStatus::Signed)->sum('total_hours'), 2),
                'required_hours' => (int) ($deployment->student->user->program?->required_ojt_hours ?? 486),
                'pending_reports' => 0,
                'final_evaluation_status' => EvaluationStatus::Reviewed->value,
            ];
            $event = fn (string $type, CarbonInterface $at, string $trigger, ?int $actor, ?string $reason = null) => DeploymentStatusEvent::create([
                'deployment_id' => $deployment->id, 'type' => $type, 'occurred_at' => $at, 'trigger' => $trigger,
                'reason' => $reason, 'actor_id' => $actor, 'snapshot' => $snapshot,
            ]);

            $event(DeploymentStatusEvent::CLOSED, $closedAt, $trigger, $actorId);

            if ($i === self::REOPENED_NOW) {
                $event(DeploymentStatusEvent::REOPENED, now()->subDay()->setTime(9, 30), 'reopen', $coordinatorId, self::REOPENED_NOW_REASON);
                $deployment->update(['status' => DeploymentStatus::Completed, 'closed_at' => null]);

                continue;
            }

            if ($i === self::FULL_HISTORY) {
                // Reopened, week 9 unlocked and corrected by the student, countersigned again → closed.
                $reopenedAt = CarbonImmutable::parse($closedAt)->addDays(21)->setTime(9, 0);
                $resignedAt = $reopenedAt->addDays(3)->setTime(15, 0);
                $event(DeploymentStatusEvent::REOPENED, $reopenedAt, 'reopen', $coordinatorId, self::FULL_HISTORY_REASON);
                $reports[9]->update(['signed_by' => $partnerUserId, 'signed_at' => $resignedAt, 'submitted_at' => $resignedAt->subDay()]);
                $event(DeploymentStatusEvent::CLOSED, $resignedAt, 'report_signed', $partnerUserId);
                $closedAt = $resignedAt;
            }

            $deployment->update(['status' => DeploymentStatus::Closed, 'closed_at' => $closedAt]);
        }
    }

    /**
     * Mostly 3–5 with an occasional 2 (deterministic).
     *
     * @return array<string, int>
     */
    private function demoRatings(int $index, string $type): array
    {
        $ratings = [];
        foreach (array_keys(EvaluationService::criteria()) as $k => $key) {
            $value = 3 + (($index * 7 + $k * 3 + ($type === 'final' ? 1 : 0)) % 3);
            $ratings[$key] = ($index + $k) % 11 === 0 ? 2 : $value;
        }

        return $ratings;
    }

    // Analytics history, algorithm data and feedback (Module 9)

    /**
     * Completed deployments in the 4 terms before START_DATE's term, oldest first. The last of
     * those terms (Midyear) also holds the COMPLETED_STUDENTS' deployments, so it shows 80.
     */
    private const HISTORY = [48, 55, 63, 77];

    private const ALUMNI_EMAIL = 'alumni%03d@demo.gias.test';

    /**
     * When an algorithm wasn't the one used, the chance (%) that it still ranked the chosen
     * partner 1st. Different per algorithm so the comparison shows a spread.
     */
    private const RANK1_CHANCE = ['cos' => 30, 'wsm' => 55, 'fuzzy' => 45];

    private const FEEDBACK_COUNT = 25;

    /** Coordinator ratings (1–5) cycled per algorithm. */
    private const FEEDBACK_RATINGS = [
        'cos' => [3, 4, 3, 2, 4, 3, 3, 4, 3],
        'wsm' => [5, 4, 4, 5, 4, 5, 4, 4, 5],
        'fuzzy' => [4, 4, 3, 5, 4, 3, 4, 4, 4],
    ];

    /**
     * Graduated (inactive) students with completed, signed and evaluated deployments in earlier
     * terms, so the trend and past-term reports have history. Their deployments are rebuilt on
     * every run.
     *
     * @param  list<array{profile: IndustryPartner, interns: int}>  $partners
     * @param  array<int, int>  $coordinators
     */
    private function history(Collection $programs, array $partners, array $coordinators): void
    {
        $terms = array_reverse(array_slice(AcademicTerm::list(count(self::HISTORY) + 1, AcademicTerm::forDate(self::START_DATE)), 1));
        $hosts = array_values(array_filter(array_column($partners, 'profile'), fn (IndustryPartner $p) => $p->location !== null));
        $programList = $programs->values();
        $criteria = EvaluationService::criteria();
        $snapshot = json_encode(collect($criteria)->map(fn (string $label, string $key) => ['key' => $key, 'label' => $label])->values()->all());
        $now = now();
        $reports = [];
        $entries = [];
        $evaluations = [];
        $n = 0;

        foreach ($terms as $t => $term) {
            // One entry per slot, shuffled: a term never puts more interns at a partner than it has slots.
            $pool = [];
            foreach ($hosts as $host) {
                array_push($pool, ...array_fill(0, $host->intern_slots, $host));
            }
            for ($i = count($pool) - 1; $i > 0; $i--) {
                $j = mt_rand(0, $i);
                [$pool[$i], $pool[$j]] = [$pool[$j], $pool[$i]];
            }

            for ($k = 0; $k < self::HISTORY[$t]; $k++, $n++) {
                [$city, $province, $lat, $lng] = self::TOWNS[$n % count(self::TOWNS)];
                $program = $programList[($n * 7) % $programList->count()];
                $user = $this->user(sprintf(self::ALUMNI_EMAIL, $n + 1), [
                    'name' => self::FIRST_NAMES[($n * 7) % count(self::FIRST_NAMES)].' '.self::LAST_NAMES[($n * 3 + $t) % count(self::LAST_NAMES)],
                    'role' => UserRole::Student,
                    'status' => UserStatus::Inactive, // graduated
                    'program_id' => $program->id,
                ]);
                $student = Student::updateOrCreate(['user_id' => $user->id], [
                    'student_number' => sprintf('DEMO-ALUM-%04d', $n + 1),
                    'year_level' => 4,
                    'contact_number' => sprintf('0917%07d', ($n * 7919 + 1000000) % 10000000),
                    'address' => 'Purok '.(1 + $n % 7),
                    'city' => $city,
                    'province' => $province,
                    'home_location' => Point::makeGeodetic($lat + mt_rand(-150, 150) / 10000, $lng + mt_rand(-150, 150) / 10000),
                    'geocode_status' => GeocodeStatus::Located,
                ]);
                $student->deployments()->delete(); // reports and evaluations cascade

                $host = $pool[$k % count($pool)];
                $start = $term->start->addWeeks($k % 3);
                $end = $start->addWeeks(13)->subDay();
                $coordinatorId = $coordinators[$program->id] ?? null;
                [$algorithm, $ranks] = $this->algorithmChoice();

                $deployment = Deployment::create([
                    'student_id' => $student->id,
                    'industry_partner_id' => $host->id,
                    'status' => DeploymentStatus::Completed,
                    'start_date' => $start->toDateString(),
                    'end_date' => $end->toDateString(),
                    'assigned_by' => $coordinatorId,
                    'algorithm_used' => $algorithm,
                    'rank_cos' => $ranks['cos'],
                    'rank_wsm' => $ranks['wsm'],
                    'rank_fuzzy' => $ranks['fuzzy'],
                    'completed_at' => $end->setTime(17, 0),
                    'completed_by' => $coordinatorId,
                ]);

                for ($week = 1; $week <= 13; $week++) {
                    [$from, $to] = WeeklyReportService::periodFor($start, $week);
                    $days = $this->demoWeek(1000 + $n, $week, $from, 'varied');
                    $entries["{$deployment->id}:{$week}"] = $days;
                    $reports[] = [
                        'deployment_id' => $deployment->id,
                        'week_number' => $week,
                        'period_start' => $from->toDateString(),
                        'period_end' => $to->toDateString(),
                        'total_hours' => round(array_sum(array_column($days, 'minutes')) / 60, 2),
                        'tasks' => self::TASKS[($n + $week) % count(self::TASKS)],
                        'learnings' => null,
                        'status' => WeeklyReportStatus::Signed->value,
                        'submitted_at' => $to->addDay()->setTime(9, 0),
                        'signed_by' => $host->user_id,
                        'signed_at' => $to->addDays(2)->setTime(15, 0),
                        'created_at' => $now,
                        'updated_at' => $now,
                    ];
                }

                $ratings = $this->demoRatings($n + 100, 'final');
                $mean = round(array_sum($ratings) / count($ratings), 2);
                $coordinatorRating = 3 + ($n % 3);
                $evaluations[] = [
                    'deployment_id' => $deployment->id,
                    'type' => EvaluationType::Final->value,
                    'ratings' => json_encode($ratings),
                    'criteria_snapshot' => $snapshot,
                    'partner_mean' => $mean,
                    'comment' => null,
                    'status' => EvaluationStatus::Reviewed->value,
                    'submitted_by' => $host->user_id,
                    'submitted_at' => $end->subDays(3)->setTime(10, 0),
                    'coordinator_rating' => $coordinatorRating,
                    'coordinator_note' => null,
                    'final_rating' => EvaluationService::finalRating($mean, $coordinatorRating),
                    'reviewed_by' => $coordinatorId,
                    'reviewed_at' => $end->setTime(16, 0),
                    'return_note' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        foreach (array_chunk($reports, 500) as $chunk) {
            DB::table('weekly_reports')->insert($chunk);
        }

        // Revision R5: each alumni week's DTR entries, attached to the report ids just inserted.
        $rows = [];
        foreach (array_chunk(array_unique(array_column($reports, 'deployment_id')), 500) as $ids) {
            $inserted = DB::table('weekly_reports')->whereIn('deployment_id', $ids)->get(['id', 'deployment_id', 'week_number']);
            foreach ($inserted as $report) {
                foreach ($entries["{$report->deployment_id}:{$report->week_number}"] ?? [] as $day) {
                    $rows[] = ['deployment_id' => $report->deployment_id, 'weekly_report_id' => $report->id] + $day;
                }
            }
        }
        foreach (array_chunk($rows, 1000) as $chunk) {
            DB::table('dtr_entries')->insert($chunk);
        }

        foreach (array_chunk($evaluations, 500) as $chunk) {
            DB::table('evaluations')->insert($chunk);
        }
    }

    /**
     * Which algorithm the coordinator followed (or manual) and where each algorithm ranked the
     * chosen partner.
     *
     * @return array{0: string, 1: array{cos: int, wsm: int, fuzzy: int}}
     */
    private function algorithmChoice(): array
    {
        $roll = mt_rand(1, 100);
        $used = match (true) {
            $roll <= 35 => 'wsm',
            $roll <= 60 => 'fuzzy',
            $roll <= 82 => 'cos',
            default => 'manual',
        };

        $ranks = [];
        foreach (self::RANK1_CHANCE as $algorithm => $chance) {
            $r = mt_rand(1, 100);
            $ranks[$algorithm] = $algorithm === $used
                ? ($r <= 75 ? 1 : ($r <= 92 ? 2 : 3))
                : ($r <= $chance ? 1 : ($r <= $chance + 25 ? mt_rand(2, 3) : mt_rand(4, 9)));
        }

        return [$used, $ranks];
    }

    /**
     * @param  list<Deployment>  $deployments
     */
    private function algorithmData(array $deployments): void
    {
        foreach ($deployments as $deployment) {
            [$algorithm, $ranks] = $this->algorithmChoice();
            $deployment->update([
                'algorithm_used' => $algorithm,
                'rank_cos' => $ranks['cos'],
                'rank_wsm' => $ranks['wsm'],
                'rank_fuzzy' => $ranks['fuzzy'],
            ]);
        }
    }

    /**
     * Coordinators' 1–5 ratings of each algorithm's list, given in the current term before the
     * placements. Replaces any feedback on demo students.
     *
     * @param  list<Student>  $students
     * @param  array<int, int>  $coordinators
     */
    private function feedback(array $students, array $coordinators): void
    {
        RecommendationFeedback::query()->whereIn('student_id', array_map(fn (Student $s) => $s->id, $students))->delete();
        $algorithms = array_keys(self::FEEDBACK_RATINGS);
        $ratedOn = CarbonImmutable::parse(self::START_DATE)->subDays(20);

        for ($i = 0; $i < self::FEEDBACK_COUNT; $i++) {
            $student = $students[($i * 7) % 44];
            $algorithm = $algorithms[$i % 3];
            $at = $ratedOn->addDays($i)->setTime(10, 0);
            $feedback = RecommendationFeedback::create([
                'student_id' => $student->id,
                'algorithm' => $algorithm,
                'rating' => self::FEEDBACK_RATINGS[$algorithm][intdiv($i, 3) % count(self::FEEDBACK_RATINGS[$algorithm])],
                'comment' => $i % 4 === 0 ? 'Top picks matched the student’s skills and commute.' : null,
                'rated_by' => $coordinators[$student->user->program_id] ?? null,
                'snapshot' => ['algorithm' => $algorithm, 'seeded' => true],
            ]);
            $feedback->forceFill(['created_at' => $at, 'updated_at' => $at])->save();
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function user(string $email, array $attributes): User
    {
        $user = User::query()->firstOrNew(['email' => $email]);
        $user->forceFill($attributes + [
            'password' => $this->passwordHash,
            'email_verified_at' => now(),
            'review_note' => null,
        ])->save();

        return $user;
    }
}
