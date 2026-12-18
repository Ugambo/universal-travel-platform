<?php

namespace App\Modules\Bookings\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\Quotation;
use App\Modules\Bookings\Support\BookingStatus;
use App\Modules\Customers\Models\Customer;
use App\Modules\Enquiries\Models\ContactEnquiry;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\Refund;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Agency dashboard. Every figure is a live query over this agency's own rows
 * (the agency scope applies to each model); nothing is estimated or cached.
 */
class DashboardController extends Controller
{
    private const OPEN = [BookingStatus::ENQUIRY, BookingStatus::AWAITING_CUSTOMER, BookingStatus::QUOTATION_SENT, BookingStatus::AWAITING_PAYMENT];

    public function __invoke(Request $request, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'range' => ['nullable', 'in:today,yesterday,7d,30d,this_month,prev_month,this_year,custom'],
            'from' => ['required_if:range,custom', 'nullable', 'date'],
            'to' => ['required_if:range,custom', 'nullable', 'date', 'after_or_equal:from'],
        ]);
        $agency = $context->require();
        $tz = $agency->timezone ?: 'UTC';
        [$from, $to] = $this->range($data['range'] ?? '30d', $data, $tz);
        $inRange = fn ($q, string $column = 'created_at') => $q->whereBetween($column, [$from->copy()->utc(), $to->copy()->utc()]);

        $byStatus = $inRange(Booking::query())->select('status', DB::raw('COUNT(*) as n'))->groupBy('status')->pluck('n', 'status');
        $pipeline = Booking::query()->whereIn('status', self::OPEN)->select('status', DB::raw('COUNT(*) as n'))->groupBy('status')->pluck('n', 'status');

        $sent = $inRange(Quotation::query(), 'sent_at')->count();
        $accepted = $inRange(Quotation::query()->where('status', Quotation::ACCEPTED), 'responded_at')->count();

        $top = fn (string $column) => $inRange(Booking::query())->whereNotNull($column)
            ->select($column.' as name', DB::raw('COUNT(*) as bookings'))->groupBy($column)
            ->orderByDesc('bookings')->orderBy('name')->limit(5)->get()->map(fn ($r) => ['name' => $r->name, 'bookings' => (int) $r->bookings]);

        $today = now($tz)->startOfDay();
        $upcoming = Booking::query()
            ->whereNotIn('status', [BookingStatus::CANCELLED, BookingStatus::REFUNDED, BookingStatus::FAILED, BookingStatus::COMPLETED, BookingStatus::DRAFT])
            ->whereBetween('travel_date', [$today->toDateString(), $today->copy()->addDays(30)->toDateString()])
            ->orderBy('travel_date')->limit(10)
            ->get(['reference', 'contact_name', 'destination_text', 'package_title', 'travel_date', 'status']);

        $trend = $inRange(Booking::query())->get(['created_at'])
            ->groupBy(fn ($b) => $b->created_at->copy()->setTimezone($tz)->toDateString())
            ->map->count();

        return response()->json(['data' => [
            'range' => ['from' => $from->toIso8601String(), 'to' => $to->toIso8601String(), 'timezone' => $tz],
            'bookings' => [
                'total' => (int) $byStatus->sum(),
                'by_status' => collect(BookingStatus::LABELS)->map(fn ($label, $key) => ['status' => $key, 'label' => $label, 'count' => (int) ($byStatus[$key] ?? 0)])->values(),
                'trend' => $trend->map(fn ($count, $day) => ['date' => $day, 'count' => $count])->sortKeys()->values(),
            ],
            'pipeline' => collect(self::OPEN)->map(fn ($s) => ['status' => $s, 'label' => BookingStatus::LABELS[$s], 'count' => (int) ($pipeline[$s] ?? 0)])->values(),
            'quotations' => ['sent' => $sent, 'accepted' => $accepted, 'acceptance_rate' => $sent > 0 ? round($accepted / $sent * 100, 1) : null],
            'customers' => ['total' => Customer::query()->count(), 'new' => $inRange(Customer::query())->count()],
            'enquiries' => ['new' => ContactEnquiry::query()->where('status', 'new')->count(), 'received' => $inRange(ContactEnquiry::query())->count()],
            // Only server-verified gateway payments and staff-recorded offline payments count.
            'payments' => [
                'collected' => $inRange(Payment::query()->where('status', Payment::SUCCEEDED), 'paid_at')
                    ->select('currency', DB::raw('SUM(amount) as amount'), DB::raw('COUNT(*) as payments'))->groupBy('currency')->get()
                    ->map(fn ($r) => ['currency' => $r->currency, 'amount' => number_format((float) $r->amount, 2, '.', ''), 'payments' => (int) $r->payments]),
                'refunded' => $inRange(Refund::query()->where('status', Refund::SUCCEEDED), 'completed_at')
                    ->select('currency', DB::raw('SUM(amount) as amount'))->groupBy('currency')->get()
                    ->map(fn ($r) => ['currency' => $r->currency, 'amount' => number_format((float) $r->amount, 2, '.', '')]),
                'awaiting' => Booking::query()->whereIn('status', BookingStatus::PAYABLE)->whereRaw('total - amount_paid > 0')
                    ->select('currency', DB::raw('SUM(total - amount_paid) as amount'), DB::raw('COUNT(*) as bookings'))->groupBy('currency')->get()
                    ->map(fn ($r) => ['currency' => $r->currency, 'amount' => number_format((float) $r->amount, 2, '.', ''), 'bookings' => (int) $r->bookings]),
                'needs_attention' => [
                    'refund_requests' => Refund::query()->where('status', Refund::REQUESTED)->count(),
                    'payments_needing_review' => Payment::query()->where('status', Payment::NEEDS_REVIEW)->count(),
                ],
            ],
            'popular_destinations' => $top('destination_text'),
            'popular_packages' => $top('package_title'),
            'upcoming_departures' => $upcoming->map(fn ($b) => [
                'reference' => $b->reference, 'contact_name' => $b->contact_name, 'destination' => $b->destination_text ?? $b->package_title,
                'travel_date' => $b->travel_date->toDateString(), 'status' => $b->status, 'status_label' => BookingStatus::LABELS[$b->status],
            ]),
        ]]);
    }

    /** @return array{Carbon, Carbon} start and end in the agency's time zone */
    private function range(string $range, array $data, string $tz): array
    {
        $now = now($tz);

        return match ($range) {
            'today' => [$now->copy()->startOfDay(), $now->copy()->endOfDay()],
            'yesterday' => [$now->copy()->subDay()->startOfDay(), $now->copy()->subDay()->endOfDay()],
            '7d' => [$now->copy()->subDays(6)->startOfDay(), $now->copy()->endOfDay()],
            'this_month' => [$now->copy()->startOfMonth(), $now->copy()->endOfDay()],
            'prev_month' => [$now->copy()->subMonthNoOverflow()->startOfMonth(), $now->copy()->subMonthNoOverflow()->endOfMonth()],
            'this_year' => [$now->copy()->startOfYear(), $now->copy()->endOfDay()],
            'custom' => [Carbon::parse($data['from'], $tz)->startOfDay(), min(Carbon::parse($data['to'], $tz)->endOfDay(), Carbon::parse($data['from'], $tz)->addYears(2))],
            default => [$now->copy()->subDays(29)->startOfDay(), $now->copy()->endOfDay()],
        };
    }
}
