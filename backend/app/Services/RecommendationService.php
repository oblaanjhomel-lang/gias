<?php

namespace App\Services;

use App\Enums\DeploymentStatus;
use App\Enums\PlacementMethod;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Exceptions\AssessmentIncompleteException;
use App\Models\IndustryPartner;
use App\Models\PlacementPreference;
use App\Models\Program;
use App\Models\SchoolYear;
use App\Models\Skill;
use App\Models\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ranks Industry Partners for students with three recommenders (cosine similarity, WSM, fuzzy).
 * ADVISORY ONLY: nothing here creates a deployment; see PlacementService.
 *
 * Public ids are USER ids (students and partners), as everywhere else in the API.
 * Module 5R: everything is per PROGRAM. Candidates are active partners that accept the
 * student's program and have open slots (open = intern_slots − active deployments, one shared
 * pool), plus the partner where the student is already placed. Vectors use that program's
 * active skills and the partner's needs for that program. Student levels come only from
 * the skills assessment; a student must have SUBMITTED it to be recommended or placed.
 */
class RecommendationService
{
    public const ALGORITHMS = ['cos', 'wsm', 'fuzzy'];

    /** The draft "algorithm" (and algorithm_used) of a random-draw program. */
    public const RANDOM = 'random';

    /** The draft "algorithm" (and algorithm_used) of a student-preference program. */
    public const PREFERENCE = 'preference';

    public function __construct(
        private readonly CosineSimilarityService $cosine,
        private readonly WeightedSumService $wsm,
        private readonly FuzzyLogicService $fuzzy,
        private readonly RecommendationSettingsService $settings,
        private readonly AssessmentStatusService $assessmentStatus,
    ) {}

