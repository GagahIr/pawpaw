<?php

namespace Tests\Support\Fixtures;

use App\Enums\StaffPosition;
use App\Models\Role;
use App\Models\User;
use App\Models\VendorStaff;

trait CreatesOwnerManagementData
{
    use CreatesClientBookingData;

    /** @return array<string, mixed> */
    public function createOwnerManagementFixture(bool $withBookings = true): array
    {
        $vendor = $this->createVendor();
        $client = $this->createClientUser(['name' => 'Amanda Dashboard', 'password' => 'Passw0rd123']);
        $staff = [];
        foreach (['owner' => StaffPosition::Owner, 'front_office' => StaffPosition::FrontOffice] as $role => $position) {
            $staff[$role] = User::factory()->create([
                'role_id' => Role::firstOrCreate(['name' => $role])->id, 'password' => 'Passw0rd123',
            ]);
            VendorStaff::create(['user_id' => $staff[$role]->id, 'vendor_id' => $vendor->id, 'position' => $position]);
        }
        $this->openEveryDay($vendor, '09:00:00', '17:00:00');
        $services = [];
        foreach (['Clinic' => 100000, 'Grooming' => 120000, 'Pet Hotel' => 90000] as $category => $price) {
            $services[$category] = $this->addService($vendor, $category, [[
                'name' => $category.' Prioritas Owner', 'price' => $price,
                'duration' => $category === 'Pet Hotel' ? 1440 : 60, 'capacity' => 3,
            ]]);
        }
        $bookings = [];
        if ($withBookings) {
            foreach ([['Clinic', 'completed'], ['Clinic', 'completed'], ['Grooming', 'completed'],
                ['Pet Hotel', 'completed'], ['Clinic', 'pending'], ['Grooming', 'confirmed'],
                ['Clinic', 'cancelled'], ['Grooming', 'rejected']] as $index => [$category, $status]) {
                $date = now()->startOfMonth()->addDays($index);
                $item = $services[$category]->vendorServiceItems->first();
                $bookings[] = $category === 'Pet Hotel'
                    ? $this->createPetHotelBooking($client, $item, $date, $date->copy()->addDay(), $status)
                    : $this->createAppointment($client, $item, $date, 600, $status, $category === 'Grooming' ? 'grooming' : 'clinic');
            }
            $this->createAppointment($client, $services['Clinic']->vendorServiceItems->first(), now()->subMonthNoOverflow()->startOfMonth()->addDays(9), 600, 'completed');
        }

        return ['vendor' => $vendor, 'owner' => $staff['owner'], 'frontOffice' => $staff['front_office'],
            'client' => $client, 'services' => $services, 'bookings' => $bookings];
    }
}
