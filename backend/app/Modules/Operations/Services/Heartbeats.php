<?php

namespace App\Modules\Operations\Services;

use App\Modules\Operations\Models\SystemHeartbeat;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Records when background work starts, succeeds and fails. Recording never
 * throws: a database outage must not hide the original error of the work.
 */
class Heartbeats
{
    public const SCHEDULER = 'scheduler';

    public const BACKUP = 'backup';

    public function started(string $name): void
    {
        $this->write($name, ['last_started_at' => now()]);
    }

    public function succeeded(string $name, array $details = []): void
    {
        $values = ['last_succeeded_at' => now()];
        if ($details !== []) {
            $values['details'] = $details;
        }
        $this->write($name, $values);
    }

    public function failed(string $name, string $error, array $details = []): void
    {
        $values = ['last_failed_at' => now(), 'last_error' => Str::limit(trim($error), 490)];
        if ($details !== []) {
            $values['details'] = $details;
        }
        $this->write($name, $values);
    }

    public function get(string $name): ?SystemHeartbeat
    {
        return SystemHeartbeat::query()->find($name);
    }

    private function write(string $name, array $values): void
    {
        try {
            SystemHeartbeat::query()->updateOrCreate(['name' => $name], $values);
        } catch (Throwable $e) {
            Log::warning('Could not record heartbeat', ['heartbeat' => $name, 'error' => $e->getMessage()]);
        }
    }
}