    /**
     * Full recommendation for one student: rankings per algorithm, comparison, agreement,
     * explanations and the full partners left out.
     * 409 (assessment_incomplete) when the student hasn't submitted the skills assessment.
     *
     * @return array<string, mixed>
     */
    public function recommendFor(User $studentUser, User $viewer): array
    {
        $student = $this->studentProfile($studentUser);
        $student->load(['user.program', 'activeDeployment.industryPartner']);
        $this->ensureReady($student);

        $programId = (int) $student->user->program_id;
        $skills = $this->activeSkills($programId);
        $settings = $this->settings->values();
        $placedAt = $student->activeDeployment?->industry_partner_id;

        $pool = $this->partnerPool($programId);
        if ($placedAt !== null && ! $pool->contains('id', $placedAt)) {
            $current = $this->partnerPool()->firstWhere('id', $placedAt);
            if ($current) {
                $pool->push($current);
            }
        }
        [$candidates, $excluded] = $pool->partition(fn (IndustryPartner $p) => $p->open > 0 || $p->id === $placedAt);

        $needs = $this->partnerNeeds($candidates->modelKeys(), $programId);
        $levels = $this->studentLevels([$student->id])[$student->id] ?? [];
        $distances = $this->distances([$student->id], $candidates->modelKeys())[$student->id] ?? [];

        $rows = $candidates->map(fn (IndustryPartner $p) => [
            'partner' => $p,
            'distance_km' => $distances[$p->id] ?? null,
            'needs' => $needs[$p->id] ?? [],
            'results' => $this->evaluate($skills, $levels, $needs[$p->id] ?? [], $distances[$p->id] ?? null, $p->open, $settings),
        ])->values()->all();

        $rankings = [];
        foreach (self::ALGORITHMS as $algorithm) {
            $rankings[$algorithm] = [];
            foreach ($this->sortRows($rows, $algorithm) as $i => $row) {
                $rankings[$algorithm][] = [
                    'partner_id' => $row['partner']->user_id,
                    'score' => round($row['results'][$algorithm]['score'], 4),
                    'rank' => $i + 1,
                ];
            }
        }

        $rankOf = [];
        foreach ($rankings as $algorithm => $list) {
            foreach ($list as $entry) {
                $rankOf[$algorithm][$entry['partner_id']] = $entry;
            }
        }

        $partners = [];
        $explanations = [];
        $compare = [];
        foreach ($rows as $row) {
            /** @var IndustryPartner $p */
            $p = $row['partner'];
            $id = $p->user_id;
            $needed = count($row['needs']);
            $matched = count(array_filter(array_keys($row['needs']), fn (int $k) => ($levels[$k] ?? 0) > 0 && isset($skills[$k])));

            $partners[] = [
                'id' => $id,
                'company_name' => $p->company_name,
                'city' => $p->city,
                'province' => $p->province->value,
                'distance_km' => $row['distance_km'] === null ? null : round($row['distance_km'], 1),
                'intern_slots' => $p->intern_slots,
                'open' => $p->open,
                'skills_needed' => count(array_intersect_key($row['needs'], $skills)),
                'skills_matched' => $matched,
                'is_current_placement' => $p->id === $placedAt,
            ];

            // A list (not keyed by id): API resources re-index integer-keyed arrays.
            $explanations[] = ['partner_id' => $id] + array_map(
                fn (array $result) => ['score' => round($result['score'], 4)] + $result['breakdown'],
                $row['results'],
            );

            $ranks = array_map(fn (string $a) => $rankOf[$a][$id]['rank'], self::ALGORITHMS);
            $compare[] = [
                'partner_id' => $id,
                'company_name' => $p->company_name,
                'cos' => ['score' => $rankOf['cos'][$id]['score'], 'rank' => $rankOf['cos'][$id]['rank']],
                'wsm' => ['score' => $rankOf['wsm'][$id]['score'], 'rank' => $rankOf['wsm'][$id]['rank']],
                'fuzzy' => ['score' => $rankOf['fuzzy'][$id]['score'], 'rank' => $rankOf['fuzzy'][$id]['rank']],
                'average_rank' => round(array_sum($ranks) / count($ranks), 2),
            ];
        }
        usort($compare, fn (array $a, array $b) => [$a['average_rank'], $a['company_name']] <=> [$b['average_rank'], $b['company_name']]);

        $top = array_map(fn (array $list) => $list[0]['partner_id'] ?? null, $rankings);

        return [
            'student' => $this->studentSummary($student, $skills),
            'partners' => $partners,
            'rankings' => $rankings,
            'compare' => $compare,
            'agreement' => [
                'all_agree' => ! in_array(null, $top, true) && count(array_unique($top)) === 1,
                'top' => $top,
            ],
            'excluded' => $excluded->map(fn (IndustryPartner $p) => [
                'id' => $p->user_id,
                'company_name' => $p->company_name,
                'city' => $p->city,
                'intern_slots' => $p->intern_slots,
            ])->values()->all(),
            'explanations' => $explanations,
            'settings' => $settings,
        ];
    }

    /**
     * 409 unless the student has submitted the skills assessment.
     */
    private function ensureReady(Student $student): void
    {
        $status = $this->assessmentStatus->forStudent($student);
        if (! $status['ready']) {
            throw new AssessmentIncompleteException($student->user->name, $status);
        }
    }

    /**
     * What gets stored with a deployment / feedback: each algorithm's ranked list with names.
     *
     * @param  array<string, mixed>  $result  recommendFor() output
     * @return array<string, mixed>
     */
    public function snapshot(array $result, ?string $only = null): array
    {
        $names = array_column($result['partners'], 'company_name', 'id');
        $lists = [];
        foreach ($only ? [$only] : self::ALGORITHMS as $algorithm) {
            $lists[$algorithm] = array_map(fn (array $e) => $e + ['company_name' => $names[$e['partner_id']]], $result['rankings'][$algorithm]);
        }

        return [
            'generated_at' => now()->toIso8601String(),
            'settings' => $result['settings'],
            'rankings' => $lists,
        ];
    }

