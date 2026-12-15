<?php

namespace App\Events;

use App\Models\DtrEntry;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * The hosting partner flagged a day of an intern's DTR with a note (also when they edit the note).
 * Dispatched after the database transaction commits.
 */
class DtrDayFlagged implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly DtrEntry $entry) {}
}
