<?php

namespace Tests\Browser;

use App\Enums\VendorSubscriptionStatus;
use App\Enums\VendorVerificationStatus;
use App\Models\Role;
use App\Models\User;
use App\Models\Vendor;
use Laravel\Dusk\Browser;
use Laravel\Dusk\TestCase;
use Tests\DuskTestCase;

if (! class_exists(DuskTestCase::class)) {
    class_alias(TestCase::class, DuskTestCase::class);
}

class MitraRegistrationTest extends DuskTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Vendor::whereIn('email', ['amanabiss@gmail.com', 'mobile@pawpaw.test'])
            ->orWhereIn('contact', ['081216178909', '081299998888'])
            ->orWhereIn('name', ['Abel Grooming', 'Abel Grooming Baru', 'Mobile Grooming'])
            ->forceDelete();

        User::whereIn('email', ['amandaaaa@gmail.com', 'mobile@pawpaw.test'])
            ->orWhereIn('phone_number', ['08292417484', '081299998888'])
            ->forceDelete();
    }

    /**
     * TC_REG_MITRA_001 (Akses & Navigasi)
     */
    public function test_tc_reg_mitra_001_akses_dan_navigasi(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/vendor-register')
                ->assertSee('Pendaftaran Vendor')
                ->assertSee('Kembali ke Beranda')
                ->clickLink('Kembali ke Beranda')
                ->assertPathIs('/');

            $browser->visit('/vendor-register')
                ->assertSee('Pendaftaran Vendor');

            if ($browser->element('a:contains("Masuk di sini")')) {
                $browser->clickLink('Masuk di sini');
            } else {
                $browser->clickLink('Masuk melalui domain klinik Anda');
            }

            $browser->assertPathIsNot('/vendor-register');
        });
    }

    /**
     * TC_REG_MITRA_002 (Validasi Tahap 1 - Field Wajib Kosong)
     */
    public function test_tc_reg_mitra_002_validasi_tahap_1_field_wajib_kosong(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/vendor-register')
                ->waitForText('Informasi Vendor')
                ->clear('vendor_name')
                ->clear('contact')
                ->clear('email_vendor')
                ->clear('address')
                ->press('Selanjutnya')
                ->pause(500)
                ->assertSee('Informasi Vendor')
                ->assertDontSee('Informasi Pemilik & Akun');
        });
    }

    /**
     * TC_REG_MITRA_003 (Validasi Tahap 1 - Format Email & Kontak Invalid)
     */
    public function test_tc_reg_mitra_003_validasi_tahap_1_format_email_dan_kontak_invalid(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/vendor-register')
                ->waitForText('Informasi Vendor')
                ->type('vendor_name', 'Abel Grooming')
                ->type('contact', 'abc@@')
                ->type('email_vendor', 'amanabissgmail.com')
                ->type('address', 'Jalan Gajahmada No. 42, Malang')
                ->press('Selanjutnya')
                ->pause(500)
                ->assertSee('Informasi Vendor')
                ->assertDontSee('Informasi Pemilik & Akun');
        });
    }

    /**
     * TC_REG_MITRA_004 (Alur Tahap 1 - Data Valid & Lanjut ke Tahap 2)
     */
    public function test_tc_reg_mitra_004_alur_tahap_1_data_valid_dan_lanjut_ke_tahap_2(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->visit('/vendor-register')
                ->waitForText('Informasi Vendor')
                ->type('vendor_name', 'Abel Grooming')
                ->type('contact', '081216178909')
                ->type('email_vendor', 'amanabiss@gmail.com')
                ->type('address', 'Jalan Gajahmada No. 42, RT 03/RW 02, Malang')
                ->type('description', 'EAKK - Salon grooming premium & penitipan kucing anjing higienis ber-AC.')
                ->press('Selanjutnya')
                ->waitForText('Informasi Pemilik & Akun')
                ->assertSee('Informasi Pemilik & Akun')
                ->assertSee('Nama Pemilik');
        });
    }

    /**
     * TC_REG_MITRA_005 (Validasi Tahap 1 - Data Duplikat)
     */
    public function test_tc_reg_mitra_005_validasi_tahap_1_data_duplikat(): void
    {
        $this->browse(function (Browser $browser) {
            Vendor::firstOrCreate(
                ['name' => 'Abel Grooming'],
                [
                    'slug' => 'abel-grooming',
                    'contact' => '081216178909',
                    'email' => 'amanabiss@gmail.com',
                    'address' => 'Jalan Gajahmada No. 42, Malang',
                    'latitude' => 'AAAA',
                    'longitude' => 'AAAA',
                    'status_verification' => VendorVerificationStatus::Pending,
                    'status_subscription' => VendorSubscriptionStatus::Inactive,
                    'join_at' => now(),
                ]
            );

            $browser->visit('/vendor-register')
                ->waitForText('Informasi Vendor')
                ->type('vendor_name', 'Abel Grooming')
                ->type('contact', '081216178909')
                ->type('email_vendor', 'amanabiss@gmail.com')
                ->type('address', 'Jalan Gajahmada No. 42, RT 03/RW 02, Malang')
                ->press('Selanjutnya')
                ->pause(500)
                ->assertSee('Informasi Vendor')
                ->assertDontSee('Informasi Pemilik & Akun');
        });
    }

    /**
     * TC_REG_MITRA_006 (Validasi Tahap 2 - Field Wajib Pemilik Kosong)
     */
    public function test_tc_reg_mitra_006_validasi_tahap_2_field_wajib_pemilik_kosong(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillStep1($browser);

            $browser->waitForText('Informasi Pemilik & Akun')
                ->clear('owner_name')
                ->clear('phone_number')
                ->clear('email')
                ->clear('password')
                ->press('Selanjutnya')
                ->pause(500)
                ->assertSee('Informasi Pemilik & Akun')
                ->assertDontSee('Konfirmasi Data');
        });
    }

    /**
     * TC_REG_MITRA_007 (Validasi Tahap 2 - Format Email & No Telp Invalid)
     */
    public function test_tc_reg_mitra_007_validasi_tahap_2_format_email_dan_no_telp_invalid(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillStep1($browser);

            $browser->waitForText('Informasi Pemilik & Akun')
                ->type('owner_name', 'Amanda Bella Safira')
                ->type('phone_number', 'nomorabc')
                ->type('email', 'amanda@@gmail')
                ->type('password', '123')
                ->press('Selanjutnya')
                ->pause(500)
                ->assertSee('Informasi Pemilik & Akun')
                ->assertDontSee('Konfirmasi Data');
        });
    }

    /**
     * TC_REG_MITRA_008 (Validasi Tahap 2 - Data Akun Pemilik Duplikat)
     */
    public function test_tc_reg_mitra_008_validasi_tahap_2_data_akun_pemilik_duplikat(): void
    {
        $this->browse(function (Browser $browser) {
            $role = Role::firstOrCreate(['name' => 'client']);
            User::firstOrCreate(
                ['email' => 'juliettanadine@gmail.com'],
                [
                    'name' => 'Julietta Nadine',
                    'phone_number' => '081258267800',
                    'password' => bcrypt('password123'),
                    'role_id' => $role->id,
                ]
            );

            $this->fillStep1($browser);

            $browser->waitForText('Informasi Pemilik & Akun')
                ->type('owner_name', 'Julietta Nadine')
                ->type('phone_number', '081258267800')
                ->type('email', 'juliettanadine@gmail.com')
                ->type('password', 'password123')
                ->press('Selanjutnya')
                ->pause(500)
                ->assertSee('Informasi Pemilik & Akun')
                ->assertDontSee('Konfirmasi Data');
        });
    }

    /**
     * TC_REG_MITRA_009 (Alur Tahap 2 - Data Pemilik Valid Lanjut ke Tahap 3)
     */
    public function test_tc_reg_mitra_009_alur_tahap_2_data_pemilik_valid_lanjut_ke_tahap_3(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillStep1($browser);
            $this->fillStep2($browser);

            $browser->waitForText('Konfirmasi Data')
                ->assertSee('Konfirmasi Data')
                ->assertSee('Daftar Sekarang');
        });
    }

    /**
     * TC_REG_MITRA_010 (Navigasi Antar Tahap)
     */
    public function test_tc_reg_mitra_010_navigasi_antar_tahap(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillStep1($browser);
            $this->fillStep2($browser, submit: false);

            $browser->press('Sebelumnya')
                ->waitForText('Informasi Vendor')
                ->assertInputValue('vendor_name', 'Abel Grooming')
                ->assertInputValue('email_vendor', 'amanabiss@gmail.com');

            $browser->press('Selanjutnya')
                ->waitForText('Informasi Pemilik & Akun')
                ->assertInputValue('owner_name', 'Amanda Bella Safira')
                ->assertInputValue('email', 'amandaaaa@gmail.com');

            $browser->press('Selanjutnya')
                ->waitForText('Konfirmasi Data')
                ->press('Sebelumnya')
                ->waitForText('Informasi Pemilik & Akun')
                ->assertInputValue('owner_name', 'Amanda Bella Safira');
        });
    }

    /**
     * TC_REG_MITRA_011 (Konfirmasi Data - Ringkasan Data Sesuai & Password Hided)
     */
    public function test_tc_reg_mitra_011_konfirmasi_data_ringkasan_data_sesuai_dan_password_hided(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillStep1($browser);
            $this->fillStep2($browser);

            $browser->waitForText('Konfirmasi Data')
                ->assertSee('Abel Grooming')
                ->assertSee('081216178909')
                ->assertSee('amanabiss@gmail.com')
                ->assertSee('Jalan Gajahmada No. 42, RT 03/RW 02, Malang')
                ->assertSee('EAKK - Salon grooming premium')
                ->assertSee('Amanda Bella Safira')
                ->assertSee('08292417484')
                ->assertSee('amandaaaa@gmail.com')
                ->assertDontSee('password123')
                ->assertSee('Sudah diisi');
        });
    }

    /**
     * TC_REG_MITRA_012 (Konfirmasi Data - Tombol Ubah)
     */
    public function test_tc_reg_mitra_012_konfirmasi_data_tombol_ubah(): void
    {
        $this->browse(function (Browser $browser) {
            $this->fillStep1($browser);
            $this->fillStep2($browser);

            $browser->waitForText('Konfirmasi Data');

            $browser->click('a[x-on\:click\.prevent="step = 1"]')
                ->waitForText('Informasi Vendor')
                ->type('vendor_name', 'Abel Grooming Baru')
                ->press('Selanjutnya')
                ->waitForText('Informasi Pemilik & Akun')
                ->press('Selanjutnya')
                ->waitForText('Konfirmasi Data')
                ->assertSee('Abel Grooming Baru');

            $browser->click('a[x-on\:click\.prevent="step = 2"]')
                ->waitForText('Informasi Pemilik & Akun')
                ->type('owner_name', 'Amanda Bella')
                ->press('Selanjutnya')
                ->waitForText('Konfirmasi Data')
                ->assertSee('Amanda Bella');
        });
    }

    /**
     * TC_REG_MITRA_013 (Submit Pendaftaran Valid)
     */
    public function test_tc_reg_mitra_013_submit_pendaftaran_valid(): void
    {
        $this->browse(function (Browser $browser) {
            Role::firstOrCreate(['name' => 'owner']);

            $uniqueSuffix = time();
            $vendorName = 'Mitra PawPaw '.$uniqueSuffix;
            $vendorEmail = 'vendor'.$uniqueSuffix.'@pawpaw.test';
            $vendorPhone = '0812'.substr((string) $uniqueSuffix, -8);
            $ownerEmail = 'owner'.$uniqueSuffix.'@pawpaw.test';
            $ownerPhone = '0813'.substr((string) $uniqueSuffix, -8);

            $this->fillStep1($browser, [
                'vendor_name' => $vendorName,
                'contact' => $vendorPhone,
                'email_vendor' => $vendorEmail,
            ]);

            $this->fillStep2($browser, [
                'owner_name' => 'Pemilik PawPaw',
                'phone_number' => $ownerPhone,
                'email' => $ownerEmail,
                'password' => 'password123',
            ]);

            $browser->waitForText('Konfirmasi Data')
                ->press('Daftar Sekarang')
                ->pause(1000);

            $browser->assertPathIsNot('/vendor-register');

            $this->assertDatabaseHas('vendors', [
                'name' => $vendorName,
                'email' => $vendorEmail,
                'status_verification' => VendorVerificationStatus::Pending->value,
            ]);

            $this->assertDatabaseHas('users', [
                'email' => $ownerEmail,
            ]);
        });
    }

    /**
     * TC_REG_MITRA_014 (Keamanan & Input XSS / Special Character)
     */
    public function test_tc_reg_mitra_014_keamanan_dan_input_xss_special_character(): void
    {
        $this->browse(function (Browser $browser) {
            $xss = '<script>alert(1)</script>';

            $browser->visit('/vendor-register')
                ->waitForText('Informasi Vendor')
                ->type('vendor_name', 'Abel Grooming '.$xss)
                ->type('contact', '081216178909')
                ->type('email_vendor', 'amanabiss@gmail.com')
                ->type('address', 'Jalan Gajahmada No. 42, Malang')
                ->type('description', 'Deskripsi '.$xss)
                ->press('Selanjutnya')
                ->waitForText('Informasi Pemilik & Akun');

            $this->fillStep2($browser);

            $browser->waitForText('Konfirmasi Data')
                ->assertDontSeeDialog()
                ->assertSee('Abel Grooming')
                ->assertSee('Deskripsi');
        });
    }

    /**
     * TC_REG_MITRA_015 (Tampilan Responsif Mobile)
     */
    public function test_tc_reg_mitra_015_tampilan_responsif_mobile(): void
    {
        $this->browse(function (Browser $browser) {
            $browser->resize(375, 812)
                ->visit('/vendor-register')
                ->waitForText('Informasi Vendor')
                ->assertVisible('input[name="vendor_name"]')
                ->assertVisible('input[name="contact"]')
                ->assertVisible('input[name="email_vendor"]')
                ->assertVisible('textarea[name="address"]')
                ->assertSee('Kembali ke Beranda')
                ->type('vendor_name', 'Mobile Grooming')
                ->type('contact', '081299998888')
                ->type('email_vendor', 'mobile@pawpaw.test')
                ->type('address', 'Jl. Ponsel Pintar No. 10')
                ->press('Selanjutnya')
                ->waitForText('Informasi Pemilik & Akun')
                ->assertVisible('input[name="owner_name"]')
                ->assertVisible('input[name="phone_number"]')
                ->assertVisible('input[name="email"]')
                ->assertVisible('input[name="password"]');
        });
    }

    private function fillStep1(Browser $browser, array $overrides = []): void
    {
        $data = array_merge([
            'vendor_name' => 'Abel Grooming',
            'contact' => '081216178909',
            'email_vendor' => 'amanabiss@gmail.com',
            'address' => 'Jalan Gajahmada No. 42, RT 03/RW 02, Malang',
            'description' => 'EAKK - Salon grooming premium & penitipan kucing anjing higienis ber-AC.',
        ], $overrides);

        $browser->visit('/vendor-register')
            ->waitForText('Informasi Vendor')
            ->type('vendor_name', $data['vendor_name'])
            ->type('contact', $data['contact'])
            ->type('email_vendor', $data['email_vendor'])
            ->type('address', $data['address']);

        if (! empty($data['description'])) {
            $browser->type('description', $data['description']);
        }

        $browser->press('Selanjutnya');
    }

    private function fillStep2(Browser $browser, array $overrides = [], bool $submit = true): void
    {
        $data = array_merge([
            'owner_name' => 'Amanda Bella Safira',
            'phone_number' => '08292417484',
            'email' => 'amandaaaa@gmail.com',
            'password' => 'password123',
        ], $overrides);

        $browser->waitForText('Informasi Pemilik & Akun')
            ->type('owner_name', $data['owner_name'])
            ->type('phone_number', $data['phone_number'])
            ->type('email', $data['email'])
            ->type('password', $data['password']);

        if ($submit) {
            $browser->press('Selanjutnya');
        }
    }
}
