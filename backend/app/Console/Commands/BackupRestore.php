<?php

namespace App\Console\Commands;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Operations\Services\BackupService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Restores a backup set. By design it never restores into the live database
 * unless told to with --replace, and never overwrites the live upload
 * folders: files are extracted into an empty directory for the operator to
 * move into place.
 */
class BackupRestore extends Command
{
    protected $signature = 'backup:restore
        {name=latest : Backup name (see backup:list) or "latest"}
        {--identity= : age identity (private key) file that can decrypt the backup}
        {--database= : Empty database to restore into, e.g. utp_restore (must exist)}
        {--files-to= : Empty directory to extract the uploaded files into}
        {--replace : Allow restoring into a database that already has tables}
        {--verify-only : Only check the checksums of the set}';

    protected $description = 'Verify or restore an encrypted backup set';

    public function handle(BackupService $backups): int
    {
        try {
            $manifest = $backups->find((string) $this->argument('name'));
            $backups->verifyChecksums($manifest);
            $this->info("{$manifest['name']}: checksums match.");
            if ($this->option('verify-only')) {
                return self::SUCCESS;
            }

            $identity = (string) $this->option('identity');
            $database = $this->option('database');
            $filesTo = $this->option('files-to');
            if ($identity === '' || ($database === null && $filesTo === null)) {
                $this->error('Pass --identity and at least one of --database or --files-to.');

                return self::FAILURE;
            }

            if ($database !== null) {
                $live = DB::connection()->getDatabaseName();
                if ($database === $live) {
                    if (! $this->option('replace')) {
                        $this->error("{$database} is the live database. Restore into another database, or pass --replace after stopping the app, queue and scheduler.");

                        return self::FAILURE;
                    }
                    if (! $this->confirm("Overwrite the LIVE database {$database} with {$manifest['name']}?")) {
                        return self::FAILURE;
                    }
                }

                $result = $backups->restoreDatabase($manifest, $identity, $database, (bool) $this->option('replace'));
                $matches = $result['tables'] === $result['expected_tables'] && $result['migrations'] === $result['expected_migrations'];
                $this->line(sprintf('Database %s: %d tables (backup had %d), %d migrations (backup had %d).',
                    $database, $result['tables'], $result['expected_tables'], $result['migrations'], $result['expected_migrations']));
                if (! $matches) {
                    $this->error('The restored database does not match the backup manifest.');

                    return self::FAILURE;
                }
                $this->info('Database restored and checked.');
                app(AuditLogger::class)->log('backup.restored', null, [], [], ['backup' => $manifest['name'], 'database' => $database]);
            }

            if ($filesTo !== null) {
                $folders = $backups->restoreFiles($manifest, $identity, (string) $filesTo);
                $this->info('Files extracted to '.$filesTo.': '.implode(', ', $folders).'.');
            }
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
