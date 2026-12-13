<?php

namespace Tests\Browser\Owner;

use Facebook\WebDriver\WebDriverKeys;
use Laravel\Dusk\Browser;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\DuskTestCase;

class ProfileMitraTest extends DuskTestCase
{
    private function openProfile(Browser $browser, array $data, bool $frontOffice = false): void
    {
        $this->loginOwner($browser, $data, $frontOffice);
        $browser->visitReady($data['base'].'/admin/profile-vendor')->waitFor('input[placeholder="Contoh: PawPaw Grooming Studio"]');
    }

    public function test_owner_profile_mitra_tc_prof_001_information_persists_and_client_sees_changes(): void
    {
        $data = $this->fixture('owner-workflows');
        $this->browse(function (Browser $owner, Browser $client) use ($data): void {
            $this->openProfile($owner, $data);
            $email = 'clinic-'.$data['suffix'].'@example.test';
            $owner->type('input[placeholder="vendor@example.com"]', $email)
                ->type('textarea[placeholder="Jln. Sudirman No. 123, Jakarta Selatan"]', 'Jl. Ijen 45 Malang')
                ->type('input[placeholder="+62812345678"]', '0813'.str_pad((string) $data['vendorId'], 8, '0', STR_PAD_LEFT))
                ->type('textarea[placeholder="Deskripsi singkat tentang mitra Anda"]', 'Klinik ramah hewan PawPaw')
                ->click('h1')
                ->waitUsing(10, 100, fn () => $this->livewireGet($owner, 'vendor.profile_vendor.profile-vendor', 'formData.description') === 'Klinik ramah hewan PawPaw');
            $this->pressReady($owner, 'Simpan Perubahan')->waitForText('Data berhasil diperbarui.');
            $vendor = $this->fixture('inspect-owner-workflows', (string) $data['vendorId'])['vendor'];
            $this->assertSame($email, $vendor['email']);
            $this->assertSame('Jl. Ijen 45 Malang', $vendor['address']);
            $this->assertSame('Klinik ramah hewan PawPaw', $vendor['description']);
            $this->loginClient($client, $data['client']);
            $client->visitReady('/clinic/'.$data['slug'])->assertSee('Jl. Ijen 45 Malang')->assertSee('Klinik ramah hewan PawPaw');
        });
    }

