<?php

namespace App\Notifications;

use App\Models\Deployment;

/**
 * A deployment closed automatically: to the student, the program coordinator and the partner.
 */
class DeploymentClosedNotice extends GiasNotification
{
    public static function forStudent(Deployment $deployment): self
    {
        return new self(
            "Your OJT at {$deployment->industryPartner->company_name} is complete and closed. Your records stay available to you.",
            '/student/deployment',
            'Open my deployment',
            ['deployment_id' => $deployment->id],
        );
    }

    public static function forCoordinator(Deployment $deployment): self
    {
        return new self(
            "{$deployment->student->user->name}’s deployment at {$deployment->industryPartner->company_name} closed automatically.",
            '/coordinator/monitoring',
            'Open monitoring',
            ['deployment_id' => $deployment->id],
        );
    }

    public static function forPartner(Deployment $deployment): self
    {
        return new self(
            "{$deployment->student->user->name}’s OJT is complete. Their records are no longer available in your account.",
            '/partner/interns',
            'View our interns',
            ['deployment_id' => $deployment->id],
        );
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(string $message, string $actionPath, string $actionLabel, array $meta = [])
    {
        parent::__construct('deployment', $message, $actionPath, $actionLabel, $meta, 'GIAS: OJT closed');
    }
}
