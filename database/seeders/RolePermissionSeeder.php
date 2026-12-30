<?php

namespace Database\Seeders;

use App\Services\Rbac\RbacSynchronizer;
use Illuminate\Database\Seeder;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        $result = app(RbacSynchronizer::class)->sync();

        $this->command?->info("RBAC catalog synced ({$result['created']} created, {$result['updated']} updated).");
        $this->command?->info('Administrator: full access. Sales and Accountant templates applied if empty.');
    }
}
