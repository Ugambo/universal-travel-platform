<?php

namespace App\Console\Commands;

use App\Modules\Identity\Services\PermissionRegistrar;
use Illuminate\Console\Command;

class SyncPermissions extends Command
{
    protected $signature = 'permissions:sync';

    protected $description = 'Write the permission catalogue and system roles to the database (run on every deploy).';

    public function handle(PermissionRegistrar $registrar): int
    {
        $registrar->sync();
        $this->info('Permissions and system roles synchronised.');

        return self::SUCCESS;
    }
}
