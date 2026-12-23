<?php

namespace App\Support\Mail;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyUrlService;
use App\Modules\Platform\Support\PlatformSettings;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * Whose name an e-mail carries. Agency e-mails show the agency (white label): its
 * name as the sender name, in the header, footer and closing line, linking to its
 * own website. The sending address stays the platform's MAIL_FROM_ADDRESS, the one
 * domain whose SPF/DKIM records are set up, so mail keeps passing spam checks.
 *
 * Plain strings only, so queued notifications serialise without models.
 */
final class MailBrand
{
    public function __construct(public readonly string $name, public readonly string $url) {}

    public static function forAgency(Agency $agency): self
    {
        return new self($agency->name, app(AgencyUrlService::class)->frontendBase($agency));
    }

    public static function platform(): self
    {
        return new self(PlatformSettings::name(), app(AgencyUrlService::class)->frontendBase());
    }

    public static function for(?Agency $agency): self
    {
        return $agency ? self::forAgency($agency) : self::platform();
    }

    /** A new mail message carrying this brand. */
    public function message(): MailMessage
    {
        $mail = (new MailMessage)->from((string) config('mail.from.address'), $this->name);
        $mail->viewData = ['brandName' => $this->name, 'brandUrl' => $this->url];

        return $mail;
    }

    /** The brand's message, or a plain one when no brand is known. */
    public static function messageFor(?self $brand): MailMessage
    {
        return $brand ? $brand->message() : new MailMessage;
    }
}
