<?php

namespace App\Modules\Bookings\Support;

/**
 * Booking states and the only transitions allowed between them.
 *
 * "manual" transitions may be requested by staff through the status endpoint.
 * "system" transitions happen only as a side effect of a verified event
 * (sending or answering a quotation, and, from the payments phase, a
 * server-verified payment or supplier confirmation). Staff can never jump a
 * booking to paid or confirmed without those events.
 */
final class BookingStatus
{
    public const DRAFT = 'draft';

    public const ENQUIRY = 'enquiry';

    public const QUOTATION_SENT = 'quotation_sent';

    public const AWAITING_CUSTOMER = 'awaiting_customer';

    public const AWAITING_PAYMENT = 'awaiting_payment';

    public const PAYMENT_PROCESSING = 'payment_processing';

    public const PAID = 'paid';

    public const PENDING_SUPPLIER_CONFIRMATION = 'pending_supplier_confirmation';

    public const CONFIRMED = 'confirmed';

    public const PARTIALLY_CANCELLED = 'partially_cancelled';

    public const CANCELLED = 'cancelled';

    public const COMPLETED = 'completed';

    public const REFUNDED = 'refunded';

    public const FAILED = 'failed';

    public const LABELS = [
        self::DRAFT => 'Draft',
        self::ENQUIRY => 'Enquiry',
        self::QUOTATION_SENT => 'Quotation sent',
        self::AWAITING_CUSTOMER => 'Awaiting customer',
        self::AWAITING_PAYMENT => 'Awaiting payment',
        self::PAYMENT_PROCESSING => 'Payment processing',
        self::PAID => 'Paid',
        self::PENDING_SUPPLIER_CONFIRMATION => 'Pending supplier confirmation',
        self::CONFIRMED => 'Confirmed',
        self::PARTIALLY_CANCELLED => 'Partially cancelled',
        self::CANCELLED => 'Cancelled',
        self::COMPLETED => 'Completed',
        self::REFUNDED => 'Refunded',
        self::FAILED => 'Failed',
    ];

    /** @var array<string, array<string, 'manual'|'system'>> */
    private const TRANSITIONS = [
        self::DRAFT => [self::ENQUIRY => 'manual', self::QUOTATION_SENT => 'system', self::CANCELLED => 'manual'],
        self::ENQUIRY => [self::AWAITING_CUSTOMER => 'manual', self::QUOTATION_SENT => 'system', self::CANCELLED => 'manual'],
        self::AWAITING_CUSTOMER => [self::ENQUIRY => 'manual', self::QUOTATION_SENT => 'system', self::CANCELLED => 'manual'],
        self::QUOTATION_SENT => [
            self::AWAITING_CUSTOMER => 'manual', self::ENQUIRY => 'system', // rejected quotation
            self::AWAITING_PAYMENT => 'system', // accepted quotation
            self::QUOTATION_SENT => 'system', // revised quotation sent
            self::CANCELLED => 'manual',
        ],
        // Payment states are driven only by server-verified gateway events (payments phase).
        self::AWAITING_PAYMENT => [self::PAYMENT_PROCESSING => 'system', self::PAID => 'system', self::QUOTATION_SENT => 'system', self::CANCELLED => 'manual'],
        self::PAYMENT_PROCESSING => [self::PAID => 'system', self::AWAITING_PAYMENT => 'system', self::FAILED => 'system'],
        // After money is taken, cancellation needs refund handling (payments phase).
        self::PAID => [self::PENDING_SUPPLIER_CONFIRMATION => 'manual', self::CONFIRMED => 'manual', self::REFUNDED => 'system', self::PARTIALLY_CANCELLED => 'system'],
        self::PENDING_SUPPLIER_CONFIRMATION => [self::CONFIRMED => 'manual', self::FAILED => 'manual', self::REFUNDED => 'system'],
        self::CONFIRMED => [self::COMPLETED => 'manual', self::PARTIALLY_CANCELLED => 'system', self::REFUNDED => 'system'],
        self::PARTIALLY_CANCELLED => [self::COMPLETED => 'manual', self::REFUNDED => 'system'],
        self::FAILED => [self::REFUNDED => 'system'],
        self::CANCELLED => [],
        self::COMPLETED => [],
        self::REFUNDED => [],
    ];

    /** States in which the request itself (dates, travellers, pax) may still change. */
    public const EDITABLE = [self::DRAFT, self::ENQUIRY, self::AWAITING_CUSTOMER, self::QUOTATION_SENT, self::AWAITING_PAYMENT];

    /** States in which a new quotation may be prepared. */
    public const QUOTABLE = [self::DRAFT, self::ENQUIRY, self::AWAITING_CUSTOMER, self::QUOTATION_SENT];

    public static function all(): array
    {
        return array_keys(self::LABELS);
    }

    public static function can(string $from, string $to, bool $system = false): bool
    {
        $kind = self::TRANSITIONS[$from][$to] ?? null;

        return $kind !== null && ($system || $kind === 'manual');
    }

    /** @return list<string> manual targets from a state, for the admin UI */
    public static function manualTargets(string $from): array
    {
        return array_keys(array_filter(self::TRANSITIONS[$from] ?? [], fn ($k) => $k === 'manual'));
    }

    /** Permission required to request a manual transition into $to. */
    public static function permissionFor(string $to): string
    {
        return match ($to) {
            self::CANCELLED => 'bookings.cancel',
            self::CONFIRMED => 'bookings.confirm',
            default => 'bookings.update',
        };
    }
}
