<?php

namespace App\Console\Commands;

use App\Services\AttemptService;
use Illuminate\Console\Command;

/**
 * Scheduled every 5 minutes (routes/console.php). Finalizes timed skills attempts whose
 * time ran out, with the answers saved so far (auto_submitted = true).
 */
class CloseExpiredAttemptsCommand extends Command
{
    protected $signature = 'gias:close-expired-attempts';

    protected $description = 'Auto-submit assessment attempts whose time limit has passed';

    public function handle(AttemptService $attempts): int
    {
        $closed = $attempts->closeExpired();
        $this->info("Closed {$closed} expired attempt(s).");

        return self::SUCCESS;
    }
}
