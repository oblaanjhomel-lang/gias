<?php

namespace App\Enums;

enum FaceEnrolmentStatus: string
{
    /** Waiting for the coordinator (or admin). */
    case Pending = 'pending';
    /** The face photo check-ins are verified against. At most one per student. */
    case Approved = 'approved';
    /** Not accepted by the reviewer (see review_note). Photo and template already deleted. */
    case Returned = 'returned';
    /** An approved enrolment superseded by a newer one. Photo and template already deleted. */
    case Replaced = 'replaced';
}
