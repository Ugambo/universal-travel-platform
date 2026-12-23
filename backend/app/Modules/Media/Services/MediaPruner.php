<?php

namespace App\Modules\Media\Services;

use App\Modules\Media\Models\Media;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes uploaded images that nothing uses any more (replaced logos, removed
 * gallery pictures, images uploaded into a form that was never saved), so
 * agencies' storage use reflects what they actually show.
 *
 * Images are referenced by URL in many places (package and hotel images,
 * galleries, branding and page content in JSON). Rather than tracking each
 * place, every text and JSON column of every table is searched for the
 * image's file name, which is a random UUID and so cannot match by accident.
 * This also works when JSON escapes slashes. An image is deleted only when
 * no row anywhere mentions it and it is older than the grace period.
 * Audit-log entries do not count as use. If any table cannot be searched,
 * nothing is deleted.
 */
class MediaPruner
{
    /** Only plain public images; documents and anything private are never touched. */
    public const COLLECTIONS = ['catalogue', 'branding', 'platform-branding'];

    /** Tables whose contents never make an image "in use". */
    private const IGNORED_TABLES = ['media', 'audit_logs', 'sessions', 'cache', 'cache_locks', 'jobs', 'job_batches', 'failed_jobs', 'migrations', 'personal_access_tokens', 'user_password_resets', 'system_heartbeats'];

    private const TEXT_TYPES = ['char', 'varchar', 'tinytext', 'text', 'mediumtext', 'longtext', 'json'];

    /** "<uuid>.<ext>": the file names MediaService gives uploads. */
    private const FILE_NAME = '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.[a-z0-9]{2,5}/i';

    /**
     * @return array{checked: int, deleted: int, freed_bytes: int, kept_in_use: int, failed: int, files: list<string>}
     */
    public function prune(int $graceHours = 24, bool $dryRun = false): array
    {
        $candidates = Media::query()
            ->whereIn('collection', self::COLLECTIONS)
            ->where('created_at', '<', now()->subHours(max(1, $graceHours)))
            ->orderBy('id')
            ->get();
        $result = ['checked' => $candidates->count(), 'deleted' => 0, 'freed_bytes' => 0, 'kept_in_use' => 0, 'failed' => 0, 'files' => []];
        if ($candidates->isEmpty()) {
            return $result;
        }

        $inUse = $this->referencedFileNames();

        foreach ($candidates as $media) {
            $name = strtolower(basename((string) $media->path));
            if (isset($inUse[$name])) {
                $result['kept_in_use']++;

                continue;
            }
            $result['files'][] = (string) $media->path;
            if ($dryRun) {
                $result['deleted']++;
                $result['freed_bytes'] += (int) $media->size_bytes;

                continue;
            }
            $disk = Storage::disk((string) $media->disk);
            if ($disk->exists((string) $media->path) && ! $disk->delete((string) $media->path)) {
                $result['failed']++;
                Log::warning('Unused image could not be deleted', ['media_id' => $media->id, 'path' => $media->path]);

                continue;
            }
            $media->delete();
            $result['deleted']++;
            $result['freed_bytes'] += (int) $media->size_bytes;
        }

        if (! $dryRun && $result['deleted'] > 0) {
            Log::info('Unused images deleted', ['count' => $result['deleted'], 'freed_bytes' => $result['freed_bytes']]);
        }

        return $result;
    }

    /**
     * Every upload file name mentioned anywhere in the database (lower case, as keys).
     *
     * @return array<string, true>
     */
    public function referencedFileNames(): array
    {
        $database = DB::connection()->getDatabaseName();
        $found = [];

        foreach (Schema::getTables() as $table) {
            $name = (string) $table['name'];
            if (($table['schema'] ?? $database) !== $database || in_array($name, self::IGNORED_TABLES, true)) {
                continue;
            }
            $columns = array_values(array_filter(
                Schema::getColumns($name),
                fn (array $c) => in_array(strtolower((string) $c['type_name']), self::TEXT_TYPES, true),
            ));
            if ($columns === []) {
                continue;
            }
            foreach ($columns as $column) {
                $col = (string) $column['name'];
                // "_" matches any character: rows holding anything shaped like a UUID.
                $rows = DB::table($name)->where($col, 'like', '%________-____-____-____-____________%')->select($col)->cursor();
                foreach ($rows as $row) {
                    if (preg_match_all(self::FILE_NAME, (string) $row->{$col}, $m)) {
                        foreach ($m[0] as $file) {
                            $found[strtolower($file)] = true;
                        }
                    }
                }
            }
        }

        return $found;
    }
}
