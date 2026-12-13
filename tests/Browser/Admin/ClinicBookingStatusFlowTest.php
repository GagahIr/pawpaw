<?php

namespace Tests\Browser\Admin;

use App\Models\User;
use App\Models\Vendor;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * E2E (Laravel Dusk): hanya alur kritis yang butuh browser/JavaScript.
 * Aturan transisi status sudah dites di Unit, jadi di sini cukup
 * membuktikan UI, klik, toast, dan pembaruan tabel berjalan.
 *
 * ASSUMPTION:
 * - Vendor context pada app server Dusk ditentukan dari user yang login.
 * - Helper makeClinicBooking() tersedia (require dari tests/Support).
 * - URL halaman: /admin/booking-clinic.
 */
class ClinicBookingStatusFlowTest extends DuskTestCase
{
    use DatabaseMigrations;

    private const PAGE = '/admin/booking-clinic';

    protected function setUp(): void
    {
        parent::setUp();

        require_once base_path('tests/Support/ClinicBookingHelpers.php');
    }

    private function makeAdmin(Vendor $vendor): User
    {
        return User::factory()->admin()->create(['vendor_id' => $vendor->id]);
    }

    public function test_halaman_menampilkan_tabel_booking(): void
    {
        $vendor = Vendor::factory()->create();
        $admin = $this->makeAdmin($vendor);
        makeClinicBooking($vendor, [], ['name' => 'Budi Santoso']);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit(self::PAGE)
                ->assertSee('Booking Clinic')
                ->assertSee('Kelola booking klinik dari pelanggan.')
                ->assertSee('Budi Santoso')
                ->assertSee('Pending');
        });
    }

    public function test_admin_mengonfirmasi_lalu_menyelesaikan_booking(): void
    {
        $vendor = Vendor::factory()->create();
        $admin = $this->makeAdmin($vendor);
        makeClinicBooking($vendor, ['status' => 'pending'], ['name' => 'Budi Santoso']);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit(self::PAGE)
                ->waitForText('Budi Santoso')

                // Pending -> Dikonfirmasi
                ->press('Konfirmasi')
                ->waitForText('Status booking berhasil diperbarui.')
                ->waitForText('Dikonfirmasi')
                ->assertSee('Batalkan')
                ->assertDontSee('Tolak')

                // Dikonfirmasi -> Selesai (tombol aksi hilang)
                ->press('Selesai')
                ->waitUntilMissingText('Batalkan')
                ->assertDontSee('Konfirmasi')
                ->assertDontSee('Tolak');
        });
    }

    public function test_admin_menolak_booking_pending(): void
    {
        $vendor = Vendor::factory()->create();
        $admin = $this->makeAdmin($vendor);
        makeClinicBooking($vendor, ['status' => 'pending'], ['name' => 'Budi Santoso']);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit(self::PAGE)
                ->waitForText('Budi Santoso')
                ->press('Tolak')
                ->waitForText('Status booking berhasil diperbarui.')
                ->waitForText('Ditolak')
                ->assertDontSee('Konfirmasi');
        });
    }

    public function test_pencarian_menyaring_tabel_di_browser(): void
    {
        $vendor = Vendor::factory()->create();
        $admin = $this->makeAdmin($vendor);
        makeClinicBooking($vendor, [], ['name' => 'Budi Santoso']);
        makeClinicBooking($vendor, [], ['name' => 'Siti Aminah']);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit(self::PAGE)
                ->waitForText('Budi Santoso')
                // ASSUMPTION: input pencarian PowerGrid memakai placeholder "Search"
                ->type('input[type="search"], input[placeholder*="Search"]', 'Budi')
                ->waitUntilMissingText('Siti Aminah')
                ->assertSee('Budi Santoso');
        });
    }

    // TC_BK_CLC_016-023: Pencarian live interaksi user
    public function test_pencarian_berdasarkan_nama_pelanggan(): void
    {
        $vendor = Vendor::factory()->create();
        $admin = $this->makeAdmin($vendor);
        makeClinicBooking($vendor, [], ['name' => 'Budi Target']);
        makeClinicBooking($vendor, [], ['name' => 'Siti Lain']);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit(self::PAGE)
                ->waitForText('Budi Target')
                ->type('input[type="search"]', 'Budi')
                ->waitUntilMissingText('Siti Lain')
                ->assertSee('Budi Target')
                ->clear('input[type="search"]')
                ->waitForText('Siti Lain')
                ->assertSee('Budi Target')
                ->assertSee('Siti Lain');
        });
    }

    // TC_BK_CLC_020: Pencarian case-insensitive
    public function test_pencarian_case_insensitive(): void
    {
        $vendor = Vendor::factory()->create();
        $admin = $this->makeAdmin($vendor);
        makeClinicBooking($vendor, [], ['name' => 'Budi Santoso']);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit(self::PAGE)
                ->waitForText('Budi Santoso')
                ->type('input[type="search"]', 'budi')
                ->waitForText('Budi Santoso')
                ->assertSee('Budi Santoso')
                ->clear('input[type="search"]')
                ->type('input[type="search"]', 'BUDI')
                ->waitForText('Budi Santoso')
                ->assertSee('Budi Santoso');
        });
    }

    // TC_BK_CLC_024-032: Filter interaksi user
    public function test_filter_status_di_browser(): void
    {
        $vendor = Vendor::factory()->create();
        $admin = $this->makeAdmin($vendor);
        makeClinicBooking($vendor, ['status' => 'pending'], ['name' => 'Pending Cust']);
        makeClinicBooking($vendor, ['status' => 'confirmed'], ['name' => 'Confirmed Cust']);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit(self::PAGE)
                ->waitForText('Pending Cust')
                // Filter status (ASSUMPTION: select filter)
                ->click('select[name*="status"]')
                ->click('option[value="pending"]')
                ->waitUntilMissingText('Confirmed Cust')
                ->assertSee('Pending Cust');
        });
    }

    // TC_BK_CLC_036: Ubah jumlah data per halaman
    public function test_ubah_jumlah_data_per_halaman(): void
    {
        $vendor = Vendor::factory()->create();
        $admin = $this->makeAdmin($vendor);

        for ($i = 1; $i <= 12; $i++) {
            makeClinicBooking($vendor, [], ['name' => "Cust $i"]);
        }

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit(self::PAGE)
                ->waitForText('Cust 1')
                // ASSUMPTION: PowerGrid perPage select
                ->click('select[name*="perPage"]')
                ->click('option[value="5"]')
                ->waitForText('Cust 1')
                ->assertDontSee('Cust 11');
        });
    }

    // TC_BK_CLC_037-038: Navigasi pagination
    public function test_navigasi_pagination_halaman_berikutnya(): void
    {
        $vendor = Vendor::factory()->create();
        $admin = $this->makeAdmin($vendor);

        for ($i = 1; $i <= 12; $i++) {
            makeClinicBooking($vendor, [], ['name' => "Cust $i"]);
        }

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit(self::PAGE)
                ->waitForText('Cust 1')
                // Set per page = 5
                ->click('select[name*="perPage"]')
                ->click('option[value="5"]')
                ->waitForText('Cust 5')
                // Klik next page
                ->click('button[aria-label*="Next"]')
                ->waitForText('Cust 6')
                ->assertDontSee('Cust 1')
                ->assertSee('Cust 10');
        });
    }

    // TC_BK_CLC_049: Button berubah tanpa reload halaman
    public function test_tombol_aksi_berubah_tanpa_reload(): void
    {
        $vendor = Vendor::factory()->create();
        $admin = $this->makeAdmin($vendor);
        makeClinicBooking($vendor, ['status' => 'pending'], ['name' => 'Budi Santoso']);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit(self::PAGE)
                ->waitForText('Budi Santoso')
                // Awal: tombol Konfirmasi & Tolak ada
                ->assertSee('Konfirmasi')
                ->assertSee('Tolak')
                ->assertDontSee('Selesai')
                // Klik Konfirmasi
                ->press('Konfirmasi')
                ->waitForText('Status booking berhasil diperbarui.')
                // Tombol berubah langsung tanpa reload
                ->assertDontSee('Konfirmasi')
                ->assertDontSee('Tolak')
                ->assertSee('Selesai')
                ->assertSee('Batalkan');
        });
    }

    // TC_BK_CLC_051-052: Pencarian & filter tetap setelah ubah status
    public function test_pencarian_tetap_aktif_setelah_ubah_status(): void
    {
        $vendor = Vendor::factory()->create();
        $admin = $this->makeAdmin($vendor);
        makeClinicBooking($vendor, ['status' => 'pending'], ['name' => 'Budi Target']);
        makeClinicBooking($vendor, ['status' => 'pending'], ['name' => 'Siti Lain']);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit(self::PAGE)
                ->waitForText('Budi Target')
                // Aktifkan pencarian
                ->type('input[type="search"]', 'Budi')
                ->waitUntilMissingText('Siti Lain')
                ->assertSee('Budi Target')
                // Ubah status
                ->press('Konfirmasi')
                ->waitForText('Status booking berhasil diperbarui.')
                // Pencarian masih aktif, hanya Budi yang ditampilkan
                ->assertSee('Budi Target')
                ->assertDontSee('Siti Lain');
        });
    }

    // TC_BK_CLC_057: Alur status lengkap booking
    public function test_alur_status_lengkap_booking_dari_pending_hingga_selesai(): void
    {
        $vendor = Vendor::factory()->create();
        $admin = $this->makeAdmin($vendor);
        makeClinicBooking($vendor, ['status' => 'pending'], ['name' => 'Budi Santoso']);

        $this->browse(function (Browser $browser) use ($admin) {
            $browser->loginAs($admin)
                ->visit(self::PAGE)
                ->waitForText('Budi Santoso')
                // Status: Pending
                ->assertSee('Pending')

                // Pending -> Dikonfirmasi
                ->press('Konfirmasi')
                ->waitForText('Dikonfirmasi')
                ->assertSee('Batalkan')

                // Dikonfirmasi -> Selesai
                ->press('Selesai')
                ->waitUntilMissingText('Batalkan')
                ->assertSee('Selesai')
                ->assertDontSee('Konfirmasi')
                ->assertDontSee('Batalkan');
        });
    }
}