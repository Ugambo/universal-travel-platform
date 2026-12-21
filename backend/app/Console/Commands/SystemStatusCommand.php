<?php

namespace App\Console\Commands;

use App\Modules\Operations\Services\SystemStatus;
use Illuminate\Console\Command;

/** Prints the system status; exits 1 when a check is critical (usable from cron or a container health check). */
class SystemStatusCommand extends Command
{
    protected $signature = 'system:status {--json : Print the report as JSON}';

    protected $description = 'Check the database, queue, scheduler, backups and production settings';

    public function handle(SystemStatus $status): int
    {
        $report = $status->report();

        if ($this->option('json')) {
            $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->line("Environment: {$report['environment']}   Version: {$report['application']['version']}   Checked: {$report['checked_at']}");
            $this->table(['Check', 'Status', 'Message'], array_map(fn (array $c) => [
                $c['label'],
                match ($c['status']) {
                    'ok' => '<info>ok</info>', 'warning' => '<comment>warning</comment>', default => '<error>critical</error>'
                },
                $c['message'],
            ], $report['checks']));
            $this->line('Overall: '.strtoupper($report['status']));
        }

        return $report['status'] === SystemStatus::CRITICAL ? self::FAILURE : self::SUCCESS;
    }
}
