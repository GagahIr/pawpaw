<?php

namespace Tests\Feature\Client\Profile;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\Http\ClientTestCase;

#[Group('fixed-modules')]
class FakeBookingRestrictionTest extends ClientTestCase
{
    public static function warningCounts(): array
    {
        return [[2, false], [3, true], [4, true]];
    }

    #[DataProvider('warningCounts')]
    public function test_tc_prof_005_shows_warning_at_three_and_four_without_changing_password(int $count, bool $visible): void
    {
        $this->client->userClient->update(['count_fake_booking' => $count]);
        $hash = $this->client->password;
        $response = $this->actingAs($this->client, 'client')->get(route('client.dashboard'))->assertOk();
        $message = "Anda memiliki {$count} pemesanan yang tidak hadir. Mencapai 5 akan menangguhkan akun Anda. (".(5 - $count).' tersisa)';
        if ($visible) {
            $response->assertSee($message)->assertSee('bg-amber-50', false);
        } else {
            $response->assertDontSee('pemesanan yang tidak hadir');
        }
        $this->assertSame($hash, $this->client->refresh()->password);
    }

    public static function blockedRoutes(): array
    {
        $cases = [];
        foreach ([5, 6] as $count) {
            foreach (['/client-dashboard', '/clinic', '/clinic/booking/klinik-uji', '/my-bookings', '/history', '/profile'] as $path) {
                $cases[$count.' '.$path] = [$count, $path];
            }
        }

        return $cases;
    }

    #[DataProvider('blockedRoutes')]
    public function test_tc_prof_006_blocks_every_operational_route_without_writing_bookings(int $count, string $path): void
    {
        $this->client->userClient->update(['count_fake_booking' => $count]);
        $this->actingAs($this->client, 'client')->get($path)->assertRedirect(route('client.blocked-account'));
        $this->get(route('client.blocked-account'))->assertOk()->assertSee('Akun Anda Telah Diblokir')
            ->assertSee('Alasan Pemblokiran')->assertSee('mengajukan banding')->assertSee(config('mail.from.address'));
        foreach (['bookings_clinic', 'bookings_grooming', 'bookings_pet_hotel'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }
}
