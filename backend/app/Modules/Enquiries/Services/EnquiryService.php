<?php

namespace App\Modules\Enquiries\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyUrlService;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Enquiries\Models\ContactEnquiry;
use App\Modules\Enquiries\Notifications\NewEnquiryReceived;
use App\Support\Mail\MailBrand;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

class EnquiryService
{
    public function __construct(private readonly AgencyUrlService $urls, private readonly AuditLogger $audit) {}

    /** Must run in the agency's context (public website request). */
    public function submit(Agency $agency, array $data, ?string $ip): ContactEnquiry
    {
        $enquiry = new ContactEnquiry($data);
        $enquiry->email = Str::lower($data['email']);
        $enquiry->ip_address = $ip;
        do {
            $enquiry->reference = 'ENQ-'.now()->format('ymd').'-'.strtoupper(Str::random(5));
        } while (ContactEnquiry::query()->where('reference', $enquiry->reference)->exists());
        $enquiry->save();

        if ($agency->email) {
            Notification::route('mail', $agency->email)->notify(
                new NewEnquiryReceived($enquiry, $agency->name, $this->urls->frontendBase($agency).'/admin/enquiries', MailBrand::forAgency($agency))
            );
        }

        return $enquiry;
    }

    public function update(ContactEnquiry $enquiry, array $data): ContactEnquiry
    {
        $enquiry->forceFill(array_intersect_key($data, array_flip(['status', 'assigned_to', 'internal_notes'])))->save();
        $this->audit->logChanges('enquiry.updated', $enquiry);

        return $enquiry;
    }
}
