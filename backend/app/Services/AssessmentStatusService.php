<?php

namespace App\Services;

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
 * Where students stand on their program's skills assessment (Module 5R). "Ready" = SUBMITTED,
 * which a student needs before they can be recommended or placed.
 */
class AssessmentStatusService
{
    public function __construct(private readonly ProgramAccessService $access) {}

    /**
     * @return array{status: string, ready: bool}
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
     * none | in_progress | submitted (a voided attempt doesn't count).
     *
     * @param  list<int>  $studentIds
     * @return array<int, array{status: string, ready: bool}>
     */
    public function forStudents(array $studentIds): array
    {
        $status = array_fill_keys($studentIds, 'none');

        if ($studentIds !== []) {
            AssessmentAttempt::query()
                ->whereIn('student_id', $studentIds)
                ->where('status', '<>', AttemptStatus::Voided)
                ->get(['student_id', 'status'])
                ->each(function (AssessmentAttempt $a) use (&$status) {
                    $status[$a->student_id] = $a->status->value;
                });
        }

        return array_map(fn (string $s) => ['status' => $s, 'ready' => $s === AttemptStatus::Submitted->value], $status);
    }

    /**
     * @return array{program_id: int, published: bool, students_not_ready: int}
     */
    public function forProgram(User $actor, Program $program): array
    {
        $this->access->authorize($actor, $program->id);

        return $this->programSummary($program->id);
    }

    /**
     * @return array{program_id: int, published: bool, students_not_ready: int}
     */
    public function programSummary(int $programId): array
    {
        $studentIds = Student::query()
            ->whereHas('user', fn ($q) => $q->where('role', UserRole::Student)
                ->where('status', UserStatus::Active)
                ->where('program_id', $programId))
            ->pluck('id')
            ->all();

        return [
            'program_id' => $programId,
            'published' => Assessment::query()->where('program_id', $programId)->where('status', AssessmentStatus::Published)->exists(),
            'students_not_ready' => collect($this->forStudents($studentIds))->reject(fn (array $s) => $s['ready'])->count(),
        ];
    }
}
