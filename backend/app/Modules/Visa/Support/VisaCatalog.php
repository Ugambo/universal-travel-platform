<?php

namespace App\Modules\Visa\Support;

/** Vocabularies for visa assistance. */
final class VisaCatalog
{
    public const CATEGORIES = [
        'tourist' => 'Tourist / visitor',
        'business' => 'Business',
        'student' => 'Student',
        'work' => 'Work',
        'transit' => 'Transit',
        'family_visit' => 'Family visit',
        'medical' => 'Medical',
        'umrah' => 'Umrah',
        'hajj' => 'Hajj',
        'other' => 'Other',
    ];

    public const ENTRY_TYPES = [
        'single' => 'Single entry',
        'double' => 'Double entry',
        'multiple' => 'Multiple entry',
        'varies' => 'Decided by the authority',
    ];

    /** Shown with every visa service and application. */
    public const DISCLAIMER = 'Visa decisions are made solely by the relevant government authority, embassy or consulate, not by the travel agency. '
        .'The agency helps prepare and submit your application; it cannot guarantee approval, processing times or fees set by the authority.';

    public const DOCUMENT_MIMES = ['pdf', 'jpg', 'jpeg', 'png'];

    /**
     * What a requirement asks for. The passport kinds match the customer's
     * profile documents (CustomerDocument::TYPES), so a copy on file can be reused.
     */
    public const REQUIREMENT_KINDS = [
        'passport_data_page' => 'Passport data page',
        'passport_photo' => 'Passport photo',
        'other' => 'Other document',
    ];

    /** As printed on the passport. */
    public const GENDERS = ['female' => 'Female', 'male' => 'Male', 'unspecified' => 'X / unspecified'];

    public const MARITAL_STATUSES = ['single' => 'Single', 'married' => 'Married', 'divorced' => 'Divorced', 'widowed' => 'Widowed', 'separated' => 'Separated'];

    /** Labels as read back on the application; the form words the choices for the applicant. */
    public const FUNDING_SOURCES = ['self' => 'The applicant', 'sponsor' => 'A sponsor', 'employer' => 'Employer or school', 'other' => 'Other'];

    /**
     * A starting list for a new visa service: the documents most embassies ask
     * for. The agency edits it to the authority's current list; it is not a
     * statement of any country's rules.
     *
     * @var list<array{label: string, description: string, required: bool, kind: string}>
     */
    public const COMMON_REQUIREMENTS = [
        ['label' => 'Passport data page', 'description' => 'A clear scan of the page with your photo and personal details.', 'required' => true, 'kind' => 'passport_data_page'],
        ['label' => 'Passport photo', 'description' => 'A recent colour photo on a plain light background, to the size the embassy asks for.', 'required' => true, 'kind' => 'passport_photo'],
        ['label' => 'Bank statements', 'description' => 'Recent statements showing you can pay for the trip. Check how many months the embassy asks for.', 'required' => true, 'kind' => 'other'],
        ['label' => 'Proof of employment, study or business', 'description' => 'An employer letter, school letter or business registration.', 'required' => true, 'kind' => 'other'],
        ['label' => 'Flight reservation or itinerary', 'description' => 'Planned dates in and out of the country. Do not buy tickets before the visa is issued unless the embassy asks.', 'required' => true, 'kind' => 'other'],
        ['label' => 'Proof of accommodation', 'description' => 'A hotel reservation, or the host\'s address and invitation.', 'required' => true, 'kind' => 'other'],
        ['label' => 'Invitation letter', 'description' => 'If you are visiting family, friends or a business.', 'required' => false, 'kind' => 'other'],
        ['label' => 'Travel insurance', 'description' => 'If the destination requires it.', 'required' => false, 'kind' => 'other'],
        ['label' => 'Previous visas', 'description' => 'Copies of visas from earlier trips, if you have any.', 'required' => false, 'kind' => 'other'],
    ];

    /**
     * The requirement's kind. Requirements saved before kinds existed are
     * recognised by their wording, only to offer the profile copy; staff still review it.
     */
    public static function requirementKind(array $requirement): string
    {
        $kind = $requirement['kind'] ?? null;
        if (is_string($kind) && isset(self::REQUIREMENT_KINDS[$kind])) {
            return $kind;
        }
        $label = strtolower((string) ($requirement['label'] ?? ''));
        if (! str_contains($label, 'passport')) {
            return 'other';
        }
        if (str_contains($label, 'photo') && ! preg_match('/\b(page|cop(y|ies)|scan\w*|bio)\b/', $label)) {
            return 'passport_photo';
        }

        return preg_match('/\b(data|bio|page|cop(y|ies)|scan\w*|information|details)\b/', $label) ? 'passport_data_page' : 'other';
    }

    public const MAX_DOCUMENTS = 30;
}
