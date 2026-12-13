<?php

namespace Tests\Feature\Pages;

use Tests\TestCase;

class TermsAndPrivacyPageTest extends TestCase
{
    public function test_user_can_access_terms_and_privacy_page(): void
    {
        $response = $this->get('/terms-and-privacy');

        $response->assertOk()
            ->assertSee('Syarat, Ketentuan')
            ->assertSee('Kebijakan Privasi')
            ->assertSee('Ketentuan Umum &amp; Definisi', false)
            ->assertSee('Data yang Kami Kumpulkan');
    }

    public function test_terms_route_redirects_to_terms_and_privacy_with_terms_tab(): void
    {
        $response = $this->get('/terms');

        $response->assertRedirect(route('terms-and-privacy', ['tab' => 'terms']));
    }

    public function test_privacy_route_redirects_to_terms_and_privacy_with_privacy_tab(): void
    {
        $response = $this->get('/privacy');

        $response->assertRedirect(route('terms-and-privacy', ['tab' => 'privacy']));
    }

    public function test_client_registration_page_contains_terms_and_privacy_links(): void
    {
        $response = $this->withoutVite()->get('/client-register');

        $response->assertOk()
            ->assertSee(route('terms'))
            ->assertSee(route('privacy'));
    }
}
