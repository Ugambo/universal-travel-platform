<?php

namespace App\Modules\Operations\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Encrypted backup sets: a MySQL dump and (optionally) an archive of the files
 * on local disks, each encrypted with age to public keys only, plus a plain
 * manifest describing the set. The private keys never need to be on the
 * server, so a stolen backup (or a compromised server) does not expose the
 * passports, customer documents and credentials inside it.
 *
 * A set is complete when its manifest exists: the manifest is written last.
 *
 *   utp-20261221-013000.database.sql.gz.age
 *   utp-20261221-013000.files.tar.gz.age
 *   utp-20261221-013000.manifest.json
 */
class BackupService
{
    public const PREFIX = 'utp-';

    private const NAME_PATTERN = '/^utp-\d{8}-\d{6}$/';

    public function __construct(private readonly Heartbeats $heartbeats) {}

    /** @return list<string> problems that prevent a backup, empty when ready */
    public function configurationProblems(): array
    {
        $problems = [];
        $recipients = config('backup.recipients', []);

        if ($recipients === []) {
            $problems[] = 'No backup recipients: set BACKUP_AGE_RECIPIENTS to at least one age or SSH public key.';
        }
        foreach ($recipients as $recipient) {
            if (! self::isValidRecipient($recipient)) {
                $problems[] = 'Not an age or SSH public key: '.mb_substr($recipient, 0, 24).'…';
            }
        }
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            $problems[] = 'Backups support MySQL only (the database connection is '.DB::connection()->getDriverName().').';
        }
        $offsite = config('backup.offsite_disk');
        if ($offsite !== null && config("filesystems.disks.{$offsite}") === null) {
            $problems[] = "BACKUP_OFFSITE_DISK names an unknown disk: {$offsite}.";
        }

