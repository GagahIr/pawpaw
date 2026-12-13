<?php

namespace Tests\Support\Fixtures;

trait CreatesOwnerWorkflowData
{
    use CreatesOwnerManagementData;

    /** @return array<string, mixed> */
    public function createOwnerWorkflowFixture(): array
    {
        $data = $this->createOwnerManagementFixture(false);
        foreach ($data['services'] as $category => $service) {
            $service->vendorServiceItems()->create([
                'name' => $category.' Tanpa Booking', 'price' => 75000,
                'duration' => $category === 'Pet Hotel' ? 1440 : 60, 'capacity' => 3,
            ]);
        }
        $records = [];
        foreach (['pending' => 'Amanda Pending', 'confirmed' => 'Bima Confirmed', 'completed' => 'Citra Completed', 'rejected' => 'Dina Rejected', 'cancelled' => 'Eka Cancelled'] as $status => $name) {
            $client = $this->createClientUser(['name' => $name, 'password' => 'Passw0rd123']);
            if ($status === 'confirmed') {
                $client->update(['phone_number' => '0812'.str_pad((string) $data['vendor']->id, 8, '0', STR_PAD_LEFT)]);
            }
            foreach (['Clinic' => 'CLI', 'Pet Hotel' => 'HTL', 'Grooming' => 'GRM'] as $category => $code) {
                $item = $data['services'][$category]->vendorServiceItems->first();
                $date = $status === 'pending' ? now()->addDays(3) : now()->subDays(4);
                $booking = $category === 'Pet Hotel'
                    ? $this->createPetHotelBooking($client, $item, $date, $date->copy()->addDays(2), $status)
                    : $this->createAppointment($client, $item, $date, 600, $status, $category === 'Grooming' ? 'grooming' : 'clinic');
                $records[$code][$status] = $booking;
            }
        }
        $data['records'] = $records;

        return $data;
    }
}