    /**
     * Active students in the viewer's scope (placed and unplaced) with their placement and
     * top skills; unplaced first. Includes the placed/total counts for the queue header.
     *
     * @return array{students: Collection<int, Student>, placed: int, total: int}
     */
    public function studentsForPlacement(User $viewer): array
    {
        $students = $this->studentsInScope($viewer)
            ->with([
                'user.program',
                'skills' => fn ($q) => $q->where('is_active', true)->orderByDesc('student_skill.level')->orderBy('name'),
                'activeDeployment.industryPartner',
                'placementPreferences.industryPartner:id,company_name',
            ])
            ->get()
            ->sortBy(fn (Student $s) => [$s->activeDeployment ? 1 : 0, $s->user->name])
            ->values();

        $status = $this->assessmentStatus->forStudents($students->modelKeys());
        $students->each(fn (Student $s) => $s->setAttribute('assessment_status', $status[$s->id]));

        return [
            'students' => $students,
            'placed' => $students->filter(fn (Student $s) => $s->activeDeployment !== null)->count(),
            'total' => $students->count(),
        ];
    }

    /**
     * A greedy plan for every unplaced, READY student in scope. NOTHING is saved.
     * All (student, partner) scores sorted high → low; assign while the partner has capacity,
     * one partner per student. A student is only paired with partners accepting their
     * program. Pairs scoring 0 are never proposed. Students who haven't submitted the skills
     * assessment are listed separately as not_assessed.
     *
     * @return array{algorithm: string, proposals: list<array<string, mixed>>, unassigned: list<array<string, mixed>>, not_assessed: list<array<string, mixed>>}
     */
    public function draft(User $viewer, string $algorithm): array
    {
        if ($algorithm === self::RANDOM) {
            return $this->randomDraw($viewer);
        }
        if ($algorithm === self::PREFERENCE) {
            return $this->preferenceDraft($viewer);
        }

        $all = $this->studentsInScope($viewer)
            ->whereDoesntHave('activeDeployment')
            ->whereHas('user.program', fn (Builder $q) => $q->where('placement_method', PlacementMethod::Skills))
            ->with('user.program')
            ->get();
        $status = $this->assessmentStatus->forStudents($all->modelKeys());
        [$students, $notAssessed] = $all->partition(fn (Student $s) => $status[$s->id]['ready']);

        $partners = $this->partnerPool()->filter(fn (IndustryPartner $p) => $p->open > 0)->values();
        $accepts = $this->acceptedPrograms($partners->modelKeys());

        $settings = $this->settings->values();
        $levels = $this->studentLevels($students->modelKeys());
        $distances = $this->distances($students->modelKeys(), $partners->modelKeys());
        $skillsByProgram = [];
        $needsByProgram = [];

        $pairs = [];
        foreach ($students as $student) {
            $programId = (int) $student->user->program_id;
            $skillsByProgram[$programId] ??= $this->activeSkills($programId);
            $needsByProgram[$programId] ??= $this->partnerNeeds($partners->modelKeys(), $programId);

            foreach ($partners as $partner) {
                if (! in_array($programId, $accepts[$partner->id] ?? [], true)) {
                    continue;
                }
                $km = $distances[$student->id][$partner->id] ?? null;
                $score = $this->evaluate(
                    $skillsByProgram[$programId], $levels[$student->id] ?? [], $needsByProgram[$programId][$partner->id] ?? [],
                    $km, $partner->open, $settings, $algorithm,
                )[$algorithm]['score'];

                if ($score > 0) {
                    $pairs[] = ['student' => $student, 'partner' => $partner, 'score' => $score, 'km' => $km];
                }
            }
        }

        usort($pairs, fn (array $a, array $b) => [-$a['score'], $a['km'] ?? INF, $a['student']->user->name, $a['partner']->company_name]
            <=> [-$b['score'], $b['km'] ?? INF, $b['student']->user->name, $b['partner']->company_name]);

        $capacity = $partners->mapWithKeys(fn (IndustryPartner $p) => [$p->id => $p->open])->all();
        $assigned = [];
        $proposals = [];
        foreach ($pairs as $pair) {
            $studentId = $pair['student']->id;
            $partnerId = $pair['partner']->id;
            if (isset($assigned[$studentId]) || $capacity[$partnerId] <= 0) {
                continue;
            }
            $assigned[$studentId] = true;
            $capacity[$partnerId]--;
            $proposals[] = [
                'student' => $this->studentBrief($pair['student']),
                'partner' => [
                    'id' => $pair['partner']->user_id,
                    'company_name' => $pair['partner']->company_name,
                    'city' => $pair['partner']->city,
                ],
                'score' => round($pair['score'], 4),
                'distance_km' => $pair['km'] === null ? null : round($pair['km'], 1),
            ];
        }

        return [
            'algorithm' => $algorithm,
            'proposals' => $proposals,
            'unassigned' => $students
                ->reject(fn (Student $s) => isset($assigned[$s->id]))
                ->map(fn (Student $s) => $this->studentBrief($s))
                ->sortBy('name')
                ->values()
                ->all(),
            'not_assessed' => $notAssessed
                ->map(fn (Student $s) => $this->studentBrief($s) + ['assessment' => $status[$s->id]])
                ->sortBy('name')
                ->values()
                ->all(),
        ];
    }

