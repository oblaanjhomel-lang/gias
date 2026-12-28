<?php

namespace App\Listeners;

use App\Enums\AttemptStatus;
use App\Enums\UserRole;
use App\Enums\UserStatus;
use App\Events\AssessmentPublished;
use App\Models\User;
use App\Notifications\AssessmentAvailable;

/**
 * The program's active students who have no (non-voided) attempt yet.
 */
class SendAssessmentAvailableNotifications
{
    use SendsNotifications;

    public function handle(AssessmentPublished $event): void
    {
        $assessment = $event->assessment;

        // Random-draw programs keep their test for switching back, but their students don't take it.
        if (! $assessment->program->placement_method->usesSkillsTest()) {
            return;
        }

        $students = User::query()
            ->where('role', UserRole::Student)
            ->where('status', UserStatus::Active)
            ->where('program_id', $assessment->program_id)
            ->whereDoesntHave('student.assessmentAttempts', fn ($q) => $q->where('status', '<>', AttemptStatus::Voided))
            ->get();

        $this->send($students, new AssessmentAvailable($assessment->id));
    }
}
