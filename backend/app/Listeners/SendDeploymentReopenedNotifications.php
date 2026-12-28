<?php

namespace App\Listeners;

use App\Events\DeploymentReopened;
use App\Models\User;
use App\Notifications\DeploymentReopenedNotice;
use App\Services\RecipientService;

/**
 * The student, the hosting partner and the program's overseers (active admins and the institute's dean); never the actor.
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
        $this->send(
            $this->recipients->programOverseers($deployment->student->user->program_id),
            fn (User $overseer) => DeploymentReopenedNotice::forOverseer($deployment, $reopen, $this->recipients->reviewPath($overseer, 'monitoring')),
        );
    }
}
