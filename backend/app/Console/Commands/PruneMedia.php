<?php

namespace App\Console\Commands;

use App\Modules\Media\Services\MediaPruner;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Number;

class PruneMedia extends Command
{
    protected $signature = 'media:prune
        {--dry-run : List what would be deleted without deleting anything}
        {--grace=24 : Keep images uploaded within this many hours (a form may not be saved yet)}';

    protected $description = 'Delete uploaded images that are no longer used anywhere';

    public function handle(MediaPruner $pruner, TenantContext $context): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $result = $context->withoutTenancy(fn () => $pruner->prune((int) $this->option('grace'), $dryRun));

        foreach ($result['files'] as $file) {
            $this->line(($dryRun ? 'Would delete ' : 'Deleted ').$file);
        }
        $this->info(sprintf(
            '%d image(s) checked, %d in use, %d %s (%s)%s.',
            $result['checked'], $result['kept_in_use'], $result['deleted'],
            $dryRun ? 'unused (dry run: nothing deleted)' : 'deleted', Number::fileSize($result['freed_bytes']),
            $result['failed'] > 0 ? ", {$result['failed']} could not be deleted (see the log)" : '',
        ));

        return $result['failed'] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
