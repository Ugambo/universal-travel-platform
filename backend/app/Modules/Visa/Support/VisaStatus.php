<?php

namespace App\Modules\Visa\Support;

/** Visa application lifecycle. Approved and rejected record the authority's decision. */
final class VisaStatus
{
    public const SUBMITTED = 'submitted';

    public const UNDER_REVIEW = 'under_review';

    public const DOCUMENTS_REQUIRED = 'documents_required';

    public const PROCESSING = 'processing';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const LABELS = [
        self::SUBMITTED => 'Submitted',
        self::UNDER_REVIEW => 'Under review',
        self::DOCUMENTS_REQUIRED => 'Documents required',
        self::PROCESSING => 'Processing',
        self::APPROVED => 'Approved',
        self::REJECTED => 'Rejected',
        self::COMPLETED => 'Completed',
        self::CANCELLED => 'Cancelled',
    ];

    /** Transitions staff may make. */
    public const TRANSITIONS = [
        self::SUBMITTED => [self::UNDER_REVIEW, self::DOCUMENTS_REQUIRED, self::CANCELLED],
        self::UNDER_REVIEW => [self::DOCUMENTS_REQUIRED, self::PROCESSING, self::REJECTED, self::CANCELLED],
        self::DOCUMENTS_REQUIRED => [self::UNDER_REVIEW, self::CANCELLED],
        self::PROCESSING => [self::DOCUMENTS_REQUIRED, self::APPROVED, self::REJECTED, self::CANCELLED],
        self::APPROVED => [self::COMPLETED],
        self::REJECTED => [self::COMPLETED],
        self::COMPLETED => [],
        self::CANCELLED => [],
    ];

    /** A reason the customer can read is required for these. */
    public const NOTE_REQUIRED = [self::DOCUMENTS_REQUIRED, self::REJECTED, self::CANCELLED];

    /** The customer may withdraw before the application is lodged with the authority. */
    public const CUSTOMER_CANCELLABLE = [self::SUBMITTED, self::UNDER_REVIEW, self::DOCUMENTS_REQUIRED];

    /** Statuses in which documents can still be added. */
    public const OPEN = [self::SUBMITTED, self::UNDER_REVIEW, self::DOCUMENTS_REQUIRED, self::PROCESSING];

    public const DECISIONS = [self::APPROVED, self::REJECTED];

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    public static function isOpen(string $status): bool
    {
        return in_array($status, self::OPEN, true);
    }
}
