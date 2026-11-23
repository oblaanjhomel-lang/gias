<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One close or reopen of a deployment (Revisions R2/R3); a deployment can have many.
 * `closed` events come from DeploymentClosureService::check() (automatic) or closeNow();
 * `reopened` events from reopen(), always with a reason.
 */
#[Fillable(['deployment_id', 'type', 'occurred_at', 'trigger', 'reason', 'actor_id', 'snapshot'])]
class DeploymentStatusEvent extends Model
{
    public const CLOSED = 'closed';

    public const REOPENED = 'reopened';

    public const TRIGGERS = [
        'report_signed', 'report_returned', 'evaluation_reviewed', 'deployment_completed', 'manual_close', 'reopen',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'datetime',
            'snapshot' => 'array',
        ];
    }

    /**
     * @return BelongsTo<Deployment, $this>
     */
    public function deployment(): BelongsTo
    {
        return $this->belongsTo(Deployment::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