    /**
     * The lottery for random-draw programs in scope. NOTHING is saved. The unplaced students are
     * put in a random order (drawing names from a hat); in that order each gets the nearest
     * partner to their home that accepts their program and still has an open slot. Without a
     * known distance (no home location, or no partner pin), a random partner with an open slot.
     *
     * @return array{algorithm: string, proposals: list<array<string, mixed>>, unassigned: list<array<string, mixed>>, not_assessed: list<array<string, mixed>>}
     */
    private function randomDraw(User $viewer): array
    {
        $students = $this->studentsInScope($viewer)
            ->whereDoesntHave('activeDeployment')
            ->whereHas('user.program', fn (Builder $q) => $q->where('placement_method', PlacementMethod::RandomDraw))
            ->with('user.program')
            ->get()
            ->shuffle()
            ->values();

        $partners = $this->partnerPool()->filter(fn (IndustryPartner $p) => $p->open > 0)->values();
        $accepts = $this->acceptedPrograms($partners->modelKeys());
        $distances = $this->distances($students->modelKeys(), $partners->modelKeys());
        $capacity = $partners->mapWithKeys(fn (IndustryPartner $p) => [$p->id => $p->open])->all();

        $proposals = [];
        $unassigned = [];
        foreach ($students as $student) {
            $programId = (int) $student->user->program_id;
            $open = $partners->filter(fn (IndustryPartner $p) => $capacity[$p->id] > 0
                && in_array($programId, $accepts[$p->id] ?? [], true));

            if ($open->isEmpty()) {
                $unassigned[] = $this->studentBrief($student);

                continue;
            }

            $known = $open->filter(fn (IndustryPartner $p) => ($distances[$student->id][$p->id] ?? null) !== null);
            $partner = $known->isNotEmpty()
                ? $known->sortBy(fn (IndustryPartner $p) => [$distances[$student->id][$p->id], $p->company_name])->first()
                : $open->random();
            $km = $distances[$student->id][$partner->id] ?? null;
            $capacity[$partner->id]--;

            $proposals[] = [
                'student' => $this->studentBrief($student),
                'partner' => [
                    'id' => $partner->user_id,
                    'company_name' => $partner->company_name,
                    'city' => $partner->city,
                ],
                'score' => null,
                'distance_km' => $km === null ? null : round($km, 1),
            ];
        }

        return [
            'algorithm' => self::RANDOM,
            'proposals' => $proposals,
            'unassigned' => collect($unassigned)->sortBy('name')->values()->all(),
            'not_assessed' => [],
        ];
    }

