<?php

namespace App\Console\Commands;

use App\Modules\Platform\Services\SubscriptionLifecycle;
use Illuminate\Console\Command;

/** Applies scheduled plan changes, ends or renews finished periods, and sends renewal reminders. */
class ProcessSubscriptions extends Command
{
    protected $signature = 'subscriptions:process';

    protected $description = 'Apply scheduled plan changes, handle ended subscription periods and send reminders';

    public function handle(SubscriptionLifecycle $lifecycle): int
    {
        $counts = $lifecycle->process();
        $this->info(collect($counts)->map(fn ($n, $k) => "$k: $n")->implode(', '));

        return self::SUCCESS;
    }
}
