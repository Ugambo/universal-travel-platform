<?php

namespace App\Console\Commands;

use App\Modules\Support\Services\SupportService;
use Illuminate\Console\Command;

class CloseResolvedSupportRequests extends Command
{
    protected $signature = 'support:close-resolved';

    protected $description = 'Close support requests that have been resolved for '.SupportService::AUTO_CLOSE_DAYS.' days without a reply';

    public function handle(SupportService $support): int
    {
        $this->info($support->closeStale().' support request(s) closed.');

        return self::SUCCESS;
    }
}
