<?php

namespace Tests\Support\Fixtures;

use App\Enums\StaffPosition;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorPayment;
use App\Models\VendorStaff;
use Illuminate\Support\Str;

trait CreatesSuperAdminData
{
    use CreatesClientBookingData;

    public function superAdminUser(string $role = 'super_admin', array $attributes = []): User
    {
        return User::factory()->create(array_replace([
            'role_id' => Role::firstOrCreate(['name' => $role])->id,
            'password' => 'SuperPass123', 'phone_number' => fake()->unique()->numerify('08##########'),
        ], $attributes));
    }

    public function superAdminFixture(): array
    {
        $admin = $this->superAdminUser(attributes: ['name' => 'Administrator Sistem']);
        $vendor = $this->createVendor(['name' => 'Klinik Admin '.strtolower(Str::random(8))]);
        $pending = Vendor::factory()->create(['name' => 'Mitra Menunggu '.strtolower(Str::random(8)),
            'status_verification' => 'pending', 'status_subscription' => 'inactive']);
        $expired = $this->createVendor(['status_subscription' => 'active', 'subscription_expired_at' => now()->subDay()]);
        $client = $this->createClientUser(['name' => 'Amanda Admin Client', 'username' => 'amanda_'.strtolower(Str::random(8)), 'password' => 'ClientPass123']);
        $staff = $this->superAdminUser('front_office', ['name' => 'Bima Admin Staff', 'username' => 'bima_'.strtolower(Str::random(8))]);
        VendorStaff::create(['vendor_id' => $vendor->id, 'user_id' => $staff->id, 'position' => StaffPosition::FrontOffice]);
        Role::firstOrCreate(['name' => 'owner']);
        foreach ([['success', 150000, now()->startOfMonth()->addDay()], ['success', 250000, now()->startOfMonth()->addDays(2)],
            ['failed', 900000, now()->startOfMonth()->addDays(2)], ['success', 100000, now()->subMonthNoOverflow()->startOfMonth()->addDay()]] as [$status, $amount, $date]) {
            $payment = VendorPayment::create(['vendor_id' => $vendor->id, 'midtrans_order_id' => 'test-'.Str::uuid(),
                'amount' => $amount, 'status' => $status, 'paid_at' => $status === 'success' ? $date : null]);
            $payment->forceFill(['created_at' => $date, 'updated_at' => $date])->save();
        }
        foreach (['Clinic', 'Grooming', 'Pet Hotel'] as $category) {
            $service = $this->addService($vendor, $category);
            $date = now()->startOfMonth()->addDays(2);
            if ($category === 'Pet Hotel') {
                $this->createPetHotelBooking($client, $service->vendorServiceItems->first(), $date, $date->copy()->addDays(2), 'confirmed');
            } else {
                $this->createAppointment($client, $service->vendorServiceItems->first(), $date, 600, 'completed', $category === 'Grooming' ? 'grooming' : 'clinic');
            }
        }

        return compact('admin', 'vendor', 'pending', 'expired', 'client', 'staff');
    }
}
