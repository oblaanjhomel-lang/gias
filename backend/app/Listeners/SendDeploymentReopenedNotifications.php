<?php

namespace App\Listeners;

use App\Events\DeploymentReopened;
use App\Notifications\DeploymentReopenedNotice;
use App\Services\RecipientService;

/**
 * The student, the hosting partner and every active admin (oversight); never the actor.
 */
class SendDeploymentReopenedNotifications
{
    use SendsNotifications;

    public function __construct(private readonly RecipientService $recipients) {}

    public function handle(DeploymentReopened $event): void
    {
        $deployment = $event->deployment->loadMissing(['student.user', 'industryPartner.user']);
        $reopen = $event->event->loadMissing('actor');

        $this->send([$deployment->student->user], DeploymentReopenedNotice::forStudent($deployment));
        $this->send([$deployment->industryPartner->user], DeploymentReopenedNotice::forPartner($deployment, $reopen));
        $this->send($this->recipients->activeAdmins(), DeploymentReopenedNotice::forAdmin($deployment, $reopen));
    }
}
