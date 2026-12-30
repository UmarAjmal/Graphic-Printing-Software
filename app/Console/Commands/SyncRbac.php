<?php

namespace App\Console\Commands;

use App\Services\Rbac\RbacSynchronizer;
use Illuminate\Console\Command;

class SyncRbac extends Command
{
    protected $signature = 'rbac:sync';

    protected $description = 'Upsert the enterprise permission catalog and default system roles';

    public function handle(RbacSynchronizer $synchronizer): int
    {
        $result = $synchronizer->sync();
        $this->info("RBAC synced. Created {$result['created']} permissions, updated {$result['updated']}.");

        return self::SUCCESS;
    }
}
