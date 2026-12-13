<?php

namespace Tests\Feature\Owner\Login;

use App\Enums\StaffPosition;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorStaff;
use App\Notifications\VendorResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\Support\Fixtures\CreatesClientBookingData;
use Tests\TestCase;

class OwnerLoginTest extends TestCase
{
    use CreatesClientBookingData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
        $this->freezeTime();
    }

    /** @return array{Vendor, User} */
    private function owner(): array
    {
        $vendor = $this->createVendor();
        app('vendor.context')->set($vendor);
        URL::defaults(['subdomain' => $vendor->slug]);
        $owner = User::factory()->create([
            'role_id' => Role::firstOrCreate(['name' => 'owner'])->id,
            'password' => 'OldOwnerPass123', 'remember_token' => 'old-token',
        ]);
        VendorStaff::create(['user_id' => $owner->id, 'vendor_id' => $vendor->id, 'position' => StaffPosition::Owner]);

        return [$vendor, $owner];
    }

    public function test_owner_login_tc_log_001_domain_lookup_redirects_to_vendor_subdomain_login(): void
    {
        [$vendor] = $this->owner();

        Livewire::test('vendor.auth.domain')
            ->set('vendor_name', $vendor->name)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect(route('vendor.login', ['subdomain' => $vendor->slug]));
    }

    public function test_owner_login_tc_log_003_reset_link_changes_hash_and_allows_new_password_login(): void
    {
        [$vendor, $owner] = $this->owner();
        Notification::fake();
        $oldHash = $owner->password;
        Livewire::test('vendor.auth.forgot-password')->set('email', $owner->email)
            ->call('sendResetLink')->assertHasNoErrors()
            ->assertDispatched('toast-show', dataset: ['variant' => 'success']);
        $token = null;
        Notification::assertSentTo($owner, VendorResetPassword::class, function (VendorResetPassword $notification) use ($vendor, $owner, &$token): bool {
            $token = $notification->token;
            $this->assertSame(route('vendor.password.reset', ['subdomain' => $vendor->slug, 'token' => $token, 'email' => $owner->email]), $notification->toMail($owner)->actionUrl);
            $this->assertTrue(Password::broker('vendors')->tokenExists($owner, $token));
            $this->assertNotSame($token, DB::table('password_reset_tokens')->where('email', $owner->email)->value('token'));

            return true;
        });

        Livewire::test('vendor.auth.reset-password', ['token' => $token])
            ->set('email', $owner->email)->set('password', 'NewOwnerPass123')
            ->set('password_confirmation', 'NewOwnerPass123')->call('resetPassword')
            ->assertHasNoErrors()->assertRedirect(route('vendor.login'));
        $this->assertSame('Password berhasil diperbarui. Silakan masuk dengan password baru.', session('vendor_password_reset_success'));
        $owner->refresh();
        $this->assertNotSame($oldHash, $owner->password);
        $this->assertTrue(Hash::check('NewOwnerPass123', $owner->password));
        $this->assertFalse(Hash::check('OldOwnerPass123', $owner->password));
        $this->assertNotSame('old-token', $owner->remember_token);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => $owner->email]);
        Livewire::test('vendor.auth.login')->set('identifier', $owner->email)->set('password', 'OldOwnerPass123')
            ->call('login')->assertHasErrors(['identifier']);
        $this->assertGuest('vendor');
        Livewire::test('vendor.auth.login')->set('identifier', $owner->email)->set('password', 'NewOwnerPass123')
            ->call('login')->assertHasNoErrors()->assertRedirect(route('vendor.admin.dashboard'));
        $this->assertAuthenticatedAs($owner, 'vendor');
    }

    public function test_owner_login_tc_log_003_invalid_and_reused_tokens_cannot_change_password(): void
    {
        [, $owner] = $this->owner();
        $oldHash = $owner->password;
        Livewire::test('vendor.auth.reset-password', ['token' => 'invalid-token'])
            ->set('email', $owner->email)->set('password', 'NewOwnerPass123')
            ->set('password_confirmation', 'NewOwnerPass123')->call('resetPassword')->assertHasErrors(['email']);
        $this->assertSame($oldHash, $owner->fresh()->password);
        $token = Password::broker('vendors')->createToken($owner);
        $form = Livewire::test('vendor.auth.reset-password', ['token' => $token])->set('email', $owner->email);
        $form->set('password', 'NewOwnerPass123')->set('password_confirmation', 'NewOwnerPass123')->call('resetPassword')->assertHasNoErrors();
        $newHash = $owner->fresh()->password;
        $form->set('password', 'AnotherOwner123')->set('password_confirmation', 'AnotherOwner123')->call('resetPassword')->assertHasErrors(['email']);
        $this->assertSame($newHash, $owner->fresh()->password);
    }

    public function test_owner_login_tc_log_004_logout_invalidates_session_and_rejects_protected_access(): void
    {
        [$vendor, $owner] = $this->owner();
        $base = 'http://'.$vendor->slug.'.'.config('app.domain');
        $this->actingAs($owner, 'vendor')->withSession(['owner_marker' => 'private']);
        $oldSessionId = session()->getId();

        $this->post($base.'/logout')->assertRedirect($base.'/login');

        $this->assertGuest('vendor');
        $this->assertNull(session('owner_marker'));
        $this->assertNotSame($oldSessionId, session()->getId());
        Auth::forgetGuards();
        $this->get($base.'/admin')->assertRedirect($base.'/login');
    }

    public function test_owner_login_tc_log_005_empty_and_unknown_domains_stay_on_lookup_form(): void
    {
        Livewire::test('vendor.auth.domain')->set('vendor_name', '')->call('submit')
            ->assertHasErrors(['vendor_name' => 'required'])->assertSee('Nama mitra wajib diisi.')->assertNoRedirect();
        Livewire::test('vendor.auth.domain')->set('vendor_name', 'klinik-tidak-ada-999')->call('submit')
            ->assertHasErrors(['vendor_name'])->assertSee('Domain mitra tidak ditemukan')->assertNoRedirect();
        $this->assertGuest('vendor');
    }

    public function test_owner_login_tc_log_007_sixth_attempt_is_blocked_until_sixty_seconds_expire(): void
    {
        [, $owner] = $this->owner();
        $form = Livewire::test('vendor.auth.login')->set('identifier', $owner->email)->set('password', 'WrongPassword123');
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $form->call('login')->assertHasErrors(['identifier'])->assertSet('retryAfter', 0);
            $this->assertGuest('vendor');
        }
        $form->set('password', 'OldOwnerPass123')->call('login')->assertSet('retryAfter', 60)->assertNoRedirect();
        $this->assertGuest('vendor');
        $this->travel(59)->seconds();
        $form->call('login')->assertSet('retryAfter', 1)->assertNoRedirect();
        $this->assertGuest('vendor');
        $this->travel(2)->seconds();
        $form->call('login')->assertHasNoErrors()->assertRedirect(route('vendor.admin.dashboard'));
        $this->assertAuthenticatedAs($owner, 'vendor');
    }

    public function test_owner_login_tc_log_009_enforces_guest_redirect_cross_role_guard_and_inactive_vendor(): void
    {
        [$vendor, $owner] = $this->owner();
        $base = 'http://'.$vendor->slug.'.'.config('app.domain');
        $mainDomain = 'http://'.config('app.domain');

        // 1. Guest accessing /{subdomain}/admin redirected to /{subdomain}/login
        $this->get($base.'/admin')->assertRedirect($base.'/login');

        // 2. Owner accessing /super-admin/dashboard is rejected (redirect on vendor guard, 403 on web guard)
        $this->actingAs($owner, 'vendor')
            ->get($mainDomain.'/super-admin/dashboard')
            ->assertRedirect(route('super_admin.login'));
        $this->actingAs($owner, 'web')
            ->get($mainDomain.'/super-admin/dashboard')
            ->assertForbidden();

        // 3. Pending vendor redirected to /payment/subscription
        $pendingVendor = $this->createVendor(['status_verification' => 'pending', 'status_subscription' => 'inactive']);
        $pendingOwner = User::factory()->create([
            'role_id' => Role::firstOrCreate(['name' => 'owner'])->id,
            'password' => 'OwnerPass123',
        ]);
        VendorStaff::create([
            'user_id' => $pendingOwner->id,
            'vendor_id' => $pendingVendor->id,
            'position' => StaffPosition::Owner,
        ]);
        $pendingBase = 'http://'.$pendingVendor->slug.'.'.config('app.domain');
        $this->actingAs($pendingOwner, 'vendor')
            ->get($pendingBase.'/admin')
            ->assertRedirect($pendingBase.'/payment/subscription');

        // 4. Approved but inactive subscription vendor redirected to /payment/subscription
        $inactiveVendor = $this->createVendor(['status_verification' => 'approved', 'status_subscription' => 'inactive']);
        $inactiveOwner = User::factory()->create([
            'role_id' => Role::firstOrCreate(['name' => 'owner'])->id,
            'password' => 'OwnerPass123',
        ]);
        VendorStaff::create([
            'user_id' => $inactiveOwner->id,
            'vendor_id' => $inactiveVendor->id,
            'position' => StaffPosition::Owner,
        ]);
        $inactiveBase = 'http://'.$inactiveVendor->slug.'.'.config('app.domain');
        $this->actingAs($inactiveOwner, 'vendor')
            ->get($inactiveBase.'/admin')
            ->assertRedirect($inactiveBase.'/payment/subscription');
    }
}
