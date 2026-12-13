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

    /**
     * Dedicated fixture for Manage Transaction, Manage Mitra, and Verification Mitra suites.
     *
     * @return array<string, mixed>
     */
    public function superAdminOperationsFixture(): array
    {
        $suffix = strtolower(Str::random(6));
        $admin = $this->superAdminUser(attributes: ['name' => 'Administrator Sistem']);
        $vendor = $this->createVendor([
            'name' => 'Klinik Mitra Utama '.$suffix,
            'email' => 'mitra-utama-'.$suffix.'@example.test',
            'contact' => '0812'.random_int(10000000, 99999999),
            'address' => 'Jl. Ijen No. 10, Malang',
            'latitude' => '-7.9778',
            'longitude' => '112.6349',
            'description' => 'Klinik hewan lengkap dan modern.',
            'status_verification' => 'approved',
            'status_subscription' => 'active',
        ]);
        $this->openEveryDay($vendor);

        $owner = $this->superAdminUser('owner', [
            'name' => 'Owner Mitra Utama',
            'username' => 'owner_utama_'.$suffix,
            'email' => 'owner-utama-'.$suffix.'@example.test',
            'password' => 'OwnerPass123',
        ]);
        VendorStaff::create(['vendor_id' => $vendor->id, 'user_id' => $owner->id, 'position' => StaffPosition::Owner]);

        $frontOffice = $this->superAdminUser('front_office', [
            'name' => 'Front Office Utama',
            'username' => 'fo_utama_'.$suffix,
            'email' => 'fo-utama-'.$suffix.'@example.test',
            'password' => 'OwnerPass123',
        ]);
        VendorStaff::create(['vendor_id' => $vendor->id, 'user_id' => $frontOffice->id, 'position' => StaffPosition::FrontOffice]);

        $services = [];
        foreach (['Clinic' => 150000, 'Grooming' => 95000, 'Pet Hotel' => 120000] as $category => $price) {
            $services[$category] = $this->addService($vendor, $category, [[
                'name' => $category.' Utama '.$suffix,
                'price' => $price,
                'duration' => 60,
                'capacity' => 3,
            ]]);
        }

        $otherVendor = $this->createVendor([
            'name' => 'Klinik Mitra Kedua '.$suffix,
            'email' => 'mitra-kedua-'.$suffix.'@example.test',
            'contact' => '0813'.random_int(10000000, 99999999),
            'status_verification' => 'approved',
            'status_subscription' => 'suspended',
        ]);
        $this->addService($otherVendor, 'Clinic');

        $pendingVendor = Vendor::factory()->create([
            'name' => 'Pawtner Vet Malang '.$suffix,
            'slug' => 'pawtner-vet-malang-'.$suffix,
            'email' => 'pawtner-'.$suffix.'@example.test',
            'contact' => '0814'.random_int(10000000, 99999999),
            'status_verification' => 'pending',
            'status_subscription' => 'inactive',
        ]);
        $pendingOwner = $this->superAdminUser('owner', [
            'name' => 'Owner Pawtner Pending',
            'username' => 'owner_pawtner_'.$suffix,
            'email' => 'owner-pawtner-'.$suffix.'@example.test',
            'password' => 'OwnerPass123',
        ]);
        VendorStaff::create(['vendor_id' => $pendingVendor->id, 'user_id' => $pendingOwner->id, 'position' => StaffPosition::Owner]);
        $this->addService($pendingVendor, 'Clinic');

        $pendingSuspendedVendor = Vendor::factory()->create([
            'name' => 'Klinik Antrean Suspended '.$suffix,
            'slug' => 'klinik-antrean-suspended-'.$suffix,
            'email' => 'antrean-susp-'.$suffix.'@example.test',
            'contact' => '0815'.random_int(10000000, 99999999),
            'status_verification' => 'pending',
            'status_subscription' => 'suspended',
        ]);

        $rejectedVendor = Vendor::factory()->create([
            'name' => 'Klinik Ditolak '.$suffix,
            'slug' => 'klinik-ditolak-'.$suffix,
            'email' => 'ditolak-'.$suffix.'@example.test',
            'contact' => '0816'.random_int(10000000, 99999999),
            'status_verification' => 'rejected',
            'status_subscription' => 'inactive',
        ]);

        $now = now()->startOfMinute();
        $paymentSpecs = [
            'settlement' => [$vendor, 'VENDOR-SETTLE-'.strtoupper($suffix), 'midtrans-tx-settle-'.$suffix, 199000, 'settlement', $now->copy()->subMinutes(10), $now->copy()->subMinutes(10), ['payment_type' => 'qris', 'transaction_status' => 'settlement', 'acquirer' => 'gopay']],
            'pending' => [$pendingVendor, 'VENDOR-PEND-'.strtoupper($suffix), 'midtrans-tx-pend-'.$suffix, 199000, 'pending', null, $now->copy()->subHours(2), ['payment_type' => 'bank_transfer', 'transaction_status' => 'pending']],
            'capture' => [$otherVendor, 'VENDOR-CAPT-'.strtoupper($suffix), 'midtrans-tx-capt-'.$suffix, 250000, 'capture', $now->copy()->subHours(4), $now->copy()->subHours(4), ['payment_type' => 'credit_card', 'transaction_status' => 'capture']],
            'expire' => [$otherVendor, 'VENDOR-EXP-'.strtoupper($suffix), 'midtrans-tx-exp-'.$suffix, 199000, 'expire', null, $now->copy()->subDay(), ['payment_type' => 'bank_transfer', 'transaction_status' => 'expire']],
        ];
        $payments = [];
        foreach ($paymentSpecs as $key => [$targetVendor, $orderId, $txId, $amount, $status, $paidAt, $createdAt, $details]) {
            $payment = VendorPayment::create([
                'vendor_id' => $targetVendor->id,
                'midtrans_order_id' => $orderId,
                'midtrans_transaction_id' => $txId,
                'amount' => $amount,
                'currency' => 'IDR',
                'status' => $status,
                'paid_at' => $paidAt,
                'payment_details' => $details,
            ]);
            $payment->forceFill(['created_at' => $createdAt, 'updated_at' => $createdAt])->save();
            $payments[$key] = $payment->fresh();
        }

        return compact(
            'suffix',
            'admin',
            'vendor',
            'owner',
            'frontOffice',
            'services',
            'otherVendor',
            'pendingVendor',
            'pendingOwner',
            'pendingSuspendedVendor',
            'rejectedVendor',
            'payments',
        );
    }
}
