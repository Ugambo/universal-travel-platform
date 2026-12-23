<?php

namespace App\Modules\Bookings\Services;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyServiceManager;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingTraveller;
use App\Modules\Bookings\Support\BookingStatus;
use App\Modules\Bookings\Support\ServiceDetailsRegistry;
use App\Modules\Catalogue\Models\TourPackage;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Services\CustomerService;
use App\Modules\Customers\Services\SavedTravellerService;
use App\Modules\Platform\Services\SubscriptionService;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use App\Support\Locales;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Booking lifecycle. Every status change goes through transition(), which
 * enforces BookingStatus rules, locks the row and records history and audit
 * entries in the same transaction.
 */
class BookingService
{
    private const REQUEST_FIELDS = ['service_key', 'package_id', 'package_title', 'destination_text', 'travel_date', 'return_date', 'adults', 'children', 'infants', 'special_requests'];

    public function __construct(
        private readonly TenantContext $context,
        private readonly AgencyServiceManager $services,
        private readonly SubscriptionService $subscriptions,
        private readonly CustomerService $customers,
        private readonly AuditLogger $audit,
        private readonly BookingNotifier $notifier,
    ) {}

    /** Booking request from the public website (guest or signed-in customer). */
    public function requestFromWebsite(array $data, ?User $user): Booking
    {
        $agency = $this->context->require();
        $request = $this->resolveService($agency, $data);
        $this->subscriptions->assertCanCreateBooking($agency);
        // Outside the transaction: a chosen flight fare is re-fetched from the provider.
        $details = $this->details($request['service_key'], $data, public: true);

        $booking = DB::transaction(function () use ($agency, $data, $user, $request, $details) {
            $customer = $this->customerFor($data, $user);
            $booking = new Booking(array_merge(Arr::only($data, ['destination_text', 'travel_date', 'return_date', 'adults', 'children', 'infants', 'special_requests']), Arr::except($request, ['currency']), [
                'customer_id' => $customer->getKey(),
                'source' => 'website',
                'contact_name' => trim($data['first_name'].' '.$data['last_name']),
                'contact_email' => Str::lower($data['email']),
                'contact_phone' => $data['phone'] ?? null,
            ], $details));
            $booking->destination_text ??= $request['destination_text'] ?? null;
            $this->initialise($booking, $agency, BookingStatus::ENQUIRY, $request['currency'] ?? null);
            $this->recordHistory($booking, null, BookingStatus::ENQUIRY, $user ? 'customer' : 'guest', $user, 'Submitted on the website');
            $this->audit->log('booking.requested', $booking, [], $booking->only(['reference', 'service_key', 'status']), userId: $user?->getKey());

            return $booking;
        });

        $this->notifier->newRequest($agency, $booking);

        return $booking;
    }

    /** Booking recorded by staff for an existing CRM customer. */
    public function createByStaff(array $data, User $actor): Booking
    {
        $agency = $this->context->require();
        $this->subscriptions->assertCanCreateBooking($agency);
        $customer = Customer::query()->findOrFail($data['customer_id']);
        $request = $this->packageFields($data['package_id'] ?? null) ?? [];
        $serviceKey = $request['service_key'] ?? $data['service_key'] ?? throw ApiException::forbidden('Choose a service or a package.', 'service_required');
        $this->subscriptions->assertServiceAllowed($agency, $serviceKey);

        $email = $data['contact_email'] ?? $customer->email;
        if (! $email) {
            throw new ApiException('This customer has no e-mail address. Enter a contact e-mail for the booking.', 'contact_email_required', 422);
        }
        $status = ($data['as_draft'] ?? false) ? BookingStatus::DRAFT : BookingStatus::ENQUIRY;
        $details = $this->details($serviceKey, $data, public: false);

        return DB::transaction(function () use ($agency, $data, $actor, $customer, $request, $serviceKey, $email, $status, $details) {
            $booking = new Booking(array_merge(Arr::only($data, [...self::REQUEST_FIELDS, 'assigned_to', 'internal_notes']), Arr::except($request, ['currency']), [
                'service_key' => $serviceKey,
                'customer_id' => $customer->getKey(),
                'source' => 'admin',
                'contact_name' => $data['contact_name'] ?? $customer->full_name,
                'contact_email' => Str::lower($email),
                'contact_phone' => $data['contact_phone'] ?? $customer->phone,
            ], $details));
            $this->initialise($booking, $agency, $status, $request['currency'] ?? null);
            $this->recordHistory($booking, null, $status, 'staff', $actor, 'Created by staff');
            $this->audit->log('booking.created', $booking, [], $booking->only(['reference', 'service_key', 'status']));

            return $booking;
        });
    }

