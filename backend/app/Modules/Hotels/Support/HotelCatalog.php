<?php

namespace App\Modules\Hotels\Support;

/** Fixed vocabularies for hotel listings, so filters and labels stay consistent. */
final class HotelCatalog
{
    public const PROPERTY_TYPES = [
        'hotel' => 'Hotel', 'resort' => 'Resort', 'apartment' => 'Serviced apartment', 'guest_house' => 'Guest house',
        'hostel' => 'Hostel', 'villa' => 'Villa', 'lodge' => 'Lodge',
    ];

    public const BOARD_BASIS = [
        'room_only' => 'Room only', 'breakfast' => 'Bed & breakfast', 'half_board' => 'Half board',
        'full_board' => 'Full board', 'all_inclusive' => 'All inclusive',
    ];

    public const AVAILABILITY = [
        'available' => 'Available', 'limited' => 'Limited availability', 'on_request' => 'On request', 'sold_out' => 'Not available',
    ];

    public const AMENITIES = [
        'wifi' => 'Free Wi-Fi', 'parking' => 'Parking', 'airport_shuttle' => 'Airport shuttle', 'pool' => 'Swimming pool',
        'gym' => 'Fitness centre', 'spa' => 'Spa', 'restaurant' => 'Restaurant', 'bar' => 'Bar', 'room_service' => 'Room service',
        'reception_24h' => '24-hour reception', 'air_conditioning' => 'Air conditioning', 'family_rooms' => 'Family rooms',
        'non_smoking' => 'Non-smoking rooms', 'accessible' => 'Accessible rooms', 'business_centre' => 'Business centre',
        'meeting_rooms' => 'Meeting rooms', 'laundry' => 'Laundry', 'beach_access' => 'Beach access', 'prayer_room' => 'Prayer room',
        'halal_food' => 'Halal food', 'kitchen' => 'Kitchen', 'tv' => 'TV', 'minibar' => 'Minibar', 'safe' => 'In-room safe',
        'balcony' => 'Balcony', 'sea_view' => 'Sea view', 'bathtub' => 'Bathtub', 'workspace' => 'Workspace',
    ];
}
