<?php

namespace Tests\Browser\Vendor;

use App\Enums\StaffPosition;
use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorOperatingHour;
use App\Models\VendorStaff;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class OwnerManageStaffDuskTest extends DuskTestCase
{
    private Vendor $vendor;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $uniqueSuffix = uniqid();
        $this->vendor = Vendor::factory()->create([
            'name' => 'PawPaw Staff Clinic '.$uniqueSuffix,
            'slug' => 'pawpaw-staff-'.$uniqueSuffix,
            'status_verification' => VendorVerificationStatus::Approved->value,
            'status_subscription' => VendorSubscriptionStatus::Active->value,
            'subscription_expired_at' => now()->addMonth(),
        ]);

        VendorOperatingHour::factory()->create([
            'vendor_id' => $this->vendor->id,
            'day_of_week' => now()->dayOfWeekIso - 1,
            'open_time' => '08:00:00',
            'close_time' => '20:00:00',
            'is_closed' => false,
        ]);

        $ownerRole = Role::firstOrCreate(['name' => 'owner']);
        $this->owner = User::factory()->create([
            'name' => 'Owner Amanda Dusk',
            'email' => 'owner.staff.'.$uniqueSuffix.'@pawpaw.com',
            'phone_number' => '0812'.fake()->unique()->numerify('########'),
            'password' => bcrypt('password123'),
            'role_id' => $ownerRole->id,
        ]);

        VendorStaff::create([
            'vendor_id' => $this->vendor->id,
            'user_id' => $this->owner->id,
            'position' => StaffPosition::Owner,
        ]);
    }

    public function test_owner_can_view_manage_staff_page(): void
    {
        $this->browse(function (Browser $browser) {
            $loginUrl = 'http://'.$this->vendor->slug.'.localhost:8000/login';
            $staffUrl = 'http://'.$this->vendor->slug.'.localhost:8000/admin/manage-staff';

            $browser->visit($loginUrl)
                ->waitFor('input[wire\\:model="identifier"]')
                ->type('input[wire\\:model="identifier"]', $this->owner->email)
                ->type('input[wire\\:model="password"]', 'password123')
                ->press('Masuk')
                ->waitForText('Dashboard Owner')
                ->visit($staffUrl)
                ->waitForText('Kelola Staff')
                ->assertSee('Kelola Staff')
                ->assertSee('Belum ada staff Front Office');
        });
    }

    public function test_owner_can_open_and_close_staff_form(): void
    {
        $this->browse(function (Browser $browser) {
            $loginUrl = 'http://'.$this->vendor->slug.'.localhost:8000/login';
            $staffUrl = 'http://'.$this->vendor->slug.'.localhost:8000/admin/manage-staff';

            $browser->visit($loginUrl)
                ->waitFor('input[wire\\:model="identifier"]')
                ->type('input[wire\\:model="identifier"]', $this->owner->email)
                ->type('input[wire\\:model="password"]', 'password123')
                ->press('Masuk')
                ->waitForText('Dashboard Owner')
                ->visit($staffUrl)
                ->waitForText('Kelola Staff')
                ->press('+ Tambah Staff Front Office')
                ->waitForText('Nama Lengkap')
                ->assertSee('Nama Lengkap')
                ->assertSee('Email')
                ->assertSee('Nomor Telepon')
                ->assertSee('Password')
                ->press('Tutup Form')
                ->waitUntilMissingText('Nama Lengkap')
                ->assertSee('+ Tambah Staff Front Office');
        });
    }
}
