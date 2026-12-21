<?php

namespace Tests\Feature\Operations;

use App\Modules\Operations\Services\BackupService;
use App\Modules\Operations\Services\Heartbeats;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BackupTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/utp-backup-test-'.bin2hex(random_bytes(4));
        config(['backup.path' => $this->dir.'/sets']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function requireTools(): void
    {
        foreach (['mysqldump', 'age', 'age-keygen', 'gzip', 'tar', 'bash'] as $tool) {
            if (! Process::run(['bash', '-c', 'command -v "$0"', $tool])->successful()) {
                $this->markTestSkipped("{$tool} is not installed.");
            }
        }
    }

    /** @return array{0: string, 1: string} [public recipient, identity file] */
    private function keyPair(): array
    {
        File::ensureDirectoryExists($this->dir, 0700);
        $identity = $this->dir.'/identity.txt';
        Process::run(['age-keygen', '-o', $identity])->throw();

        return [trim(Process::run(['age-keygen', '-y', $identity])->throw()->output()), $identity];
    }

    public function test_recipients_must_be_public_keys(): void
    {
        $this->assertTrue(BackupService::isValidRecipient('age1'.str_repeat('q', 58)));
        $this->assertTrue(BackupService::isValidRecipient('ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIOMqqnkVzrm0SdG6UOoqKLsabgH5C9okWi0dh2l9GKJl ops@example'));
        $this->assertFalse(BackupService::isValidRecipient('AGE-SECRET-KEY-1QQQQ'));
        $this->assertFalse(BackupService::isValidRecipient('age1short'));
        $this->assertFalse(BackupService::isValidRecipient("ssh-ed25519 AAAA\nrm -rf /"));
    }

    public function test_backup_is_refused_without_recipients_and_the_failure_is_recorded(): void
    {
        config(['backup.recipients' => []]);

        $this->artisan('backup:run')->expectsOutputToContain('BACKUP_AGE_RECIPIENTS')->assertFailed();

        $beat = app(Heartbeats::class)->get(Heartbeats::BACKUP);
        $this->assertTrue($beat->isFailing());
        $this->assertFileDoesNotExist($this->dir.'/sets');
    }

    public function test_a_backup_set_is_encrypted_to_the_recipient_and_restorable_with_its_key(): void
    {
        $this->requireTools();
        [$recipient, $identity] = $this->keyPair();
        $media = $this->dir.'/media';
        $private = $this->dir.'/private';
        File::ensureDirectoryExists($media.'/agencies/1');
        File::ensureDirectoryExists($private.'/agencies/1/visa');
        File::put($media.'/agencies/1/logo.png', 'logo-bytes');
        File::put($private.'/agencies/1/visa/passport.pdf', 'PASSPORT-SCAN-CONTENT');
        config([
            'backup.recipients' => [$recipient],
            'filesystems.disks.public.root' => $media,
            'filesystems.disks.local.root' => $private,
        ]);

        $this->artisan('backup:run')->expectsOutputToContain('created')->assertSuccessful();

        $sets = app(BackupService::class)->list();
        $this->assertCount(1, $sets);
        $set = $sets[0];
        $this->assertSame(['database', 'files'], array_keys($set['artifacts']));
        $this->assertGreaterThan(40, $set['database']['tables']);
        $this->assertSame(['public', 'private'], $set['artifacts']['files']['folders']);

        // Nothing readable on disk: the files are age-encrypted, the manifest holds no data.
        foreach (File::files(config('backup.path'), true) as $file) {
            $this->assertSame('0600', substr(sprintf('%o', $file->getPerms()), -4), $file->getFilename());
            $contents = File::get($file->getPathname());
            $this->assertStringNotContainsString('PASSPORT-SCAN-CONTENT', $contents);
            $this->assertStringNotContainsString('CREATE TABLE', $contents);
        }
        $this->assertStringStartsWith('age-encryption.org/v1', File::get(config('backup.path').'/'.$set['artifacts']['database']['file']));

        // The private key decrypts the dump.
        $sql = Process::env(['IN' => config('backup.path').'/'.$set['artifacts']['database']['file'], 'ID' => $identity])
            ->run(['bash', '-o', 'pipefail', '-c', 'age -d -i "$ID" "$IN" | gunzip'])->throw()->output();
        $this->assertStringContainsString('CREATE TABLE `bookings`', $sql);
        $this->assertStringContainsString('CREATE TABLE `system_heartbeats`', $sql);

        // Files restore into an empty directory only.
        $restored = $this->dir.'/restored';
        $this->assertSame(['private', 'public'], app(BackupService::class)->restoreFiles($set, $identity, $restored));
        $this->assertSame('PASSPORT-SCAN-CONTENT', File::get($restored.'/private/agencies/1/visa/passport.pdf'));
        $this->artisan('backup:restore', ['--identity' => $identity, '--files-to' => $restored])->expectsOutputToContain('not empty')->assertFailed();

        // The live database is never overwritten by accident.
        $this->artisan('backup:restore', ['--identity' => $identity, '--database' => config('database.connections.mysql.database')])
            ->expectsOutputToContain('live database')->assertFailed();

        $beat = app(Heartbeats::class)->get(Heartbeats::BACKUP);
        $this->assertNotNull($beat->last_succeeded_at);
        $this->assertSame($set['name'], $beat->details['name']);
    }

    public function test_a_damaged_backup_is_detected_before_restoring(): void
    {
        $this->requireTools();
        [$recipient, $identity] = $this->keyPair();
        config(['backup.recipients' => [$recipient], 'backup.include_files' => false]);
        $set = app(BackupService::class)->run();

        $this->artisan('backup:restore', ['--verify-only' => true])->expectsOutputToContain('checksums match')->assertSuccessful();

        $file = config('backup.path').'/'.$set['artifacts']['database']['file'];
        $bytes = File::get($file);
        $bytes[200] = $bytes[200] === 'x' ? 'y' : 'x';
        File::put($file, $bytes);

        $this->artisan('backup:restore', ['--verify-only' => true])->expectsOutputToContain('Checksum mismatch')->assertFailed();
        $this->artisan('backup:restore', ['--identity' => $identity, '--database' => 'utp_restore'])->expectsOutputToContain('Checksum mismatch')->assertFailed();
    }

    public function test_sets_are_copied_off_site_with_the_manifest(): void
    {
        $this->requireTools();
        [$recipient] = $this->keyPair();
        config(['backup.recipients' => [$recipient], 'backup.include_files' => false, 'backup.offsite_disk' => 'offsite', 'filesystems.disks.offsite' => ['driver' => 'local', 'root' => $this->dir.'/offsite']]);
        Storage::fake('offsite');

        $set = app(BackupService::class)->run();

        $this->assertTrue($set['offsite']);
        Storage::disk('offsite')->assertExists($set['artifacts']['database']['file']);
        Storage::disk('offsite')->assertExists($set['name'].'.manifest.json');
    }

    public function test_old_sets_are_pruned_but_the_newest_are_kept(): void
    {
        config(['backup.retention_days' => 14, 'backup.keep_min' => 2]);
        $dir = config('backup.path');
        File::ensureDirectoryExists($dir);
        foreach ([40, 30, 20, 3] as $i => $daysAgo) {
            $name = 'utp-'.now('UTC')->subDays($daysAgo)->format('Ymd-His');
            File::put("{$dir}/{$name}.database.sql.gz.age", 'x');
            File::put("{$dir}/{$name}.manifest.json", json_encode(['name' => $name, 'created_at' => now()->subDays($daysAgo)->toIso8601String(), 'artifacts' => [], 'database' => []]));
        }

        $deleted = app(BackupService::class)->prune();

        $this->assertCount(2, $deleted);
        $this->assertCount(2, app(BackupService::class)->list());
        // Kept: the newest two (3 and 20 days old), although 20 days is past retention.
        $this->assertSame(now('UTC')->subDays(3)->format('Ymd'), substr(app(BackupService::class)->list()[0]['name'], 4, 8));
        $this->assertCount(4, File::files($dir));
    }
}
