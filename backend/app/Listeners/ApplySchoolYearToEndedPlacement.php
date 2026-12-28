<?php

namespace App\Listeners;

use App\Events\DeploymentClosed;
use App\Events\DeploymentReopened;
use App\Events\PlacementWithdrawn;
use App\Services\SchoolYearService;

/**
 * Students kept from an earlier school year only for an active placement are archived once it
 * ends (closed or withdrawn), and can sign in again if a closed one is reopened.
 */
class ApplySchoolYearToEndedPlacement
{
    public function __construct(private readonly SchoolYearService $schoolYears) {}

    public function handleClosed(DeploymentClosed $event): void
    {
        $this->schoolYears->archiveIfCarriedOver($event->deployment);
    }

    public function handleWithdrawn(PlacementWithdrawn $event): void
    {
        $this->schoolYears->archiveIfCarriedOver($event->deployment);
    }

    public function handleReopened(DeploymentReopened $event): void
    {
        $this->schoolYears->restoreIfReopened($event->deployment);
    }
}
