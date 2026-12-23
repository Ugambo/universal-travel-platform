<?php

namespace App\Modules\Bookings\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\Refund;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Spreadsheet exports for an agency's bookkeeping: bookings, payments and
 * refunds for a date range in the agency's time zone. Only the current
 * agency's rows are read (tenant scope). Passport details are never included.
 */
class FinanceExport
{
    public const TYPES = ['bookings', 'payments', 'refunds'];

    /** @return list<string> */
    public function headers(string $type): array
    {
        return match ($type) {
            'bookings' => ['Reference', 'Created', 'Status', 'Service', 'Package', 'Destination', 'Travel date', 'Return date', 'Adults', 'Children', 'Infants',
                'Contact name', 'Contact e-mail', 'Contact phone', 'Source', 'Currency', 'Subtotal', 'Taxes', 'Fees', 'Discount', 'Total', 'Paid', 'Refunded',
                'Payment status', 'Invoice number', 'Confirmed', 'Cancelled'],
            'payments' => ['Reference', 'Created', 'Paid', 'Status', 'Mode', 'Purpose', 'Method', 'Gateway', 'Currency', 'Amount', 'Refunded', 'Receipt number',
                'Booking', 'Customer', 'Customer e-mail', 'Gateway transaction', 'Bank or other reference'],
            'refunds' => ['Reference', 'Requested', 'Completed', 'Status', 'Currency', 'Amount', 'Payment', 'Booking', 'Reason', 'Requested via', 'Processed by',
                'Gateway refund', 'Bank or other reference'],
            default => throw new InvalidArgumentException("Unknown export type: $type"),
        };
    }

    /** @return Builder<covariant Model> */
    public function query(string $type, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $range = [$from->utc(), $to->utc()];

        return match ($type) {
            'bookings' => Booking::query()->whereBetween('created_at', $range),
            // In the period if paid in it, or (never paid) created in it.
            'payments' => Payment::query()->with(['booking:id,reference', 'customer:id,first_name,last_name,email'])
                ->where(fn ($q) => $q->whereBetween('paid_at', $range)->orWhere(fn ($q) => $q->whereNull('paid_at')->whereBetween('created_at', $range))),
            'refunds' => Refund::query()->with(['booking:id,reference', 'payment:id,reference', 'processor:id,name'])
                ->where(fn ($q) => $q->whereBetween('completed_at', $range)->orWhere(fn ($q) => $q->whereNull('completed_at')->whereBetween('created_at', $range))),
            default => throw new InvalidArgumentException("Unknown export type: $type"),
        };
    }

    /** @return list<string|int|null> */
    public function row(string $type, Model $m, string $timezone): array
    {
        $at = fn (?DateTimeInterface $d) => $d ? CarbonImmutable::instance($d)->setTimezone($timezone)->format('Y-m-d H:i') : null;
        $day = fn (?DateTimeInterface $d) => $d?->format('Y-m-d');

        if ($m instanceof Booking) {
            return [$m->reference, $at($m->created_at), $m->status, $m->service_key, $m->package_title, $m->destination_text, $day($m->travel_date), $day($m->return_date),
                $m->adults, $m->children, $m->infants, $m->contact_name, $m->contact_email, $m->contact_phone, $m->source, $m->currency,
                $m->subtotal, $m->taxes, $m->fees, $m->discount, $m->total, $m->amount_paid, $m->amount_refunded, $m->payment_status, $m->invoice_number,
                $at($m->confirmed_at), $at($m->cancelled_at)];
        }
        if ($m instanceof Payment) {
            $customer = $m->customer ? trim($m->customer->first_name.' '.$m->customer->last_name) : null;

            return [$m->reference, $at($m->created_at), $at($m->paid_at), $m->status, $m->mode, $m->purpose, $m->method, $m->gateway, $m->currency, $m->amount,
                $m->refunded_amount, $m->receipt_number, $m->booking?->reference, $customer, $m->customer?->email, $m->gateway_transaction_id, $m->external_reference];
        }
        if ($m instanceof Refund) {
            return [$m->reference, $at($m->created_at), $at($m->completed_at), $m->status, $m->currency, $m->amount, $m->payment?->reference, $m->booking?->reference,
                $m->reason, $m->requested_via, $m->processor?->name, $m->gateway_refund_id, $m->external_reference];
        }

        return [];
    }

    /** Neutralises spreadsheet formulas in text that came from customers or forms. */
    public static function cell(string|int|float|null $value): string
    {
        $s = $value === null ? '' : (string) $value;

        return preg_match('/^[=+\-@\t\r]/', $s) && ! is_numeric($s) ? "'".$s : $s;
    }

    public static function filename(Agency $agency, string $type, CarbonImmutable $from, CarbonImmutable $to): string
    {
        return sprintf('%s-%s-%s-to-%s.csv', $agency->slug, $type, $from->format('Y-m-d'), $to->format('Y-m-d'));
    }
}
