<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    public function test_api_responses_carry_security_headers_even_for_errors(): void
    {
        foreach ([$this->getJson('/api/v1/health'), $this->getJson('/api/v1/agency/context'), $this->getJson('/api/v1/nope')] as $response) {
            $response->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('X-Frame-Options', 'DENY')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
                ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
            $this->assertFalse($response->headers->has('Strict-Transport-Security'), 'HSTS only over HTTPS');
        }
    }

    public function test_signed_in_responses_are_never_stored_and_https_gets_hsts(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $res = $this->asStaffOf($this->ownerOf($agency), $agency)->getJson('/api/v1/agency/context')->assertOk();
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));

        $this->get('https://localhost/api/v1/health', ['Accept' => 'application/json'])
            ->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }
}
