<?php

namespace App\Services;

use App\Enums\AssessmentKind;
use App\Enums\AssessmentStatus;
use App\Enums\AttemptStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Models\Assessment;
use App\Models\AssessmentAttempt;
use App\Models\Program;
use App\Models\Student;
use App\Models\User;

/**
 * Where students stand on the two Module 5R assessments. "Ready" = both SUBMITTED, which a
 * student needs before they can be recommended or placed.
 */
class AssessmentStatusService
{
    public function __construct(private readonly ProgramAccessService $access) {}

    /**
     * @return array{skills: string, personality: string, ready: bool}
     */
    public function forStudent(Student $student): array
    {
        return $this->forStudents([$student->id])[$student->id];
    }

    public function isReady(Student $student): bool
    {
        return $this->forStudent($student)['ready'];
    }

    /**
     * none | in_progress | submitted per kind (voided attempts don't count).
     *
     * @param  list<int>  $studentIds
     * @return array<int, array{skills: string, personality: string, ready: bool}>
     */
    public function forStudents(array $studentIds): array
    {
        $status = [];
        foreach ($studentIds as $id) {
            $status[$id] = ['skills' => 'none', 'personality' => 'none'];
        }

        if ($studentIds !== []) {
            AssessmentAttempt::query()
                ->whereIn('student_id', $studentIds)
                ->where('status', '<>', AttemptStatus::Voided)
                ->get(['student_id', 'kind', 'status'])
                ->each(function (AssessmentAttempt $a) use (&$status) {
                    $status[$a->student_id][$a->kind->value] = $a->status->value;
                });
        }

        foreach ($status as $id => $s) {
            $status[$id]['ready'] = $s['skills'] === 'submitted' && $s['personality'] === 'submitted';
        }

        return $status;
    }

    /**
     * @return array{program_id: int, skills_published: bool, personality_published: bool, students_not_ready: int}
     */
    public function forProgram(User $actor, Program $program): array
    {
        $this->access->authorize($actor, $program->id);

        return $this->programSummary($program->id);
    }

    /**
     * @return array{program_id: int, skills_published: bool, personality_published: bool, students_not_ready: int}
     */
    public function programSummary(int $programId): array
    {
        $published = Assessment::query()
            ->where('program_id', $programId)
            ->where('status', AssessmentStatus::Published)
            ->pluck('kind')
            ->map(fn (AssessmentKind $k) => $k->value)
            ->all();

        $studentIds = Student::query()
            ->whereHas('user', fn ($q) => $q->where('role', UserRole::Student)
                ->where('status', UserStatus::Active)
                ->where('program_id', $programId))
            ->pluck('id')
            ->all();

        $notReady = collect($this->forStudents($studentIds))->reject(fn (array $s) => $s['ready'])->count();

        return [
            'program_id' => $programId,
            'skills_published' => in_array('skills', $published, true),
            'personality_published' => in_array('personality', $published, true),
            'students_not_ready' => $notReady,
        ];
    }
}