    public function test_owner_profile_mitra_tc_prof_002_png_preview_webp_storage_and_reload(): void
    {
        $data = $this->fixture('owner-workflows');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openProfile($browser, $data);
            $this->observeRequests($browser);
            $browser->attach('input[type="file"]', $this->uploadFile());
            $this->assertSame(200, $this->responseStatus($browser, '_finishUpload'));
            $browser->waitFor('img[alt="Logo preview"]')->assertVisible('img[alt="Logo preview"]')->press('Simpan Perubahan')->waitForText('Data berhasil diperbarui.');
            $stored = $this->fixture('inspect-owner-workflows', (string) $data['vendorId']);
            $this->assertStringEndsWith('.webp', $stored['vendor']['logo']);
            $this->assertTrue($stored['logoExists']);
            $this->assertStringContainsString($stored['vendor']['logo'], $browser->attribute('img[alt="Mitra Logo"]', 'src'));
            $browser->refresh()->waitFor('img[alt="Mitra Logo"]')->assertVisible('img[alt="Mitra Logo"]');
        });
    }

    public function test_owner_profile_mitra_tc_prof_003_renamed_vendor_changes_slug_subdomain_and_keeps_access(): void
    {
        $data = $this->fixture('owner-workflows');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openProfile($browser, $data);
            $name = 'Klinik Baru '.$data['suffix'];
            $slug = 'klinik-baru-'.$data['suffix'];
            $newBase = 'http://'.$slug.'.localhost:8765';
            $browser->type('input[placeholder="Contoh: PawPaw Grooming Studio"]', $name)
                ->click('h1')
                ->waitUsing(10, 100, fn () => $this->livewireGet($browser, 'vendor.profile_vendor.profile-vendor', 'formData.name') === $name);
            $this->pressReady($browser, 'Simpan Perubahan')->waitUntil('location.hostname === '.json_encode($slug.'.localhost'));
            $redirectedUrl = $browser->driver->getCurrentURL();
            $stored = $this->fixture('inspect-owner-workflows', (string) $data['vendorId'])['vendor'];
            $this->assertSame($name, $stored['name']);
            $this->assertSame($slug, $stored['slug']);
            if (parse_url($redirectedUrl, PHP_URL_PATH) === '/login') {
                $this->loginOwner($browser, array_replace($data, ['base' => $newBase]), false, '/admin/profile-vendor');
            }
            $browser->visitReady($newBase.'/admin/profile-vendor')->assertInputValue('input[placeholder="Contoh: PawPaw Grooming Studio"]', $name)->visitReady($data['base'].'/admin/profile-vendor');
            $this->assertSame(404, $browser->driver->executeScript('return performance.getEntriesByType("navigation")[0].responseStatus;'));
            $this->assertSame($newBase.'/admin/profile-vendor', $redirectedUrl, 'Local host-only cookies may lose the session after a subdomain change; record environment separately.');
        });
    }

    public static function invalidProfiles(): array
    {
        return array_combine($values = ['empty', 'bad-email', 'duplicate-email', 'duplicate-contact'], array_map(fn ($value) => [$value], $values));
    }

    #[DataProvider('invalidProfiles')]
    public function test_owner_profile_mitra_tc_prof_004_invalid_profile_preserves_database(string $variant): void
    {
        $data = $this->fixture('owner-workflows');
        $before = $this->fixture('inspect-owner-workflows', (string) $data['vendorId'])['vendor'];
        $this->browse(function (Browser $browser) use ($data, $before, $variant): void {
            $this->openProfile($browser, $data);
            [$selector, $value] = match ($variant) {
                'empty' => ['input[placeholder="Contoh: PawPaw Grooming Studio"]', ''],
                'bad-email' => ['input[placeholder="vendor@example.com"]', 'invalid'],
                'duplicate-email' => ['input[placeholder="vendor@example.com"]', $data['duplicateVendor']['email']],
                default => ['input[placeholder="+62812345678"]', $data['duplicateVendor']['contact']],
            };
            if ($value === '') {
                $browser->click($selector)
                    ->keys($selector, [WebDriverKeys::CONTROL, 'a'], WebDriverKeys::BACKSPACE)
                    ->click('h1')
                    ->waitUsing(10, 100, fn () => $this->livewireGet($browser, 'vendor.profile_vendor.profile-vendor', 'formData.name') === '');
            } else {
                $browser->type($selector, $value)->click('h1');
            }
            $this->assertSame(200, $this->callLivewire($browser, 'vendor.profile_vendor.profile-vendor', 'save')['status']);
            $browser->waitFor('[data-flux-error]:not(.hidden)')->assertVisible('[data-flux-error]:not(.hidden)');
            $this->assertSame($before, $this->fixture('inspect-owner-workflows', (string) $data['vendorId'])['vendor']);
        });
    }

    public static function invalidLogos(): array
    {
        return ['pdf' => ['pdf', 0], 'oversize' => ['png', 2100 * 1024]];
    }

    #[DataProvider('invalidLogos')]
    public function test_owner_profile_mitra_tc_prof_005_invalid_logo_reaches_validation_without_http_500(string $extension, int $padding): void
    {
        $data = $this->fixture('owner-workflows');
        $this->browse(function (Browser $browser) use ($data, $extension, $padding): void {
            $this->openProfile($browser, $data);
            $this->observeRequests($browser);
            $browser->attach('input[type="file"]', $this->uploadFile($extension, $padding));
            $this->assertSame(200, $this->responseStatus($browser, '_finishUpload'), 'Invalid logo must be rejected by validation, without a preview HTTP 500.');
            $this->assertSame(200, $this->callLivewire($browser, 'vendor.profile_vendor.profile-vendor', 'save')['status']);
            $browser->waitFor('[data-flux-error]:not(.hidden)')->assertVisible('[data-flux-error]:not(.hidden)');
            $this->assertNull($this->fixture('inspect-owner-workflows', (string) $data['vendorId'])['vendor']['logo']);
        });
    }

    public function test_owner_profile_mitra_tc_prof_005_front_office_read_only_and_forced_save_is_403(): void
    {
        $data = $this->fixture('owner-workflows');
        $this->browse(function (Browser $browser) use ($data): void {
            $this->openProfile($browser, $data, true);
            $browser->assertDisabled('input[placeholder="Contoh: PawPaw Grooming Studio"]');
            $this->assertSame(403, $this->callLivewire($browser, 'vendor.profile_vendor.profile-vendor', 'save')['status']);
        });
    }
}
