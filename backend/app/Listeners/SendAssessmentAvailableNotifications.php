<?php

namespace App\Listeners;

use App\Enums\AttemptStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Events\AssessmentPublished;
use App\Models\User;
use App\Notifications\AssessmentAvailable;

/**
 * The program's active students who have no attempt of that kind yet.
 */
class SendAssessmentAvailableNotifications
{
    use SendsNotifications;

    public function handle(AssessmentPublished $event): void
    {
        $assessment = $event->assessment;

        $students = User::query()
            ->where('role', UserRole::Student)
            ->where('status', UserStatus::Active)
            ->where('program_id', $assessment->program_id)
            ->whereDoesntHave('student.assessmentAttempts', fn ($q) => $q
                ->where('kind', $assessment->kind)
                ->where('status', '<>', AttemptStatus::Voided))
            ->get();

        $this->send($students, new AssessmentAvailable($assessment->kind->value, $assessment->id));
    }
}
