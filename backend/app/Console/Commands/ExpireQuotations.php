<?php

namespace App\Console\Commands;

use App\Modules\Bookings\Models\Quotation;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Console\Command;

/** Marks sent quotations past their validity date as expired (all agencies). */
class ExpireQuotations extends Command
{
    protected $signature = 'quotations:expire';

    protected $description = 'Mark sent quotations whose validity date has passed as expired';

    public function handle(TenantContext $context): int
    {
        $count = $context->withoutTenancy(fn () => Quotation::query()
            ->where('status', Quotation::SENT)
            ->whereNotNull('valid_until')
            ->where('valid_until', '<', now()->toDateString())
            ->update(['status' => Quotation::EXPIRED, 'updated_at' => now()]));
        $this->info("Expired {$count} quotation(s).");

        return self::SUCCESS;
    }
}