    public function update(Booking $booking, array $data): Booking
    {
        $request = array_intersect_key($data, array_flip([...self::REQUEST_FIELDS, 'contact_name', 'contact_email', 'contact_phone']));
        if ($request !== [] && ! in_array($booking->status, BookingStatus::EDITABLE, true)) {
            throw ApiException::conflict('Travel details cannot be changed once a booking is '.BookingStatus::LABELS[$booking->status].'.', 'booking_locked');
        }
        if (array_key_exists('package_id', $request)) {
            $request = array_merge($request, Arr::except($this->packageFields($request['package_id']) ?? ['package_title' => null], ['currency']));
        }
        if (isset($request['contact_email'])) {
            $request['contact_email'] = Str::lower($request['contact_email']);
        }
        if (array_key_exists('details', $data)) {
            if (! in_array($booking->status, BookingStatus::EDITABLE, true)) {
                throw ApiException::conflict('Travel details cannot be changed once a booking is '.BookingStatus::LABELS[$booking->status].'.', 'booking_locked');
            }
            $party = ['adults' => $data['adults'] ?? $booking->adults, 'children' => $data['children'] ?? $booking->children, 'infants' => $data['infants'] ?? $booking->infants];
            $request = array_merge($request, $this->details($booking->service_key, $data, public: false, party: $party));
        }
        $booking->fill(array_merge($request, Arr::only($data, ['assigned_to', 'internal_notes'])))->save();
        $this->audit->logChanges('booking.updated', $booking);

        return $booking;
    }

    /**
     * The only way a booking changes status. $system marks transitions caused by
     * a verified event rather than a staff decision.
     */
    public function transition(Booking $booking, string $to, string $actorType, ?User $actor = null, ?string $note = null, bool $system = false, array $extra = []): Booking
    {
        $agency = $this->context->require();
        $booking = DB::transaction(function () use ($booking, $to, $actorType, $actor, $note, $system, $extra) {
            $locked = Booking::query()->whereKey($booking->getKey())->lockForUpdate()->firstOrFail();
            $from = $locked->status;
            if (! BookingStatus::can($from, $to, $system)) {
                throw ApiException::conflict('A booking cannot move from "'.BookingStatus::LABELS[$from].'" to "'.(BookingStatus::LABELS[$to] ?? $to).'".', 'invalid_status_transition');
            }
            if (! $system && BookingStatus::needsDeposit($from, $to) && ! $locked->depositMet()) {
                throw ApiException::conflict('This booking can be confirmed once it is fully paid, or once a requested deposit has been received.', 'deposit_not_received');
            }
            $locked->status = $to;
            if ($to === BookingStatus::CONFIRMED) {
                $locked->confirmed_at = now();
            }
            if ($to === BookingStatus::CANCELLED) {
                $locked->cancelled_at = now();
                $locked->cancellation_reason = $note;
            }
            $locked->forceFill($extra)->save();
            $this->recordHistory($locked, $from, $to, $actorType, $actor, $note);
            $this->audit->log('booking.status_changed', $locked, ['status' => $from], ['status' => $to], array_filter(['note' => $note, 'actor' => $actorType]));

            return $locked;
        });
        $this->notifier->statusChanged($agency, $booking, $to);

        return $booking;
    }

    /**
     * Saves the traveller list. Rows with an id update that traveller; a passport
     * number left out of a row keeps the stored one (staff without sensitive-data
     * access only ever see it masked). Rows not sent are removed.
     *
     * @param  list<array<string, mixed>>  $travellers
     */
    public function saveTravellers(Booking $booking, array $travellers, string $actorType): Booking
    {
        if (! in_array($booking->status, BookingStatus::EDITABLE, true)) {
            throw ApiException::conflict('Traveller details cannot be changed at this stage. Contact the agency.', 'booking_locked');
        }
        if (count($travellers) > $booking->travellerCount()) {
            throw new ApiException("This booking is for {$booking->travellerCount()} traveller(s).", 'too_many_travellers');
        }
        $travellers = app(SavedTravellerService::class)->fillFromSaved($booking, $travellers);

        DB::transaction(function () use ($booking, $travellers) {
            $existing = $booking->travellers()->get()->keyBy('id');
            $keep = [];
            foreach (array_values($travellers) as $i => $row) {
                $traveller = isset($row['id']) ? $existing->get((int) $row['id']) : null;
                if (isset($row['id']) && ! $traveller) {
                    throw ApiException::notFound('Traveller not found on this booking.');
                }
                $traveller ??= new BookingTraveller(['booking_id' => $booking->getKey()]);
                $traveller->booking_id = $booking->getKey();
                $traveller->fill(Arr::except($row, ['id']) + ['sort_order' => $i, 'is_lead' => $i === 0]);
                $traveller->save();
                $keep[] = $traveller->getKey();
            }
            $booking->travellers()->whereNotIn('id', $keep)->delete();
        });
        $this->audit->log('booking.travellers_updated', $booking, [], ['count' => count($travellers)], ['actor' => $actorType]);

        return $booking->load('travellers');
    }

