<?php

namespace App\Listeners;

use App\Events\DeploymentClosed;
use App\Notifications\DeploymentClosedNotice;
use App\Services\RecipientService;

/**
 * The student, the program's coordinator and the hosting partner (as everywhere in Module 8,
 * never the person whose action closed it).
 */
class SendDeploymentClosedNotifications
{
    use SendsNotifications;

    public function __construct(private readonly RecipientService $recipients) {}

    public function handle(DeploymentClosed $event): void
    {
        $deployment = $event->deployment->loadMissing(['student.user', 'industryPartner.user']);
        $coordinator = $this->recipients->programCoordinator($deployment->student->user->program_id);

        $this->send([$deployment->student->user], DeploymentClosedNotice::forStudent($deployment));
        $this->send([$coordinator], DeploymentClosedNotice::forCoordinator($deployment));
        $this->send([$deployment->industryPartner->user], DeploymentClosedNotice::forPartner($deployment));
    }
}
