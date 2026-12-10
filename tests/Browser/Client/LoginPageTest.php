<?php

namespace Tests\Browser\Client;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class LoginPageTest extends DuskTestCase
{
    public function test_client_can_view_login_page(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visitReady('/client-login')
                ->waitForText('Masuk Sekarang')
                ->assertPathIs('/client-login')
                ->assertSee('Masuk Sekarang')
                ->screenshot('client-login-page');
        });
    }
}
