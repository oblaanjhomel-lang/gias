<?php

namespace App\Console\Commands;

use App\Services\CheckInService;
use Illuminate\Console\Command;

/**
 * Scheduled daily (routes/console.php). Deletes check-in photos of deployments closed (or
 * withdrawn) more than gias.check_in.photo_retention_days ago, and photo folders whose deployment
 * no longer exists. The check-in times and statuses stay.
 */
class PurgeCheckInPhotosCommand extends Command
{
    protected $signature = 'gias:purge-check-in-photos';

    protected $description = 'Delete check-in photos past the retention period after a deployment closes';

    public function handle(CheckInService $checkIns): int
    {
        $deleted = $checkIns->purgeExpiredPhotos();
        $this->info("Deleted {$deleted} check-in photo(s).");

        return self::SUCCESS;
    }
}
