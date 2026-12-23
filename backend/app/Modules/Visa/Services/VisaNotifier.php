<?php

namespace App\Modules\Visa\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyUrlService;
use App\Modules\Bookings\Notifications\BookingMessage;
use App\Modules\Messaging\Services\TextNotifier;
use App\Modules\Visa\Models\VisaApplication;
use App\Modules\Visa\Support\VisaCatalog;
use App\Modules\Visa\Support\VisaStatus;
use App\Support\Locales;
use Closure;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Traits\Localizable;

/** Visa application e-mails to the agency inbox and to the applicant. */
class VisaNotifier
{
    use Localizable;

    public function __construct(private readonly AgencyUrlService $urls) {}

    public function submitted(Agency $agency, VisaApplication $application): void
    {
        $service = $application->service_snapshot['name'] ?? 'Visa assistance';
        $this->toAgency($agency, new BookingMessage('visa.submitted',
            "New visa application {$application->reference}",
            [
                "Applicant: {$application->first_name} {$application->last_name} <{$application->email}>",
                "Service: {$service}",
                $application->travel_date ? 'Planned travel: '.$application->travel_date->toDateString() : 'Planned travel: not given',
            ],
            'Review application', $this->adminUrl($agency, $application), $application->email,
        ));

        $this->toApplicant($application, fn () => new BookingMessage('visa.received',
            __('We received your visa application :reference', ['reference' => $application->reference]),
            [
                __('Thank you for applying through :agency. Your reference is :reference.', ['agency' => $agency->name, 'reference' => $application->reference]),
                __('Upload the requested documents from your account. The agency will review them and keep you updated here.'),
                __(VisaCatalog::DISCLAIMER),
            ],
            __('Track your application'), $this->portalUrl($agency, $application),
        ));
    }

    public function statusChanged(Agency $agency, VisaApplication $application, string $to, ?string $note): void
    {
        $this->toApplicant($application, function () use ($agency, $application, $to, $note) {
            $label = __(VisaStatus::LABELS[$to]);
            $lines = [__('The status of your visa application :reference with :agency is now: :status.', ['reference' => $application->reference, 'agency' => $agency->name, 'status' => $label])];
            $lines[] = match ($to) {
                VisaStatus::DOCUMENTS_REQUIRED => __('More documents are needed. Upload them from your account, then send the application back for review.'),
                VisaStatus::APPROVED => __('The authority has approved the visa. The agency will tell you how your passport and visa will be returned.'),
                VisaStatus::REJECTED => __('The authority has refused the visa. The decision was made by the authority, not by the agency.'),
                default => null,
            };
            if ($note) {
                $lines[] = __('Note from the agency: :note', ['note' => $note]);
            }
            if (in_array($to, VisaStatus::DECISIONS, true)) {
                $lines[] = __(VisaCatalog::DISCLAIMER);
            }

            return new BookingMessage("visa.{$to}",
                __('Visa application :reference: :status', ['reference' => $application->reference, 'status' => $label]),
                array_values(array_filter($lines)),
                __('View application'), $this->portalUrl($agency, $application),
            );
        });
    }

    /** The applicant acted (sent documents back for review, or withdrew). */
    public function applicantAction(Agency $agency, VisaApplication $application, string $event, string $summary): void
    {
        $this->toAgency($agency, new BookingMessage("visa.{$event}",
            "Visa application {$application->reference}: {$summary}",
            ["{$application->first_name} {$application->last_name} {$summary} on application {$application->reference}."],
            'Open application', $this->adminUrl($agency, $application), $application->email,
        ));
    }

    private function toAgency(Agency $agency, BookingMessage $message): void
    {
        if ($agency->email) {
            Notification::route('mail', $agency->email)->notify($message->forAgency($agency));
        }
    }

    /** @param BookingMessage|Closure(): BookingMessage $message built in the applicant's language */
    private function toApplicant(VisaApplication $application, BookingMessage|Closure $message): void
    {
        $locale = Locales::forCustomer($application->customer, $application->agency);
        $message = $message instanceof Closure ? $this->withLocale($locale, $message) : $message;
        $message->locale($locale);
        Notification::route('mail', $application->email)->notify($message->forAgency($application->agency, replyToAgency: true));
        app(TextNotifier::class)->forVisa($application, $message);
    }

    private function adminUrl(Agency $agency, VisaApplication $application): string
    {
        return $this->urls->frontendBase($agency).'/admin/visa/applications/'.$application->reference;
    }

    private function portalUrl(Agency $agency, VisaApplication $application): string
    {
        return $this->urls->frontendBase($agency).'/account/visa/'.$application->reference;
    }
}
