<?php

namespace App\Modules\Platform\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyUrlService;
use App\Modules\Platform\Notifications\SubscriptionMessage;
use Illuminate\Support\Facades\Notification;

/** E-mails to an agency about its subscription. */
class SubscriptionNotifier
{
    private const PAYMENT_NOTE = 'Subscription fees are not collected through the platform; the platform operator will contact you about payment.';

    public function __construct(private readonly AgencyUrlService $urls) {}

    /** @param list<string> $lines */
    public function send(Agency $agency, string $event, string $subject, array $lines, bool $paymentNote = false): void
    {
        if (! $agency->email) {
            return;
        }
        if ($paymentNote) {
            $lines[] = self::PAYMENT_NOTE;
        }
        Notification::route('mail', $agency->email)->notify(new SubscriptionMessage($event, $subject, $lines, $this->urls->frontendBase($agency).'/admin/subscription'));
    }
}
