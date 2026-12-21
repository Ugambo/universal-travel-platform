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

    public const MAX_DOCUMENTS = 30;
}