    /**
     * Placing by preference for student-preference programs in scope. NOTHING is saved. Students
     * who have made choices are served in the order they submitted them (earliest first); each
     * gets their highest choice that still accepts their program and has an open slot. Students
     * whose choices are all full are unassigned; students with no choices are listed apart.
     *
     * @return array{algorithm: string, proposals: list<array<string, mixed>>, unassigned: list<array<string, mixed>>, not_assessed: list<array<string, mixed>>, no_preferences: list<array<string, mixed>>}
     */
    private function preferenceDraft(User $viewer): array
    {
        $all = $this->studentsInScope($viewer)
            ->whereDoesntHave('activeDeployment')
            ->whereHas('user.program', fn (Builder $q) => $q->where('placement_method', PlacementMethod::StudentPreference))
            ->with(['user.program', 'placementPreferences'])
            ->get();
        [$students, $noPreferences] = $all->partition(fn (Student $s) => $s->placementPreferences->isNotEmpty());
        $students = $students
            ->sortBy(fn (Student $s) => [$s->placementPreferences->first()->submitted_at->getTimestamp(), $s->id])
            ->values();

        $partners = $this->partnerPool()->filter(fn (IndustryPartner $p) => $p->open > 0)->keyBy('id');
        $accepts = $this->acceptedPrograms($partners->keys()->all());
        $distances = $this->distances($students->modelKeys(), $partners->keys()->all());
        $capacity = $partners->map(fn (IndustryPartner $p) => $p->open)->all();

        $proposals = [];
        $unassigned = [];
        foreach ($students as $student) {
            $programId = (int) $student->user->program_id;
            $pick = $student->placementPreferences->first(fn (PlacementPreference $pref) => ($capacity[$pref->industry_partner_id] ?? 0) > 0
                && in_array($programId, $accepts[$pref->industry_partner_id] ?? [], true));

            if ($pick === null) {
                $unassigned[] = $this->studentBrief($student);

                continue;
            }

            $partner = $partners[$pick->industry_partner_id];
            $km = $distances[$student->id][$partner->id] ?? null;
            $capacity[$partner->id]--;

            $proposals[] = [
                'student' => $this->studentBrief($student),
                'partner' => [
                    'id' => $partner->user_id,
                    'company_name' => $partner->company_name,
                    'city' => $partner->city,
                ],
                'score' => null,
                'choice' => $pick->choice,
                'distance_km' => $km === null ? null : round($km, 1),
            ];
        }

        return [
            'algorithm' => self::PREFERENCE,
            'proposals' => $proposals,
            'unassigned' => collect($unassigned)->sortBy('name')->values()->all(),
            'not_assessed' => [],
            'no_preferences' => $noPreferences->map(fn (Student $s) => $this->studentBrief($s))->sortBy('name')->values()->all(),
        ];
    }

    /**
     * What a student in a student-preference program can choose from: active partners that
     * accept their program, with open slots and the distance from the student's home, nearest
     * first (unknown distance last).
     *
     * @return list<array{partner: IndustryPartner, open: int, distance_km: float|null}>
     */
    public function partnerOptionsForStudent(Student $student): array
    {
        $partners = $this->partnerPool((int) $student->user->program_id);
        $distances = $this->distances([$student->id], $partners->modelKeys())[$student->id] ?? [];

        return $partners
            ->map(fn (IndustryPartner $p) => [
                'partner' => $p,
                'open' => (int) $p->open,
                'distance_km' => isset($distances[$p->id]) ? round($distances[$p->id], 1) : null,
            ])
            ->sortBy(fn (array $row) => [$row['distance_km'] ?? INF, $row['partner']->company_name])
            ->values()
            ->all();
    }

    /**
     * Student view: the top 3 partners with open slots by WSM. No breakdowns. None for a
     * program without the skills test (no skills to match).
     *
     * @return list<array<string, mixed>>
     */
    public function suggestionsForStudent(User $studentUser): array
    {
        $student = $this->studentProfile($studentUser);
        $programId = (int) $studentUser->program_id;
        if (! ($studentUser->program?->placement_method->usesSkillsTest() ?? true)) {
            return [];
        }
        $partners = $this->partnerPool($programId)->filter(fn (IndustryPartner $p) => $p->open > 0)->values();

        $skills = $this->activeSkills($programId);
        $settings = $this->settings->values();
        $needs = $this->partnerNeeds($partners->modelKeys(), $programId);
        $levels = $this->studentLevels([$student->id])[$student->id] ?? [];
        $distances = $this->distances([$student->id], $partners->modelKeys())[$student->id] ?? [];

        $rows = $partners->map(fn (IndustryPartner $p) => [
            'partner' => $p,
            'distance_km' => $distances[$p->id] ?? null,
            'results' => $this->evaluate($skills, $levels, $needs[$p->id] ?? [], $distances[$p->id] ?? null, $p->open, $settings, 'wsm'),
        ])->all();

        return array_map(fn (array $row) => [
            'id' => $row['partner']->user_id,
            'company_name' => $row['partner']->company_name,
            'city' => $row['partner']->city,
            'province' => $row['partner']->province->value,
            'distance_km' => $row['distance_km'] === null ? null : round($row['distance_km'], 1),
            'open' => $row['partner']->open,
            'score' => round($row['results']['wsm']['score'], 4),
        ], array_slice($this->sortRows($rows, 'wsm'), 0, 3));
    }