    public function delete(Booking $booking): void
    {
        if (! in_array($booking->status, [BookingStatus::DRAFT, BookingStatus::CANCELLED], true)) {
            throw ApiException::conflict('Only draft or cancelled bookings can be deleted.', 'booking_not_deletable');
        }
        if ($booking->payments()->exists()) {
            throw ApiException::conflict('Bookings with payment records are kept for the financial history and cannot be deleted.', 'booking_has_payments');
        }
        $booking->delete();
        $this->audit->log('booking.deleted', $booking, ['reference' => $booking->reference]);
    }

    private function initialise(Booking $booking, Agency $agency, string $status, ?string $currency): void
    {
        $booking->status = $status;
        $booking->payment_status = 'unpaid';
        $booking->currency = $currency ?? $agency->default_currency;
        $booking->reference = $this->nextReference();
        $booking->save();
    }

    private function recordHistory(Booking $booking, ?string $from, string $to, string $actorType, ?User $actor, ?string $note): void
    {
        $booking->history()->create([
            'from_status' => $from,
            'to_status' => $to,
            'actor_type' => $actorType,
            'changed_by' => $actor?->getKey(),
            'note' => $note,
        ]);
    }

    /** @return array<string, mixed> service fields for a website request */
    /**
     * Structured details for services that have them (see ServiceDetailsRegistry),
     * plus the booking fields derived from them (dates, route).
     */
    private function details(string $serviceKey, array $data, bool $public, ?array $party = null): array
    {
        $handler = ServiceDetailsRegistry::for($serviceKey);
        if (! $handler) {
            return [];
        }
        $party ??= ['adults' => (int) ($data['adults'] ?? 1), 'children' => (int) ($data['children'] ?? 0), 'infants' => (int) ($data['infants'] ?? 0)];
        $result = $handler->normalize($data['details'] ?? null, $party, $public);

        return $result === null ? [] : array_merge($result['booking'], ['service_details' => $result['details']]);
    }

    private function resolveService(Agency $agency, array $data): array
    {
        if (! empty($data['package_slug'])) {
            $package = TourPackage::query()->published()->where('slug', $data['package_slug'])->with('destination')->first();
            if (! $package || ! $this->services->isEnabled($agency, $package->service_key)) {
                throw ApiException::notFound('This package is not available.', 'package_unavailable');
            }

            return $this->packageFields($package->getKey(), $package);
        }
        if (empty($data['service_key']) || ! $this->services->isEnabled($agency, $data['service_key'])) {
            throw new ApiException('This service is not offered by the agency.', 'service_unavailable');
        }

        return ['service_key' => $data['service_key']];
    }

    private function packageFields(?int $packageId, ?TourPackage $package = null): ?array
    {
        if ($packageId === null) {
            return null;
        }
        $package ??= TourPackage::query()->with('destination')->findOrFail($packageId);

        return [
            'package_id' => $package->getKey(),
            'package_title' => $package->title,
            'service_key' => $package->service_key,
            'currency' => $package->currency,
            'destination_text' => $package->destination?->name,
        ];
    }

    /**
     * The CRM record a website booking attaches to. A signed-in customer uses
     * their own record; a guest is matched by e-mail (existing record details are
     * never overwritten by an unauthenticated form).
     */
    private function customerFor(array $data, ?User $user): Customer
    {
        if ($user) {
            $own = Customer::query()->where('user_id', $user->getKey())->first();
            if ($own) {
                return $own;
            }
        }
        $email = Str::lower($data['email']);
        $customer = Customer::withTrashed()->where('email', $email)->lockForUpdate()->first();
        if ($customer?->trashed()) {
            $customer->restore();
        }

        return $customer ?? $this->customers->create([
            'first_name' => $data['first_name'],
            'last_name' => $data['last_name'],
            'email' => $email,
            'phone' => $data['phone'] ?? null,
            // A guest's choice only sets the language of a new record, never an existing one.
            'locale' => Locales::validFor($this->context->require(), $data['locale'] ?? null),
            'source' => 'website',
        ]);
    }

    private function nextReference(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $suffix = '';
            for ($i = 0; $i < 6; $i++) {
                $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $reference = 'BK-'.now()->format('ym').'-'.$suffix;
        } while (Booking::withTrashed()->where('reference', $reference)->exists());

        return $reference;
    }
}
