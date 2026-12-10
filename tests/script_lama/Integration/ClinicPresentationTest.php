<?php

namespace Tests\script_lama\Integration;

use App\Models\CategoryService;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorService;
use App\Models\VendorServiceItem;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ClinicPresentationTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_guest_landing_page_uses_shared_header_footer_and_working_section_links(): void
    {
        $response = $this->withoutVite()->get(route('landing_page'));

        $response->assertOk()
            ->assertSee('clinic-browse-shell', false)
            ->assertDontSee('clinic-header-book', false)
            ->assertSee('clinic-footer-cta-client', false)
            ->assertSee('id="how-it-works"', false)
            ->assertSee(route('client.login'))
            ->assertSee('Masuk Pelanggan')
            ->assertSee('Gabung Jadi Mitra')
            ->assertSee(route('vendor.register'))
            ->assertSee(route('client.clinic'))
            ->assertDontSee('pawpaw-account-menu', false);
    }

    public function test_client_landing_page_shows_the_same_account_menu_as_clinic_pages(): void
    {
        $user = User::factory()->make(['name' => 'Maria Savira', 'username' => 'maria', 'avatar' => null]);

        $response = $this->actingAs($user, 'client')->withoutVite()->get(route('landing_page'));

        $response->assertOk()
            ->assertSee('pawpaw-account-menu', false)
            ->assertSee('Maria Savira')
            ->assertSee(route('client.profile'))
            ->assertSee(route('client.my-bookings'))
            ->assertSee('clinic-footer-cta-client', false);
    }

    public function test_vendor_session_does_not_display_a_client_account_menu_on_landing_page(): void
    {
        $user = User::factory()->make(['name' => 'Owner Klinik']);

        $response = $this->actingAs($user, 'vendor')->withoutVite()->get(route('landing_page'));

        $response->assertOk()
            ->assertSee(route('client.login'))
            ->assertDontSee('pawpaw-account-menu', false);
    }

    public static function accountAvatarCases(): array
    {
        return [
            'without photo' => ['Maria Savira', 'maria', null, 'MS'],
            'with photo and fallback ready' => ['Maria Savira', 'maria', 'avatars/maria.webp', 'MS'],
            'extra spaces' => ['  Maria   Savira  ', 'maria', null, 'MS'],
            'username fallback' => [' ', 'caca', null, 'C'],
        ];
    }

    #[DataProvider('accountAvatarCases')]
    public function test_account_avatar_renders_initials_before_javascript_initializes(string $name, string $username, ?string $avatar, string $initials): void
    {
        $user = User::factory()->make(['name' => $name, 'username' => $username, 'avatar' => $avatar]);

        $html = Blade::render('<x-client.components.account-avatar :user="$user" />', ['user' => $user]);
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xpath = new \DOMXPath($document);

        $this->assertSame($initials, $xpath->query('//span/span')->item(0)->textContent);
        $this->assertCount(0, $xpath->query('//template'));
        $this->assertSame($avatar ? asset('storage/'.$avatar) : '', $xpath->query('//img')->item(0)->getAttribute('src'));
    }

    public function test_client_header_renders_account_identity_navigation_and_logout_form(): void
    {
        $user = User::factory()->make(['name' => 'Caca PawPaw', 'username' => 'caca', 'avatar' => null]);
        $this->actingAs($user)->withoutVite();

        $html = view('layouts.client', ['slot' => new HtmlString('')])->render();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xpath = new \DOMXPath($document);
        $menu = $xpath->query('//ui-menu[contains(@class, "pawpaw-account-menu")]')->item(0);

        $this->assertNotNull($menu);
        $this->assertStringContainsString('Caca PawPaw', $menu->textContent);
        $this->assertStringContainsString('Akun Pelanggan', $menu->textContent);
        $this->assertStringContainsString('Settings', $menu->textContent);
        $this->assertSame(route('client.profile'), $xpath->query('.//a[contains(., "Profil Saya")]', $menu)->item(0)->getAttribute('href'));
        $this->assertSame(route('client.my-bookings'), $xpath->query('.//a[contains(., "Reservasi saya & Riwayat")]', $menu)->item(0)->getAttribute('href'));
        $logout = $xpath->query('.//form', $menu)->item(0);
        $this->assertSame(route('client.logout'), $logout->getAttribute('action'));
        $this->assertSame('POST', $logout->getAttribute('method'));
        $this->assertCount(1, $xpath->query('.//input[@name="_token"]', $logout));
        $this->assertCount(1, $xpath->query('.//button[@type="submit" and contains(., "Keluar")]', $logout));
    }

    public function test_services_in_the_same_category_share_one_card_without_losing_items(): void
    {
        $vendor = Vendor::factory()->make();
        $hotel = new CategoryService(['name' => 'Pet Hotel']);
        $grooming = new CategoryService(['name' => 'Grooming']);
        $firstService = new VendorService(['category_service_id' => 1]);
        $firstService->setRelation('categoryService', $hotel);
        $firstService->setRelation('vendorServiceItems', collect([
            VendorServiceItem::factory()->make(['id' => 1, 'name' => 'Hotel Harian', 'price' => 120000]),
        ]));
        $secondService = new VendorService(['category_service_id' => 1]);
        $secondService->setRelation('categoryService', $hotel);
        $secondService->setRelation('vendorServiceItems', collect([
            VendorServiceItem::factory()->make(['id' => 2, 'name' => 'Hotel Mingguan', 'price' => 700000]),
        ]));
        $thirdService = new VendorService(['category_service_id' => 2]);
        $thirdService->setRelation('categoryService', $grooming);
        $thirdService->setRelation('vendorServiceItems', collect([
            VendorServiceItem::factory()->make(['id' => 3, 'name' => 'Mandi Kucing', 'price' => 80000]),
        ]));
        $vendor->setRelation('vendorServices', collect([$firstService, $thirdService, $secondService]));

        $html = view('components.client.components.clinic-service-groups', ['vendor' => $vendor])->render();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.$html);
        $xpath = new \DOMXPath($document);
        $hotelCards = $xpath->query('//div[h3[contains(., "Pet Hotel")]]');

        $this->assertCount(1, $hotelCards);
        $this->assertCount(2, $xpath->query('//h3'));
        $this->assertStringContainsString('Hotel Harian', $hotelCards->item(0)->textContent);
        $this->assertStringContainsString('Rp 120.000', $hotelCards->item(0)->textContent);
        $this->assertStringContainsString('Hotel Mingguan', $hotelCards->item(0)->textContent);
        $this->assertStringContainsString('Rp 700.000', $hotelCards->item(0)->textContent);
        $this->assertStringContainsString('Mandi Kucing', $html);
        $this->assertStringContainsString('Rp 80.000', $html);
    }

    public function test_category_without_items_shows_an_empty_message(): void
    {
        $vendor = Vendor::factory()->make();
        $service = new VendorService(['category_service_id' => 1]);
        $service->setRelation('categoryService', new CategoryService(['name' => 'Pet Hotel']));
        $service->setRelation('vendorServiceItems', collect());
        $vendor->setRelation('vendorServices', collect([$service]));

        $html = view('components.client.components.clinic-service-groups', ['vendor' => $vendor])->render();

        $this->assertStringContainsString('Pet Hotel', $html);
        $this->assertStringContainsString('Detail perawatan belum tersedia.', $html);
    }

    public function test_clinic_without_services_shows_an_empty_message(): void
    {
        $vendor = Vendor::factory()->make();
        $vendor->setRelation('vendorServices', collect());

        $html = view('components.client.components.clinic-service-groups', ['vendor' => $vendor])->render();

        $this->assertStringContainsString('Belum ada layanan', $html);
    }

    public function test_clinic_without_logo_uses_a_labelled_illustration(): void
    {
        $vendor = new Vendor(['name' => 'Klinik Contoh', 'logo' => null]);
        $vendor->id = 1;
        $html = view('components.client.components.clinic-media', ['vendor' => $vendor, 'showPhotoCredit' => true])->render();

        $this->assertStringContainsString(e(config('clinic-demo-photos.1.image_url')), $html);
        $this->assertStringContainsString('Foto ilustrasi', $html);
        $this->assertStringContainsString('Lisensi Pexels', $html);
    }

    public function test_existing_uploaded_logo_is_preserved(): void
    {
        $vendor = new Vendor(['name' => 'Klinik Asli', 'logo' => 'vendors/logo.webp']);
        $html = view('components.client.components.clinic-media', ['vendor' => $vendor])->render();

        $this->assertStringContainsString(asset('storage/vendors/logo.webp'), $html);
        $this->assertStringNotContainsString('Foto ilustrasi · Pexels', $html);
    }

    public function test_seeded_photo_url_is_not_prefixed_with_storage(): void
    {
        $vendor = new Vendor(['name' => 'Klinik Demo', 'logo' => config('clinic-demo-photos.0.image_url')]);
        $html = view('components.client.components.clinic-media', ['vendor' => $vendor])->render();

        $this->assertStringContainsString('class="clinic-stock-photo"', $html);
        $this->assertStringNotContainsString('storage/https:', $html);
    }

    public function test_pagination_exposes_livewire_actions_and_current_page(): void
    {
        $paginator = new LengthAwarePaginator(range(1, 12), 15, 12, 1);
        $html = $paginator->links('components.client.components.clinic-pagination')->toHtml();

        $this->assertStringContainsString('1–12', $html);
        $this->assertStringContainsString('dari 15 klinik', $html);
        $this->assertStringContainsString('aria-current="page"', $html);
        $this->assertStringContainsString("gotoPage(2, 'page')", $html);
        $this->assertStringContainsString('Halaman berikutnya', $html);
    }
    public function test_booking_calendar_receives_vendor_closed_weekdays(): void
    {
        $html = Blade::render('<x-client.booking-date-picker model="bookingDate" label="Tanggal kunjungan" :closed-weekdays="$closedWeekdays" />', [
            'closedWeekdays' => [0, 6],
        ]);
        $document = new \DOMDocument;
        @$document->loadHTML($html);
        $xpath = new \DOMXPath($document);
        $calendar = $xpath->query('//*[@data-booking-date-picker]')->item(0);

        $this->assertSame([0, 6], json_decode($calendar->getAttribute('data-closed-weekdays'), true));
    }

    public function test_my_bookings_uses_the_shared_clinic_layout_and_renders_filters(): void
    {
        $user = User::factory()->make(['name' => 'Maria Savira']);
        $user->setRelation('role', new \App\Models\Role(['name' => 'client']));
        $user->setRelation('userClient', null);

        $this->actingAs($user, 'client')->withoutVite()->get(route('client.my-bookings'))
            ->assertOk()
            ->assertSee('clinic-shell', false)
            ->assertSee('reservations-page', false)
            ->assertSee('Reservasi saya')
            ->assertSee('Belum ada reservasi aktif')
            ->assertSee('Cari nama klinik atau layanan')
            ->assertSee('Filter lainnya')
            ->assertSee(route('client.clinic'));
    }

    public function test_redesigned_history_preserves_booking_details_and_rebooking_link(): void
    {
        $user = User::factory()->make();
        $client = new \App\Models\UserClient;
        $client->id = 15;
        $user->setRelation('userClient', $client);
        $booking = [
            'id' => 27, 'type' => 'pet_hotel', 'status' => 'completed', 'code' => 'PP-27',
            'service_item_name' => 'Kamar nyaman', 'category_label' => 'Pet Hotel',
            'vendor_name' => 'Klinik PawPaw', 'vendor_slug' => 'klinik-pawpaw',
            'created_human' => '2 hari lalu', 'date_label' => '20–22 November 2026',
            'time_label' => null, 'nights' => 2, 'unit_price' => 150000, 'total_price' => 300000,
            'whatsapp_url' => null, 'maps_url' => null,
        ];
        $this->mock(\App\Actions\Client\Booking\GetActiveBookingsAction::class)
            ->shouldReceive('execute')->andReturn(['items' => collect([$booking]), 'has_more' => false]);
        $this->actingAs($user, 'client');

        \Livewire\Livewire::test('client.my_bookings.my-bookings')
            ->set('tab', 'history')
            ->assertSee('Kamar nyaman')
            ->assertSee('Pesan lagi')
            ->assertSee(route('client.vendor.detail', 'klinik-pawpaw'))
            ->set('selectedBooking', $booking)
            ->assertSee('Rincian Jadwal')
            ->assertSee('300.000');
    }

    public static function authenticationPages(): array
    {
        return [
            'client login' => ['client.login'],
            'client registration' => ['client.register'],
            'vendor domain' => ['vendor.domain'],
            'vendor registration' => ['vendor.register'],
        ];
    }

    #[DataProvider('authenticationPages')]
    public function test_guest_authentication_pages_use_latest_shared_header_and_footer(string $routeName): void
    {
        $this->withoutVite()->get(route($routeName))
            ->assertOk()
            ->assertSee('clinic-auth-shell', false)
            ->assertSee('clinic-footer-cta-client', false)
            ->assertSee('clinic-footer-cta-partner', false)
            ->assertSee('fonts.googleapis.com', false)
            ->assertSee(route('landing_page').'#services')
            ->assertSee(route('landing_page').'#faq')
            ->assertSee('Masuk Pelanggan')
            ->assertDontSee('class="pawpaw-footer"', false)
            ->assertDontSee('Lorem ipsum')
            ->assertDontSee('pawpaw-account-menu', false);
    }

    public function test_client_session_displays_client_account_navigation_on_vendor_registration(): void
    {
        $user = User::factory()->make(['name' => 'Maria Pelanggan', 'username' => 'maria']);

        $this->actingAs($user, 'client')->withoutVite()->get(route('vendor.register'))
            ->assertOk()
            ->assertSee('pawpaw-account-menu', false)
            ->assertSee('Maria Pelanggan')
            ->assertSee(route('client.profile'))
            ->assertSee(route('client.my-bookings'))
            ->assertSee('clinic-footer-cta-client', false);
    }

    public function test_vendor_session_does_not_masquerade_as_client_on_public_authentication_page(): void
    {
        $owner = User::factory()->make(['name' => 'Owner Klinik']);

        $this->actingAs($owner, 'vendor')->withoutVite()->get(route('vendor.register'))
            ->assertOk()
            ->assertSee('Masuk Pelanggan')
            ->assertSee('Gabung Jadi Mitra')
            ->assertDontSee('pawpaw-account-menu', false);
    }

    public function test_vendor_subdomain_login_links_shared_footer_back_to_main_site(): void
    {
        $vendor = Vendor::factory()->create(['slug' => 'klinik-contoh']);
        $mainHome = route('landing_page');
        $port = parse_url($mainHome, PHP_URL_PORT);
        $host = $vendor->slug.'.'.config('app.domain').($port ? ':'.$port : '');
        $response = $this->withoutVite()->get('http://'.$host.'/login');
        $response->assertOk()->assertSee('clinic-auth-shell', false)->assertSee('clinic-footer-cta-client', false);
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        $xpath = new \DOMXPath($document);
        $homeLink = $xpath->query('//footer//a[@aria-label="Beranda PawPaw"]')->item(0);

        $this->assertSame($mainHome, $homeLink->getAttribute('href'));
        $loginLink = $xpath->query('//header//a[contains(@class, "clinic-header-login")]')->item(0);
        $this->assertSame(rtrim($mainHome, '/').'/client-login', $loginLink->getAttribute('href'));
        $this->assertStringNotContainsString($vendor->slug.'.', $homeLink->getAttribute('href'));
    }
}

