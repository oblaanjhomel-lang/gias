<?php

namespace App\Events;

use App\Models\Deployment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A completed deployment closed automatically (DeploymentClosureService). Dispatched after commit.
 */
class DeploymentClosed implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly Deployment $deployment) {}
}
