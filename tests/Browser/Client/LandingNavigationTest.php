<?php

namespace Tests\Browser\Client;

use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

class LandingNavigationTest extends DuskTestCase
{
    public function test_mobile_landing_navigation_closes_after_choosing_services(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->resize(390, 844)->visitReady('/')->waitFor('button[aria-label="Buka navigasi"]')->click('button[aria-label="Buka navigasi"]')->waitUntil('document.querySelector("[data-flux-sidebar]").getBoundingClientRect().left >= 0');
            $browser->with('[data-flux-sidebar]', fn (Browser $sidebar) => $sidebar->clickLink('Layanan'));
            $browser->waitUntil('location.hash === "#services"')->assertFragmentIs('services');
            $browser->waitUntil('document.querySelector("[data-flux-sidebar]").getBoundingClientRect().right <= 0');
            $browser->waitUntil('(()=>{const heading=document.getElementById("services-heading");if(!heading)return false;const r=heading.getBoundingClientRect();return r.bottom>0&&r.top<innerHeight;})()', 10, 'The selected services section should enter the mobile viewport.');
        });
    }
}