    /**
     * Partner view (Revision R2): COUNTS per accepted program only, never names, ids or any
     * per-student data. Per program: assessed (skills assessment submitted), unplaced (no active
     * deployment) active students, and how many of them score ≥ gias.partner_fit_threshold
     * on WSM for this partner.
     *
     * @return list<array{program: array{code: string, name: string}, assessed_unplaced: int, good_fit: int}>
     */
    public function partnerMatchingSummary(User $partnerUser): array
    {
        $partner = $this->partnerPool()->firstWhere('user_id', $partnerUser->id)
            ?? $this->withOpen($partnerUser->industryPartner()->withCount($this->filledCount())->firstOrFail());
        $threshold = (float) config('gias.partner_fit_threshold', 0.60);

        $programs = Program::query()
            ->whereIn('id', $this->acceptedPrograms([$partner->id])[$partner->id] ?? [])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'placement_method']);

        $students = Student::query()
            ->whereHas('user', fn (Builder $q) => $q->where('role', UserRole::Student)->where('status', UserStatus::Active)
                ->whereIn('program_id', $programs->modelKeys()))
            ->whereDoesntHave('activeDeployment')
            ->with('user:id,program_id')
            ->get();
        $status = $this->assessmentStatus->forStudents($students->modelKeys());
        $students = $students->filter(fn (Student $s) => $status[$s->id]['ready'])->values();

        $settings = $this->settings->values();
        $levels = $this->studentLevels($students->modelKeys());
        $distances = $this->distances($students->modelKeys(), [$partner->id]);

        return $programs->map(function (Program $program) use ($students, $partner, $settings, $levels, $distances, $threshold) {
            $skills = $this->activeSkills($program->id);
            $needs = $this->partnerNeeds([$partner->id], $program->id)[$partner->id] ?? [];
            $inProgram = $students->filter(fn (Student $s) => $s->user->program_id === $program->id);

            $goodFit = $inProgram->filter(fn (Student $s) => $this->evaluate(
                $skills, $levels[$s->id] ?? [], $needs, $distances[$s->id][$partner->id] ?? null, $partner->open, $settings, 'wsm',
            )['wsm']['score'] >= $threshold)->count();

            return [
                'program' => ['code' => $program->code, 'name' => $program->name],
                'placement_method' => $program->placement_method->value,
                'assessed_unplaced' => $inProgram->count(),
                'good_fit' => $program->placement_method->usesSkillsTest() ? $goodFit : 0,
            ];
        })->values()->all();
    }

    // Building blocks

    /**
     * Run the algorithms ($only = one of them) for one (student, partner) pair.
     *
     * @return array<string, array{score: float, breakdown: array<string, mixed>}>
     */
    private function evaluate(array $skills, array $levels, array $needs, ?float $km, int $open, array $settings, ?string $only = null): array
    {
        $results = [];
        if ($only === null || $only === 'cos') {
            $results['cos'] = $this->cosine->score($skills, $levels, $needs);
        }
        if ($only === null || $only === 'wsm') {
            $results['wsm'] = $this->wsm->score($skills, $levels, $needs, $km, $open, $settings);
        }
        if ($only === null || $only === 'fuzzy') {
            $results['fuzzy'] = $this->fuzzy->score($skills, $levels, $needs, $km);
        }

        return $results;
    }

    /**
     * Score desc, then distance asc (unknown last), then company name.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private function sortRows(array $rows, string $algorithm): array
    {
        usort($rows, fn (array $a, array $b) => [
            -round($a['results'][$algorithm]['score'], 10), $a['distance_km'] ?? INF, $a['partner']->company_name,
        ] <=> [
            -round($b['results'][$algorithm]['score'], 10), $b['distance_km'] ?? INF, $b['partner']->company_name,
        ]);

        return $rows;
    }

    /**
     * Active partners with `filled` and `open` (= max(slots − active deployments, 0)).
     * With $programId: only partners that accept that program.
     *
     * @return Collection<int, IndustryPartner>
     */
    private function partnerPool(?int $programId = null): Collection
    {
        return IndustryPartner::query()
            ->whereHas('user', fn (Builder $q) => $q->where('role', UserRole::Partner)->where('status', UserStatus::Active))
            ->when($programId !== null, fn (Builder $q) => $q->whereHas('programs', fn (Builder $p) => $p->whereKey($programId)))
            ->withCount($this->filledCount())
            ->orderBy('company_name')
            ->get()
            ->each(fn (IndustryPartner $p) => $this->withOpen($p));
    }

    /**
     * @return array<string, \Closure>
     */
    private function filledCount(): array
    {
        return ['deployments as filled' => fn (Builder $q) => $q->where('status', DeploymentStatus::Active)];
    }

    private function withOpen(IndustryPartner $partner): IndustryPartner
    {
        $partner->setAttribute('open', max($partner->intern_slots - (int) $partner->filled, 0));

        return $partner;
    }

    /**
     * @param  list<int>  $partnerIds  industry_partners.id
     * @return array<int, list<int>> partner id => accepted program ids
     */
    private function acceptedPrograms(array $partnerIds): array
    {
        $accepts = [];
        if ($partnerIds === []) {
            return $accepts;
        }

        DB::table('partner_programs')->whereIn('industry_partner_id', $partnerIds)
            ->get(['industry_partner_id', 'program_id'])
            ->each(function (object $r) use (&$accepts) {
                $accepts[$r->industry_partner_id][] = (int) $r->program_id;
            });

        return $accepts;
    }

    /**
     * @return array<int, string> the program's active skills: id => name
     */
    private function activeSkills(int $programId): array
    {
        return Skill::query()->where('program_id', $programId)->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * What partners need for ONE program.
     *
     * @param  list<int>  $partnerIds  industry_partners.id
     * @return array<int, array<int, int>> partner id => [skill id => importance]
     */
    private function partnerNeeds(array $partnerIds, int $programId): array
    {
        if ($partnerIds === []) {
            return [];
        }

        $needs = [];
        DB::table('partner_skill')
            ->join('skills', 'skills.id', '=', 'partner_skill.skill_id')
            ->where('skills.is_active', true)
            ->where('partner_skill.program_id', $programId)
            ->whereIn('partner_skill.industry_partner_id', $partnerIds)
            ->get(['partner_skill.industry_partner_id', 'partner_skill.skill_id', 'partner_skill.importance'])
            ->each(function (object $row) use (&$needs) {
                $needs[$row->industry_partner_id][$row->skill_id] = (int) $row->importance;
            });

        return $needs;
    }

    /**
     * @param  list<int>  $studentIds  students.id
     * @return array<int, array<int, int>> student id => [skill id => level]
     */
    private function studentLevels(array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        $levels = [];
        DB::table('student_skill')
            ->join('skills', 'skills.id', '=', 'student_skill.skill_id')
            ->where('skills.is_active', true)
            ->whereIn('student_skill.student_id', $studentIds)
            ->get(['student_skill.student_id', 'student_skill.skill_id', 'student_skill.level'])
            ->each(function (object $row) use (&$levels) {
                $levels[$row->student_id][$row->skill_id] = (int) $row->level;
            });

        return $levels;
    }

    /**
     * Every (student, partner) distance in ONE PostGIS query: ST_Distance on geography, in km.
     * null when either point is missing.
     *
     * @param  list<int>  $studentIds  students.id
     * @param  list<int>  $partnerIds  industry_partners.id
     * @return array<int, array<int, float|null>> student id => [partner id => km]
     */
    private function distances(array $studentIds, array $partnerIds): array
    {
        if ($studentIds === [] || $partnerIds === []) {
            return [];
        }

        $matrix = [];
        DB::table('students as s')
            ->crossJoin('industry_partners as ip')
            ->whereIn('s.id', $studentIds)
            ->whereIn('ip.id', $partnerIds)
            ->selectRaw('s.id as student_id, ip.id as partner_id, '
                .'ST_Distance(s.home_location::geography, ip.location::geography) / 1000.0 as km')
            ->get()
            ->each(function (object $row) use (&$matrix) {
                $matrix[$row->student_id][$row->partner_id] = $row->km === null ? null : (float) $row->km;
            });

        return $matrix;
    }

    /**
     * @return Builder<Student>
     */
    private function studentsInScope(User $viewer): Builder
    {
        // Once the admin has set a school year, only its students are placed (students kept
        // from an earlier year for an active placement are monitored, not placed again).
        $schoolYearId = SchoolYear::query()->where('is_current', true)->value('id');

        return Student::query()
            ->when($schoolYearId !== null, fn (Builder $q) => $q->where('school_year_id', $schoolYearId))
            ->whereHas('user', fn (Builder $q) => $q
                ->where('role', UserRole::Student)
                ->where('status', UserStatus::Active)
                ->when($viewer->role !== UserRole::Admin, fn (Builder $q) => $viewer->program_id !== null
                    ? $q->where('program_id', $viewer->program_id)
                    : $q->whereRaw('false')));
    }

    private function studentProfile(User $studentUser): Student
    {
        return $studentUser->student()->firstOrFail();
    }

    /**
     * @return array{id: int, name: string, program: string|null}
     */
    private function studentBrief(Student $student): array
    {
        return [
            'id' => $student->user_id,
            'name' => $student->user->name,
            'program' => $student->user->program?->code,
        ];
    }

    /**
     * The student's ranked partner choices (student-preference programs; empty otherwise).
     *
     * @return list<array{choice: int, partner_id: int, company_name: string}>
     */
    private function preferenceList(Student $student): array
    {
        if ($student->user->program?->placement_method !== PlacementMethod::StudentPreference) {
            return [];
        }

        return $student->placementPreferences()->with('industryPartner:id,user_id,company_name')->get()
            ->map(fn (PlacementPreference $p) => [
                'choice' => $p->choice,
                'partner_id' => $p->industryPartner->user_id,
                'company_name' => $p->industryPartner->company_name,
            ])->all();
    }

    /**
     * @param  array<int, string>  $skills
     * @return array<string, mixed>
     */
    private function studentSummary(Student $student, array $skills): array
    {
        $levels = $this->studentLevels([$student->id])[$student->id] ?? [];
        $list = [];
        foreach ($levels as $skillId => $level) {
            if (isset($skills[$skillId])) {
                $list[] = ['skill_id' => $skillId, 'name' => $skills[$skillId], 'level' => $level];
            }
        }
        usort($list, fn (array $a, array $b) => [$b['level'], $a['name']] <=> [$a['level'], $b['name']]);

        $deployment = $student->activeDeployment;

        return [
            'id' => $student->user_id,
            'name' => $student->user->name,
            'program' => $student->user->program ? [
                'code' => $student->user->program->code,
                'name' => $student->user->program->name,
            ] : null,
            'city' => $student->city,
            'province' => $student->province->value,
            'has_home_location' => $student->home_location !== null,
            'placement_method' => $student->user->program?->placement_method->value,
            'preferences' => $this->preferenceList($student),
            'skills' => $list,
            'placement' => $deployment ? [
                'deployment_id' => $deployment->id,
                'partner_id' => $deployment->industryPartner->user_id,
                'company_name' => $deployment->industryPartner->company_name,
                'start_date' => $deployment->start_date?->toDateString(),
            ] : null,
        ];
    }
}
