<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use App\Models\WeeklyReport;

/**
 * Ownership only. The status flow (what can happen in which state) is enforced in
 * WeeklyReportService and answers 422; failing these checks answers 403.
 */
class WeeklyReportPolicy
{
    /** The student whose deployment it is. */
    public function manage(User $user, WeeklyReport $report): bool
    {
        return $user->role === UserRole::Student
            && $report->deployment->student?->user_id === $user->id;
    }

    /** Coordinator of the student's program (active) or an admin: unlock a signed report (Revision R3). */
    public function unlock(User $user, WeeklyReport $report): bool
    {
        $studentUser = $report->deployment->student?->user;

        return $studentUser !== null && (new UserPolicy)->manageStudent($user, $studentUser);
    }

    /**
     * The Industry Partner hosting the deployment (countersign / return / view), only while the
     * deployment is active or completed: a closed or withdrawn intern's records answer 403.
     */
    public function review(User $user, WeeklyReport $report): bool
    {
        return $user->role === UserRole::Partner
            && $report->deployment->industryPartner?->user_id === $user->id
            && $report->deployment->status->isVisibleToPartner();
    }
}
