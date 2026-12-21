<?php

namespace App\Console\Commands;

use App\Modules\Operations\Services\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/** Creates an encrypted backup set (scheduled daily; see docs/backup-restore.md). */
class BackupRun extends Command
{
    protected $signature = 'backup:run {--database-only : Skip the archive of uploaded files}';

    protected $description = 'Create an encrypted backup of the database and uploaded files';

    public function handle(BackupService $backups): int
    {
        $lock = Cache::lock('backup:run', (int) config('backup.timeout') * 2 + 60);
        if (! $lock->get()) {
            $this->error('Another backup is running.');

            return self::FAILURE;
        }

        try {
            $manifest = $backups->run(! $this->option('database-only'));
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        } finally {
            $lock->release();
        }

        $this->info("Backup {$manifest['name']} created in ".config('backup.path').'.');
        foreach ($manifest['artifacts'] as $kind => $artifact) {
            $this->line(sprintf('  %-8s %s (%s)', $kind, $artifact['file'], number_format($artifact['bytes'] / 1024, 1).' KB'));
        }
        $this->line('  Off-site copy: '.($manifest['offsite'] ? 'yes ('.config('backup.offsite_disk').')' : 'not configured'));
        if ($manifest['pruned'] !== []) {
            $this->line('  Deleted old sets: '.implode(', ', $manifest['pruned']));
        }

        return self::SUCCESS;
    }
}
