<?php

namespace App\Modules\Hotels\Services;

use App\Modules\Bookings\Contracts\ServiceDetailsHandler;
use App\Modules\Bookings\Support\Money;
use App\Modules\Hotels\Models\Hotel;
use App\Modules\Hotels\Models\HotelRoom;
use App\Modules\Hotels\Support\HotelCatalog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * A hotel stay request: one of the agency's listed hotels (optionally a room
 * category), or any hotel in a destination. The agency confirms availability
 * and price with the hotel and replies with a quotation.
 */
class HotelRequestDetails implements ServiceDetailsHandler
{
    public function normalize(?array $input, array $party, bool $public): ?array
    {
        if ($input === null) {
            if ($public) {
                throw ValidationException::withMessages(['details' => 'Enter your dates and where you would like to stay.']);
            }

            return null;
        }

        $today = now()->toDateString();
        $v = Validator::make($input, [
            'hotel_slug' => ['nullable', 'string', 'max:150'],
            'room_id' => ['nullable', 'integer'],
            'destination' => ['nullable', 'required_without:hotel_slug', 'string', 'max:150'],
            'check_in' => ['required', 'date_format:Y-m-d', ...($public ? ['after_or_equal:'.$today] : []), 'before_or_equal:'.now()->addYears(2)->toDateString()],
            'check_out' => ['required', 'date_format:Y-m-d', 'after:check_in'],
            'rooms' => ['required', 'integer', 'min:1', 'max:'.HotelService::MAX_ROOMS],
            'star_rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'board_basis' => ['nullable', Rule::in(array_keys(HotelCatalog::BOARD_BASIS))],
        ], [
            'destination.required_without' => 'Choose a hotel or tell us where you would like to stay.',
            'check_out.after' => 'Check-out must be after check-in.',
        ], ['check_in' => 'check-in date', 'check_out' => 'check-out date']);

        $hotel = null;
        $room = null;
        $v->after(function ($v) use ($input, $party, &$hotel, &$room) {
            if ($v->errors()->isNotEmpty()) {
                return;
            }
            $nights = (int) round(CarbonImmutable::parse($input['check_in'])->diffInDays(CarbonImmutable::parse($input['check_out'])));
            if ($nights > HotelService::MAX_NIGHTS) {
                $v->errors()->add('check_out', 'Stays of more than '.HotelService::MAX_NIGHTS.' nights need a separate request per period.');
            }
            if ((int) $input['rooms'] > $party['adults']) {
                $v->errors()->add('rooms', 'Each room needs at least one adult.');
            }
            if (filled($input['hotel_slug'] ?? null)) {
                $hotel = Hotel::query()->published()->where('slug', $input['hotel_slug'])->first();
                if (! $hotel) {
                    $v->errors()->add('hotel_slug', 'This hotel is not available.');

                    return;
                }
                if (filled($input['room_id'] ?? null)) {
                    $room = HotelRoom::query()->where('hotel_id', $hotel->getKey())->whereKey($input['room_id'])->first();
                    if (! $room || ! $room->bookable()) {
                        $v->errors()->add('room_id', 'This room is not available. Choose another room or leave it to the agency.');
                    } elseif (! $room->fits((int) $input['rooms'], $party['adults'], $party['children'])) {
                        $v->errors()->add('rooms', "{$room->name} sleeps up to {$room->max_adults} adults"
                            .($room->max_children ? " and {$room->max_children} children" : '').' per room. Add rooms or choose another room.');
                    }
                }
            } elseif (filled($input['room_id'] ?? null)) {
                $v->errors()->add('room_id', 'Choose the hotel for this room.');
            }
        });
        if ($v->fails()) {
            throw ValidationException::withMessages(collect($v->errors()->messages())->mapWithKeys(fn ($m, $k) => ["details.$k" => $m])->all());
        }

        $nights = (int) round(CarbonImmutable::parse($input['check_in'])->diffInDays(CarbonImmutable::parse($input['check_out'])));
        $rooms = (int) $input['rooms'];
        $details = [
            'check_in' => $input['check_in'], 'check_out' => $input['check_out'], 'nights' => (int) $nights, 'rooms' => $rooms,
            'hotel' => null, 'room' => null, 'destination' => null,
            'star_rating' => $input['star_rating'] ?? null, 'board_basis' => $input['board_basis'] ?? null, 'indicative' => null,
        ];
        if ($hotel) {
            $details['hotel'] = ['id' => $hotel->id, 'slug' => $hotel->slug, 'name' => $hotel->name, 'city' => $hotel->city,
                'country_code' => $hotel->country_code, 'star_rating' => $hotel->star_rating];
        } else {
            $details['destination'] = trim($input['destination']);
        }
        if ($room) {
            $details['room'] = ['id' => $room->id, 'name' => $room->name, 'board_basis' => $room->board_basis];
            $details['board_basis'] = $room->board_basis;
            if ($room->price_per_night !== null) {
                // The agency's own listed rate, stored for reference. The quotation sets the price.
                $details['indicative'] = [
                    'currency' => $hotel->currency, 'price_per_night' => $room->price_per_night,
                    'total' => Money::format(Money::toMinor($room->price_per_night) * $nights * $rooms),
                ];
            }
        }

        return [
            'details' => $details,
            'booking' => [
                'travel_date' => $input['check_in'],
                'return_date' => $input['check_out'],
                'destination_text' => mb_substr($hotel ? "{$hotel->name}, {$hotel->city}" : $details['destination'], 0, 200),
            ],
        ];
    }
}
