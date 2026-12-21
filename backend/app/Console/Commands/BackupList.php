<?php

namespace App\Console\Commands;

use App\Modules\Operations\Services\BackupService;
use Illuminate\Console\Command;

class BackupList extends Command
{
    protected $signature = 'backup:list';

    protected $description = 'List the local backup sets, newest first';

    public function handle(BackupService $backups): int
    {
        $sets = $backups->list();
        if ($sets === []) {
            $this->warn('No backups in '.config('backup.path').'.');

            return self::SUCCESS;
        }

        $this->table(['Name', 'Created (UTC)', 'Contents', 'Size', 'Tables', 'Migrations'], array_map(fn (array $s) => [
            $s['name'],
            $s['created_at'],
            implode(', ', array_keys($s['artifacts'])),
            number_format(array_sum(array_column($s['artifacts'], 'bytes')) / 1048576, 2).' MB',
            $s['database']['tables'],
            $s['database']['migrations'],
        ], $sets));

        return self::SUCCESS;
    }
}
