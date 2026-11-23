<?php

namespace App\Events;

use App\Models\Deployment;
use App\Models\DeploymentStatusEvent;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A coordinator / admin reopened a closed deployment for corrections (Revision R3). After commit.
 */
class DeploymentReopened implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public readonly Deployment $deployment,
        public readonly DeploymentStatusEvent $event,
    ) {}
}
