<?php

namespace Tests\Browser\Client;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class RegistrationTest extends DuskTestCase
{
    public function test_client_registration_tc_reg_004_three_character_name_does_not_create_account(): void
    {
        $data = $this->fixture('registration-identity');
        $this->browse(function (Browser $browser) use ($data): void {
            $browser->visitReady('/client-register')->type('#client-name', 'Ana')->type('#client-username', 'client_'.$data['suffix'])->type('#client-phone', $data['phone'])->type('#client-email', $data['email'])->type('#client-password', 'Passw0rd123')->type('#client-password-confirmation', 'Passw0rd123')->click('#client-terms')->press('Daftar Sekarang')->waitForText('Nama lengkap minimal 4 karakter.')->assertPathIs('/client-register');
            $this->assertSame(['users' => 0, 'profiles' => 0, 'vendors' => 0], $this->fixture('inspect-registration', $data['email']));
        });
    }
}