        return $problems;
    }

    public static function isValidRecipient(string $recipient): bool
    {
        return (bool) preg_match('/^age1[02-9ac-hj-np-z]{58}$/', $recipient)
            || (bool) preg_match('#^(ssh-ed25519|ssh-rsa) [A-Za-z0-9+/]+={0,3}( [^\r\n,]*)?$#', $recipient);
    }

    /**
     * Creates a backup set, copies it off-site when configured and prunes old
     * local sets. Records the outcome as the "backup" heartbeat.
     *
     * @return array<string, mixed> the manifest
     */
    public function run(bool $includeFiles = true): array
    {
        $this->heartbeats->started(Heartbeats::BACKUP);
        $started = microtime(true);

        try {
            if ($problems = $this->configurationProblems()) {
                throw new RuntimeException(implode(' ', $problems));
            }

            $manifest = $this->create($includeFiles && config('backup.include_files'));
            $manifest['offsite'] = $this->copyOffsite($manifest);
            $manifest['pruned'] = $this->prune();
            $manifest['duration_seconds'] = round(microtime(true) - $started, 1);

            $this->heartbeats->succeeded(Heartbeats::BACKUP, [
                'name' => $manifest['name'],
                'bytes' => array_sum(array_column($manifest['artifacts'], 'bytes')),
                'offsite' => $manifest['offsite'],
                'duration_seconds' => $manifest['duration_seconds'],
            ]);

            return $manifest;
        } catch (\Throwable $e) {
            $this->heartbeats->failed(Heartbeats::BACKUP, $e->getMessage());

            throw $e;
        }
    }

    /** @return array<string, mixed> */
    private function create(bool $includeFiles): array
    {
        $dir = $this->directory();
        $name = self::PREFIX.now('UTC')->format('Ymd-His');
        if (File::exists("{$dir}/{$name}.manifest.json")) {
            throw new RuntimeException("A backup named {$name} already exists.");
        }

        $recipientsFile = $this->secretFile($dir, implode("\n", config('backup.recipients'))."\n");
        $artifacts = [];

        try {
            $artifacts['database'] = $this->dumpDatabase($dir, $name, $recipientsFile);
            if ($includeFiles && ($roots = $this->fileRoots()) !== []) {
                $artifacts['files'] = $this->archiveFiles($dir, $name, $recipientsFile, $roots);
            }
        } catch (\Throwable $e) {
            foreach (glob("{$dir}/{$name}.*") ?: [] as $partial) {
                @unlink($partial);
            }

            throw $e;
        } finally {
            @unlink($recipientsFile);
        }

        $connection = DB::connection();
        $manifest = [
            'name' => $name,
            'format' => 1,
            'created_at' => now('UTC')->toIso8601String(),
            'app_env' => config('app.env'),
            'database' => [
                'name' => $connection->getDatabaseName(),
                'server_version' => (string) $connection->selectOne('select version() as v')->v,
                'tables' => $this->tableCount($connection->getName()),
                'migrations' => (int) $connection->table('migrations')->count(),
            ],
            'encryption' => 'age',
            'recipients' => array_map(fn (string $r) => mb_substr($r, 0, 16).'…', config('backup.recipients')),
            'artifacts' => $artifacts,
        ];

        File::put("{$dir}/{$name}.manifest.json", json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n");
        @chmod("{$dir}/{$name}.manifest.json", 0600);

        return $manifest;
    }

    /** @return array{file: string, bytes: int, sha256: string} */
    private function dumpDatabase(string $dir, string $name, string $recipientsFile): array
    {
        $file = "{$name}.database.sql.gz.age";
        $credentials = $this->secretFile($dir, $this->mysqlOptionFile());

        try {
            // --single-transaction: consistent snapshot of InnoDB tables without locking them.
            $script = 'mysqldump --defaults-extra-file="$UTP_CNF" --single-transaction --quick --triggers --hex-blob '
                .'--no-tablespaces --set-gtid-purged=OFF --default-character-set=utf8mb4 -- "$UTP_DB" '
                .'| gzip -6 | age -R "$UTP_RECIPIENTS" -o "$UTP_OUT"';

            $this->runPipeline($script, [
                'UTP_CNF' => $credentials,
                'UTP_DB' => DB::connection()->getDatabaseName(),
                'UTP_RECIPIENTS' => $recipientsFile,
                'UTP_OUT' => "{$dir}/{$file}.partial",
            ], 'Database dump');
        } finally {
            @unlink($credentials);
        }

        return $this->finish($dir, $file);
    }

    /**
     * @param  array<string, string>  $roots  archive folder name => local directory
     * @return array{file: string, bytes: int, sha256: string, folders: list<string>}
     */
    private function archiveFiles(string $dir, string $name, string $recipientsFile, array $roots): array
    {
        $file = "{$name}.files.tar.gz.age";
        // Stage symlinks so the archive holds "public/…" and "private/…" whatever the
        // directories are called on this server; tar -h archives what they point to.
        $stage = "{$dir}/.stage-{$name}";
        File::ensureDirectoryExists($stage, 0700);

        try {
            foreach ($roots as $folder => $root) {
                symlink($root, "{$stage}/{$folder}");
            }
            $this->runPipeline('tar -C "$UTP_STAGE" -czhf - "$@" | age -R "$UTP_RECIPIENTS" -o "$UTP_OUT"', [
                'UTP_STAGE' => $stage,
                'UTP_RECIPIENTS' => $recipientsFile,
                'UTP_OUT' => "{$dir}/{$file}.partial",
            ], 'File archive', array_keys($roots));
        } finally {
            File::deleteDirectory($stage);
        }

        return $this->finish($dir, $file) + ['folders' => array_keys($roots)];
    }

    /**
     * Local directories of the disks holding uploads: the media disk and the
     * private document disk. Disks on object storage are not archived here
     * (use the provider's versioning and replication).
     *
     * @return array<string, string>
     */
    public function fileRoots(): array
    {
        $roots = [];
        foreach (['public' => config('platform.media_disk'), 'private' => config('platform.uploads.document_disk')] as $folder => $disk) {
            $config = config("filesystems.disks.{$disk}");
            if (($config['driver'] ?? null) === 'local' && is_dir($config['root'])) {
                $roots[$folder] = realpath($config['root']);
            }
        }

        return array_unique($roots);
    }

    /** @return array{file: string, bytes: int, sha256: string} */
    private function finish(string $dir, string $file): array
    {
        rename("{$dir}/{$file}.partial", "{$dir}/{$file}");
        @chmod("{$dir}/{$file}", 0600);

        return ['file' => $file, 'bytes' => filesize("{$dir}/{$file}"), 'sha256' => hash_file('sha256', "{$dir}/{$file}")];
    }

    /** @return bool whether the set was copied */
    private function copyOffsite(array $manifest): bool
    {
        $disk = config('backup.offsite_disk');
        if ($disk === null) {
            return false;
        }

        $dir = $this->directory();
        $files = array_merge(array_column($manifest['artifacts'], 'file'), ["{$manifest['name']}.manifest.json"]);
        foreach ($files as $file) { // manifest last: its presence marks a complete copy
            $stream = fopen("{$dir}/{$file}", 'rb');
            try {
                if (! Storage::disk($disk)->writeStream($file, $stream)) {
                    throw new RuntimeException("Could not copy {$file} to the off-site disk.");
                }
            } finally {
                if (is_resource($stream)) {
                    fclose($stream);
                }
            }
        }

        return true;
    }

    /**
     * Deletes local sets older than the retention period, always keeping the
     * newest keep_min complete sets, and leftovers of interrupted runs.
     *
     * @return list<string> names of the deleted sets
     */
    public function prune(): array
    {
        $dir = $this->directory();
        $cutoff = now()->subDays(max(1, (int) config('backup.retention_days')));
        $sets = $this->list();
        $deleted = [];

        foreach (array_slice($sets, max(1, (int) config('backup.keep_min'))) as $set) {
            if (Carbon::parse($set['created_at'])->lessThan($cutoff)) {
                foreach (glob("{$dir}/{$set['name']}.*") ?: [] as $file) {
                    @unlink($file);
                }
                $deleted[] = $set['name'];
            }
        }
        foreach (glob("{$dir}/*.partial") ?: [] as $partial) {
            if (filemtime($partial) < now()->subDay()->getTimestamp()) {
                @unlink($partial);
            }
        }

        return $deleted;
    }

    /**
     * Complete local sets, newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function list(): array
    {
        $dir = config('backup.path');
        $sets = [];
        foreach (is_dir($dir) ? (glob("{$dir}/".self::PREFIX.'*.manifest.json') ?: []) : [] as $path) {
            $manifest = json_decode((string) file_get_contents($path), true);
            if (is_array($manifest) && preg_match(self::NAME_PATTERN, (string) ($manifest['name'] ?? ''))) {
                $sets[] = $manifest;
            }
        }
        usort($sets, fn ($a, $b) => strcmp($b['name'], $a['name']));

        return $sets;
    }

    /** @return array<string, mixed> */
    public function find(string $name): array
    {
        $sets = $this->list();
        $set = $name === 'latest' ? ($sets[0] ?? null) : collect($sets)->firstWhere('name', $name);
        if ($set === null) {
            throw new RuntimeException($name === 'latest' ? 'There are no backups in '.config('backup.path').'.' : "Backup {$name} not found in ".config('backup.path').'.');
        }

        return $set;
    }

    /** Checks every artifact of a set against the checksums in its manifest. */
    public function verifyChecksums(array $manifest): void
    {
        $dir = config('backup.path');
        foreach ($manifest['artifacts'] as $artifact) {
            $path = "{$dir}/{$artifact['file']}";
            if (! is_file($path)) {
                throw new RuntimeException("Missing {$artifact['file']}.");
            }
            if (! hash_equals($artifact['sha256'], hash_file('sha256', $path))) {
                throw new RuntimeException("Checksum mismatch for {$artifact['file']}: the file is damaged or was changed.");
            }
        }
    }

    /**
     * Restores the database of a set into $database (which must exist and be
     * empty unless $replace), then checks that its tables and migrations match
     * the manifest.
     *
     * @return array{tables: int, migrations: int, expected_tables: int, expected_migrations: int}
     */
    public function restoreDatabase(array $manifest, string $identityFile, string $database, bool $replace = false): array
    {
        $this->verifyChecksums($manifest);
        $this->assertReadableIdentity($identityFile);
        if (! preg_match('/^[A-Za-z0-9_]{1,64}$/', $database)) {
            throw new RuntimeException('The target database name may only contain letters, digits and underscores.');
        }

        $connection = $this->connectionFor($database);
        try {
            $existing = $this->tableCount($connection);
        } catch (\Throwable $e) {
            throw new RuntimeException("Cannot use database {$database}: create it first and grant the application user access to it. ({$e->getMessage()})");
        }
        if ($existing > 0 && ! $replace) {
            throw new RuntimeException("Database {$database} already has {$existing} tables. Restore into an empty database, or pass --replace to overwrite it.");
        }

        $dir = config('backup.path');
        $credentials = $this->secretFile($dir, $this->mysqlOptionFile());
        try {
            $this->runPipeline('age -d -i "$UTP_IDENTITY" "$UTP_IN" | gunzip | mysql --defaults-extra-file="$UTP_CNF" --default-character-set=utf8mb4 -- "$UTP_DB"', [
                'UTP_IDENTITY' => $identityFile,
                'UTP_IN' => "{$dir}/{$manifest['artifacts']['database']['file']}",
                'UTP_CNF' => $credentials,
                'UTP_DB' => $database,
            ], 'Database restore');
        } finally {
            @unlink($credentials);
        }

        DB::purge($connection);

        return [
            'tables' => $this->tableCount($connection),
            'migrations' => (int) DB::connection($connection)->table('migrations')->count(),
            'expected_tables' => (int) $manifest['database']['tables'],
            'expected_migrations' => (int) $manifest['database']['migrations'],
        ];
    }

    /** Extracts the file archive of a set into an empty directory; returns the folder names. */
    public function restoreFiles(array $manifest, string $identityFile, string $target): array
    {
        if (! isset($manifest['artifacts']['files'])) {
            throw new RuntimeException('This backup has no file archive.');
        }
        $this->verifyChecksums($manifest);
        $this->assertReadableIdentity($identityFile);
        File::ensureDirectoryExists($target, 0700);
        if (count(File::files($target, true)) + count(File::directories($target)) > 0) {
            throw new RuntimeException("{$target} is not empty. Extract into an empty directory, then move the folders into place.");
        }

        $this->runPipeline('age -d -i "$UTP_IDENTITY" "$UTP_IN" | tar -xzf - --no-same-owner -C "$UTP_TARGET"', [
            'UTP_IDENTITY' => $identityFile,
            'UTP_IN' => config('backup.path')."/{$manifest['artifacts']['files']['file']}",
            'UTP_TARGET' => $target,
        ], 'File restore');

        return array_values(array_map('basename', File::directories($target)));
    }

    private function assertReadableIdentity(string $identityFile): void
    {
        if (! is_file($identityFile) || ! is_readable($identityFile)) {
            throw new RuntimeException("Cannot read the identity (private key) file {$identityFile}.");
        }
    }

    /** A connection to another database on the same server with the same credentials. */
    private function connectionFor(string $database): string
    {
        $name = 'backup_restore_target';
        config(["database.connections.{$name}" => array_merge(config('database.connections.'.config('database.default')), ['database' => $database])]);
        DB::purge($name);

        return $name;
    }

    private function tableCount(string $connection): int
    {
        $db = DB::connection($connection);

        return (int) $db->selectOne("select count(*) as c from information_schema.tables where table_schema = ? and table_type = 'BASE TABLE'", [$db->getDatabaseName()])->c;
    }

    /**
     * MySQL client option file with the connection's credentials, so the
     * password never appears on a command line (visible in the process list).
     */
    private function mysqlOptionFile(): string
    {
        $c = config('database.connections.'.config('database.default'));
        $quote = fn ($v) => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], (string) $v).'"';
        $lines = ['[client]', 'user='.$quote($c['username'] ?? ''), 'password='.$quote($c['password'] ?? '')];
        if (! empty($c['unix_socket'])) {
            $lines[] = 'socket='.$quote($c['unix_socket']);
        } else {
            $lines[] = 'host='.$quote($c['host'] ?? '127.0.0.1');
            $lines[] = 'port='.(int) ($c['port'] ?? 3306);
        }

        return implode("\n", $lines)."\n";
    }

    private function secretFile(string $dir, string $contents): string
    {
        $path = tempnam($dir, '.secret-');
        chmod($path, 0600);
        file_put_contents($path, $contents);

        return $path;
    }

    private function directory(): string
    {
        $dir = config('backup.path');
        File::ensureDirectoryExists($dir, 0700);
        if (! is_writable($dir)) {
            throw new RuntimeException("The backup directory {$dir} is not writable.");
        }

        return $dir;
    }

    /**
     * Runs a shell pipeline with pipefail, so a failure of any stage (not
     * just the last) fails the step. Values are passed as environment
     * variables and positional arguments, never interpolated into the script.
     */
    private function runPipeline(string $script, array $env, string $step, array $args = []): void
    {
        $result = Process::env($env)
            ->timeout((int) config('backup.timeout'))
            ->run(array_merge(['bash', '-o', 'pipefail', '-c', $script, 'backup'], $args));

        if ($result->failed()) {
            $error = trim($result->errorOutput()) ?: trim($result->output()) ?: 'exit code '.$result->exitCode();
            throw new RuntimeException("{$step} failed: ".mb_substr($error, 0, 400));
        }
    }
}
