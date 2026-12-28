<?php

namespace App\Notifications;

use App\Models\Deployment;
use App\Models\DeploymentStatusEvent;

/**
 * A closed deployment was reopened for corrections: to the student, the partner and the overseers (admins, dean).
 */
class DeploymentReopenedNotice extends GiasNotification
{
    public static function forStudent(Deployment $deployment): self
    {
        return new self(
            "Your OJT record at {$deployment->industryPartner->company_name} was reopened for corrections.",
            '/student/deployment',
            'Open my deployment',
            ['deployment_id' => $deployment->id],
        );
    }

    public static function forPartner(Deployment $deployment, DeploymentStatusEvent $reopen): self
    {
        return new self(
            "{$deployment->student->user->name}’s OJT record was reopened for corrections: {$reopen->reason}. You can view it until it closes again.",
            '/partner/interns',
            'View our interns',
            ['deployment_id' => $deployment->id],
        );
    }

    public static function forOverseer(Deployment $deployment, DeploymentStatusEvent $reopen, string $monitoringPath): self
    {
        $by = $reopen->actor?->name ?? 'Someone';

        return new self(
            "{$by} reopened {$deployment->student->user->name}’s deployment: {$reopen->reason}.",
            $monitoringPath,
            'Open monitoring',
            ['deployment_id' => $deployment->id],
        );
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(string $message, string $actionPath, string $actionLabel, array $meta = [])
    {
        parent::__construct('deployment', $message, $actionPath, $actionLabel, $meta, 'GIAS: OJT record reopened');
    }
}
