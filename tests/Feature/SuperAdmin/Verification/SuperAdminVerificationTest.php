<?php

namespace Tests\Feature\SuperAdmin\Verification;

use App\Enums\VendorVerificationStatus;
use App\Livewire\SuperAdmin\Datatables\VendorVerificationsTable;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\Fixtures\CreatesSuperAdminData;
use Tests\TestCase;

class SuperAdminVerificationTest extends TestCase
{
    use CreatesSuperAdminData;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        $this->withoutVite();
    }

    /** @return array<string, mixed> */
    private function fixture(): array
    {
        $data = $this->superAdminOperationsFixture();
        $this->actingAs($data['admin'], 'web');

        return $data;
    }

    public function test_super_admin_verification_tc_verif_001_queue_lists_only_pending_with_search_and_subscription_filter(): void
    {
        $data = $this->fixture();

        $this->get(route('super_admin.verification_vendors'))
            ->assertOk()
            ->assertSee('Verifikasi Mitra');

        Livewire::test(VendorVerificationsTable::class)
            ->assertSee($data['pendingVendor']->name)
            ->assertSee($data['pendingSuspendedVendor']->name)
            ->assertDontSee($data['vendor']->name)
            ->assertDontSee($data['rejectedVendor']->name)
            ->set('search', 'Pawtner')
            ->assertSee($data['pendingVendor']->name)
            ->assertDontSee($data['pendingSuspendedVendor']->name)
            ->set('search', '')
            ->set('filters.select.status_subscription', 'suspended')
            ->assertSee($data['pendingSuspendedVendor']->name)
            ->assertDontSee($data['pendingVendor']->name);
    }

    public function test_super_admin_verification_tc_verif_002_approving_pending_vendor_via_toggle_and_modal_updates_database(): void
    {
        $data = $this->fixture();
        $pending = $data['pendingVendor'];
        $secondPending = $data['pendingSuspendedVendor'];

        Livewire::test(VendorVerificationsTable::class)
            ->call('onUpdatedToggleable', (string) $pending->id, 'status_verification', '1')
            ->assertDispatched('toast-show', dataset: ['variant' => 'success']);

        $this->assertSame(VendorVerificationStatus::Approved, $pending->fresh()->status_verification);
        Livewire::test(VendorVerificationsTable::class)
            ->assertDontSee($pending->name)
            ->assertSee($secondPending->name);

        Livewire::test('super_admin.verification_vendor.verification-vendor')
            ->call('openVerifyConfirm', $secondPending->id, $secondPending->name)
            ->assertSet('verifyingVendorId', $secondPending->id)
            ->call('confirmVerification')
            ->assertDispatched('toast-show', dataset: ['variant' => 'success'])
            ->assertDispatched('pg:eventRefresh-VendorVerificationsTable')
            ->assertSet('verifyingVendorId', null);

        $this->assertSame(VendorVerificationStatus::Approved, $secondPending->fresh()->status_verification);
        Livewire::test(VendorVerificationsTable::class)->assertDontSee($secondPending->name);
    }

    private function payButtonIsDisabled(string $html): bool
    {
        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        $nodes = $xpath->query('//button[contains(@*, "createPayment") or contains(normalize-space(.), "Bayar Sekarang")]');
        $this->assertNotFalse($nodes);
        $this->assertGreaterThan(0, $nodes->length, 'Tombol Bayar Sekarang harus tampil pada halaman pembayaran langganan.');

        /** @var \DOMElement $button */
        $button = $nodes->item(0);

        return $button->hasAttribute('disabled');
    }

    public function test_super_admin_verification_tc_verif_003_approved_vendor_unlocks_owner_subscription_payment_page(): void
    {
        $data = $this->fixture();
        $pending = $data['pendingVendor'];
        $url = 'http://'.$pending->slug.'.localhost/payment/subscription';

        $beforeResponse = $this->actingAs($data['pendingOwner'], 'vendor')->get($url);
        $beforeResponse->assertOk()
            ->assertSee('Menunggu verifikasi')
            ->assertSee('Bayar Sekarang');
        $beforeHasDisabled = $this->payButtonIsDisabled($beforeResponse->getContent());

        $this->actingAs($data['admin'], 'web');
        Livewire::test('super_admin.verification_vendor.verification-vendor')
            ->call('openVerifyConfirm', $pending->id, $pending->name)
            ->call('confirmVerification');
        $this->assertSame(VendorVerificationStatus::Approved, $pending->fresh()->status_verification);

        $afterResponse = $this->actingAs($data['pendingOwner'], 'vendor')->get($url);
        $afterResponse->assertOk()
            ->assertDontSee('Menunggu verifikasi')
            ->assertSee('Bayar Sekarang');
        $this->assertFalse($this->payButtonIsDisabled($afterResponse->getContent()), 'Tombol Bayar Sekarang harus aktif setelah mitra disetujui.');
        $this->assertTrue($beforeHasDisabled, 'Tombol Bayar Sekarang harus disabled saat status verifikasi mitra masih pending.');
    }

    public function test_super_admin_verification_tc_verif_004_cancel_confirmation_keeps_pending_and_empty_search_stays_clean(): void
    {
        $data = $this->fixture();
        $pending = $data['pendingVendor'];

        Livewire::test('super_admin.verification_vendor.verification-vendor')
            ->call('openVerifyConfirm', $pending->id, $pending->name)
            ->assertSet('verifyingVendorId', $pending->id)
            ->assertSee($pending->name)
            ->assertSee('Batal');

        $this->assertSame(VendorVerificationStatus::Pending, $pending->fresh()->status_verification);

        Livewire::test(VendorVerificationsTable::class)
            ->set('search', 'MitraTidakAda999')
            ->assertDontSee($pending->name)
            ->assertDontSee($data['pendingSuspendedVendor']->name);
    }

    public function test_super_admin_verification_tc_verif_005_missing_id_is_ignored_safely_and_rejection_works_via_manage_mitra(): void
    {
        $data = $this->fixture();
        $statusesBefore = Vendor::query()->orderBy('id')->pluck('status_verification', 'id')
            ->map(fn ($status): ?string => $status?->value)->all();

        Livewire::test(VendorVerificationsTable::class)
            ->call('onUpdatedToggleable', '999999', 'status_verification', '1')
            ->assertOk();

        Livewire::test('super_admin.verification_vendor.verification-vendor')
            ->set('verifyingVendorId', 999999)
            ->call('confirmVerification')
            ->assertOk()
            ->assertSet('verifyingVendorId', null);

        $statusesAfter = Vendor::query()->orderBy('id')->pluck('status_verification', 'id')
            ->map(fn ($status): ?string => $status?->value)->all();
        $this->assertSame($statusesBefore, $statusesAfter);

        // Verification page has no direct reject action; rejection is performed through Manage Mitra.
        $this->get(route('super_admin.verification_vendors'))
            ->assertOk()
            ->assertDontSee('Tolak');

        Livewire::test('super_admin.manage_vendor.manage-vendor')
            ->call('editVendor', $data['pendingVendor']->id)
            ->set('editData.vendor.status_verification', 'rejected')
            ->call('saveVendor')
            ->assertHasNoErrors();

        $this->assertSame(VendorVerificationStatus::Rejected, $data['pendingVendor']->fresh()->status_verification);
        Livewire::test(VendorVerificationsTable::class)->assertDontSee($data['pendingVendor']->name);
    }
}
