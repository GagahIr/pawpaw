<?php

namespace Tests\Browser\Owner;

use Tests\Support\Browser\OwnerBookingTestCase;

class BookingPetHotelTest extends OwnerBookingTestCase
{
    protected const string CODE = 'HTL';

    protected const string PATH = 'booking-pet-hotel';

    protected const string COMPONENT = 'pet-hotel-bookings-table';
}
