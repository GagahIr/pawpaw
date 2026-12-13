<?php

namespace Tests\Browser\Owner;

use Tests\Support\Browser\OwnerBookingTestCase;

class BookingClinicTest extends OwnerBookingTestCase
{
    protected const string CODE = 'CLI';

    protected const string PATH = 'booking-clinic';

    protected const string COMPONENT = 'clinic-bookings-table';
}
