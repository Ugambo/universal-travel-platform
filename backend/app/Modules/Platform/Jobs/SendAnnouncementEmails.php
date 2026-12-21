<?php

namespace App\Modules\Platform\Jobs;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyUrlService;
use App\Modules\Platform\Models\PlatformAnnouncement;
use App\Modules\Platform\Notifications\PlatformMessage;
use App\Modules\Platform\Services\SubscriptionService;
use App\Modules\Platform\Support\PlatformSettings;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Notification;

/** E-mails a published announcement to the contact address of every active agency it targets. Runs once per announcement. */
class SendAnnouncementEmails implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $announcementId)
    {
        $this->afterCommit();
    }

    public function handle(TenantContext $context, SubscriptionService $subscriptions, AgencyUrlService $urls): void
    {
        $announcement = PlatformAnnouncement::query()->find($this->announcementId);
        if (! $announcement || $announcement->published_at === null || $announcement->emailed_at !== null) {
            return;
        }
        // Claim it first so a retry or a second dispatch cannot send twice.
        $claimed = PlatformAnnouncement::query()->whereKey($announcement->getKey())->whereNull('emailed_at')->update(['emailed_at' => now()]);
        if ($claimed === 0) {
            return;
        }

        $sent = 0;
        $platform = PlatformSettings::name();
        $context->withoutTenancy(function () use ($announcement, $subscriptions, $urls, $platform, &$sent) {
            Agency::query()->where('status', Agency::STATUS_ACTIVE)->whereNotNull('email')->chunkById(200, function ($agencies) use ($announcement, $subscriptions, $urls, $platform, &$sent) {
                foreach ($agencies as $agency) {
                    if (! $announcement->targets($subscriptions->current($agency)?->plan?->key)) {
                        continue;
                    }
                    Notification::route('mail', $agency->email)->notify(new PlatformMessage('announcement', "{$platform}: {$announcement->title}",
                        ["A notice from {$platform} for {$agency->name}:"], $urls->frontendBase($agency).'/admin', 'Open your dashboard', $announcement->body));
                    $sent++;
                }
            });
        });
        PlatformAnnouncement::query()->whereKey($announcement->getKey())->update(['emailed_count' => $sent]);
    }
}
