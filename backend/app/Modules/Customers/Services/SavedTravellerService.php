<?php

namespace App\Modules\Customers\Services;

use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Bookings\Models\Booking;
use App\Modules\Bookings\Models\BookingTraveller;
use App\Modules\Customers\Models\Customer;
use App\Modules\Customers\Models\Traveller;
use App\Support\Http\ApiException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * People a customer often books for, kept on their profile so traveller and
 * passport details need not be typed again. Passport numbers are encrypted
 * and are copied into a booking on the server: the browser only ever sees
 * them masked.
 */
class SavedTravellerService
{
    public const MAX = 20;

    /** Fields shared by saved and booking travellers. */
    private const FIELDS = ['title', 'first_name', 'last_name', 'date_of_birth', 'gender', 'nationality', 'passport_number', 'passport_expiry'];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return Collection<int, Traveller> */
    public function list(Customer $customer): Collection
    {
        return $customer->travellers()->orderBy('first_name')->orderBy('last_name')->get();
    }

    /** @param array<string, mixed> $data */
    public function create(Customer $customer, array $data): Traveller
    {
        return DB::transaction(function () use ($customer, $data) {
            Customer::query()->whereKey($customer->getKey())->lockForUpdate()->first();
            if ($customer->travellers()->count() >= self::MAX) {
                throw ApiException::conflict('You can save up to '.self::MAX.' travellers. Remove one first.', 'too_many_saved_travellers');
            }
            $traveller = $customer->travellers()->create($data);
            $this->audit->log('customer.traveller_saved', $traveller, [], ['name' => $traveller->first_name.' '.$traveller->last_name]);

            return $traveller;
        });
    }

    /** @param array<string, mixed> $data */
    public function update(Traveller $traveller, array $data): Traveller
    {
        $traveller->fill($data)->save();
        $this->audit->log('customer.traveller_updated', $traveller, [], ['fields' => array_keys($data)]);

        return $traveller;
    }

    public function delete(Traveller $traveller): void
    {
        $traveller->delete();
        $this->audit->log('customer.traveller_deleted', $traveller, ['name' => $traveller->first_name.' '.$traveller->last_name]);
    }

    /**
     * Rows that name a saved traveller ("saved_traveller_id") are completed from
     * that traveller: any field the row leaves out or empty is copied, passport
     * number included. Only the booking customer's own saved travellers qualify.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    public function fillFromSaved(Booking $booking, array $rows): array
    {
        return array_map(function (array $row) use ($booking) {
            $id = $row['saved_traveller_id'] ?? null;
            unset($row['saved_traveller_id']);
            if ($id === null) {
                return $row;
            }
            $saved = $booking->customer_id === null ? null
                : Traveller::query()->where('customer_id', $booking->customer_id)->whereKey((int) $id)->first();
            if (! $saved) {
                throw ApiException::notFound('Saved traveller not found.');
            }
            foreach (self::FIELDS as $field) {
                if (! isset($row[$field]) || $row[$field] === '') {
                    $value = $saved->getAttribute($field);
                    if ($value !== null) {
                        $row[$field] = $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value;
                    }
                }
            }

            return $row;
        }, $rows);
    }

    /**
     * Saves a booking's travellers to the customer's profile: a traveller with
     * the same name and date of birth is updated, others are added (up to the limit).
     *
     * @return int how many were added or updated
     */
    public function saveFromBooking(Customer $customer, Booking $booking): int
    {
        return DB::transaction(function () use ($customer, $booking) {
            Customer::query()->whereKey($customer->getKey())->lockForUpdate()->first();
            $saved = $customer->travellers()->get();
            $count = 0;
            foreach ($booking->travellers()->get() as $t) {
                /** @var BookingTraveller $t */
                $match = $saved->first(fn (Traveller $s) => mb_strtolower($s->first_name) === mb_strtolower($t->first_name)
                    && mb_strtolower($s->last_name) === mb_strtolower($t->last_name)
                    && $s->date_of_birth?->toDateString() === $t->date_of_birth?->toDateString());
                $values = array_filter(
                    collect(self::FIELDS)->mapWithKeys(fn ($f) => [$f => $t->getAttribute($f)])->all(),
                    fn ($v) => $v !== null && $v !== '',
                );
                if ($match) {
                    $match->fill($values)->save();
                } elseif ($saved->count() < self::MAX) {
                    $saved->push($customer->travellers()->create($values));
                } else {
                    continue;
                }
                $count++;
            }
            if ($count > 0) {
                $this->audit->log('customer.travellers_saved_from_booking', $booking, [], ['count' => $count]);
            }

            return $count;
        });
    }
}
