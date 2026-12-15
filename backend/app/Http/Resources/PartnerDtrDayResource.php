<?php

namespace App\Http\Resources;

use App\Models\DtrEntry;
use Illuminate\Http\Request;

/**
 * A day in the partner's list of open DTR days (GET /api/partner/dtr), which spans interns:
 * a DtrEntryResource plus the deployment and intern it belongs to. Needs deployment.student.user.
 *
 * @mixin DtrEntry
 */
class PartnerDtrDayResource extends DtrEntryResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return parent::toArray($request) + [
            'deployment_id' => $this->deployment_id,
            'intern' => [
                'name' => $this->deployment->student->user->name,
                'student_number' => $this->deployment->student->student_number,
            ],
        ];
    }
}
