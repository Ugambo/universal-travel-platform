<?php

namespace App\Modules\Bookings\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\Quotation;
use App\Modules\Bookings\Support\BookingStatus;
use App\Modules\Bookings\Support\Money;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Support\Facades\DB;

/**
 * Quotations: drafted and sent by staff, answered by the customer. Totals are
 * always computed here from the line items; amounts sent by a client are never
 * trusted.
 */
class QuotationService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly BookingService $bookings,
        private readonly BookingNotifier $notifier,
        private readonly AuditLogger $audit,
    ) {}

    public function create(Booking $booking, array $data, User $actor): Quotation
    {
        if (! in_array($booking->status, BookingStatus::QUOTABLE, true)) {
            throw ApiException::conflict('A quotation cannot be prepared for a booking that is '.BookingStatus::LABELS[$booking->status].'.', 'booking_not_quotable');
        }

        return DB::transaction(function () use ($booking, $data, $actor) {
            Booking::query()->whereKey($booking->getKey())->lockForUpdate()->first();
            $quotation = new Quotation(['currency' => $booking->currency]);
            $quotation->booking_id = $booking->getKey();
            $quotation->version = (int) $booking->quotations()->max('version') + 1;
            $quotation->reference = $booking->reference.'-Q'.$quotation->version;
            $quotation->status = Quotation::DRAFT;
            $quotation->created_by = $actor->getKey();
            $this->fillAndPrice($quotation, $data);
            $this->audit->log('quotation.created', $quotation, [], $quotation->only(['reference', 'total', 'currency']), ['booking' => $booking->reference]);

            return $quotation->load('items');
        });
    }

    public function update(Quotation $quotation, array $data): Quotation
    {
        $this->assertDraft($quotation);

        return DB::transaction(function () use ($quotation, $data) {
            $this->fillAndPrice($quotation, $data);
            $this->audit->logChanges('quotation.updated', $quotation);

            return $quotation->load('items');
        });
    }

    public function delete(Quotation $quotation): void
    {
        $this->assertDraft($quotation);
        $quotation->delete();
        $this->audit->log('quotation.deleted', $quotation, ['reference' => $quotation->reference]);
    }

    /** Sends a draft to the customer; any earlier open quotation is superseded. */
    public function send(Quotation $quotation, User $actor): Quotation
    {
        $this->assertDraft($quotation);
        if ($quotation->isExpired()) {
            throw new ApiException('Set a validity date in the future before sending.', 'quotation_expired');
        }
        if ($quotation->items()->count() === 0) {
            throw new ApiException('Add at least one line item before sending.', 'quotation_empty');
        }
        $booking = $quotation->booking;
        if (! in_array($booking->status, BookingStatus::QUOTABLE, true)) {
            throw ApiException::conflict('This booking can no longer receive quotations.', 'booking_not_quotable');
        }

        DB::transaction(function () use ($quotation, $booking, $actor) {
            Quotation::query()->where('booking_id', $booking->getKey())->where('status', Quotation::SENT)
                ->update(['status' => Quotation::SUPERSEDED, 'updated_at' => now()]);
            $quotation->forceFill(['status' => Quotation::SENT, 'sent_at' => now()])->save();
            $this->bookings->transition($booking, BookingStatus::QUOTATION_SENT, 'staff', $actor, "Quotation {$quotation->reference} sent", system: true);
            $this->audit->log('quotation.sent', $quotation, [], ['status' => Quotation::SENT]);
        });
        $this->notifier->quotationSent($this->context->require(), $booking->refresh(), $quotation);

        return $quotation;
    }

    /**
     * Customer's answer. Accepting copies the quoted amounts onto the booking and
     * moves it to awaiting payment; declining returns it to enquiry.
     */
    public function respond(Quotation $quotation, bool $accept, ?string $note, User $actor, string $actorType = 'customer'): Quotation
    {
        $booking = DB::transaction(function () use ($quotation, $accept, $note, $actor, $actorType) {
            $booking = Booking::query()->whereKey($quotation->booking_id)->lockForUpdate()->firstOrFail();
            $quotation->refresh();
            if ($quotation->status !== Quotation::SENT) {
                throw ApiException::conflict('This quotation is no longer open.', 'quotation_not_open');
            }
            if ($quotation->isExpired()) {
                $quotation->forceFill(['status' => Quotation::EXPIRED])->save();

                return null;
            }
            $quotation->forceFill(['status' => $accept ? Quotation::ACCEPTED : Quotation::REJECTED, 'responded_at' => now(), 'response_note' => $note])->save();

            $label = $accept ? 'accepted' : 'declined';
            $extra = $accept ? [
                'accepted_quotation_id' => $quotation->getKey(),
                'currency' => $quotation->currency,
                'subtotal' => $quotation->subtotal,
                'taxes' => $quotation->taxes,
                'fees' => $quotation->fees,
                'discount' => $quotation->discount,
                'total' => $quotation->total,
            ] : [];
            $this->bookings->transition($booking, $accept ? BookingStatus::AWAITING_PAYMENT : BookingStatus::ENQUIRY, $actorType, $actor,
                "Quotation {$quotation->reference} {$label}".($note ? ": {$note}" : ''), system: true, extra: $extra);
            $this->audit->log("quotation.{$label}", $quotation, ['status' => Quotation::SENT], ['status' => $quotation->status]);

            return $booking;
        });

        if ($booking === null) {
            throw new ApiException('This quotation has expired. Ask the agency for an updated quotation.', 'quotation_expired');
        }
        $this->notifier->quotationAnswered($this->context->require(), $booking, $quotation, $accept);

        return $quotation;
    }

    private function assertDraft(Quotation $quotation): void
    {
        if ($quotation->status !== Quotation::DRAFT) {
            throw ApiException::conflict('Only draft quotations can be changed.', 'quotation_not_draft');
        }
    }

    private function fillAndPrice(Quotation $quotation, array $data): void
    {
        $quotation->fill(array_intersect_key($data, array_flip(['currency', 'valid_until', 'notes', 'terms'])));
        if (isset($data['currency'])) {
            $quotation->currency = strtoupper($data['currency']);
        }
        foreach (['taxes', 'fees', 'discount'] as $field) {
            if (array_key_exists($field, $data)) {
                $quotation->{$field} = Money::format(Money::toMinor($data[$field] ?? '0'));
            }
        }
        $quotation->save();

        if (array_key_exists('items', $data)) {
            $quotation->items()->delete();
            foreach (array_values($data['items']) as $i => $item) {
                $amount = Money::toMinor($item['unit_price']) * (int) $item['quantity'];
                $quotation->items()->create([
                    'description' => $item['description'],
                    'quantity' => (int) $item['quantity'],
                    'unit_price' => Money::format(Money::toMinor($item['unit_price'])),
                    'amount' => Money::format($amount),
                    'sort_order' => $i,
                ]);
            }
        }

        $subtotal = $quotation->items()->get()->sum(fn ($item) => Money::toMinor($item->amount));
        $total = $subtotal + Money::toMinor($quotation->taxes) + Money::toMinor($quotation->fees) - Money::toMinor($quotation->discount);
        if ($total < 0) {
            throw new ApiException('The discount cannot exceed the quotation total.', 'invalid_total');
        }
        if ($total > 999999999999) {
            throw new ApiException('The quotation total is too large.', 'invalid_total');
        }
        $quotation->forceFill(['subtotal' => Money::format($subtotal), 'total' => Money::format($total)])->save();
    }
}
