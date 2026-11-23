<?php

namespace App\Console\Commands;

use App\Services\AssistantService;
use Illuminate\Console\Command;

/**
 * Scheduled daily (routes/console.php). Deletes GIAS Assistant conversations (with their
 * messages and tool calls) not updated for gias.assistant.retention_days.
 */
class PruneAssistantCommand extends Command
{
    protected $signature = 'gias:prune-assistant';

    protected $description = 'Delete GIAS Assistant conversations older than the retention period';

    public function handle(AssistantService $assistant): int
    {
        $deleted = $assistant->prune();
        $this->info("Deleted {$deleted} assistant conversation(s).");

        return self::SUCCESS;
    }
}
