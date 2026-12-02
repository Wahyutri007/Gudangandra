<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class ProxyHttpsTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('loopbackAddresses')]
    public function test_ngrok_uses_https_for_assets_forms_and_auth_redirects(string $proxy): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => $proxy])
            ->withHeaders(['X-Forwarded-Proto' => 'https']);

        $this->get('http://warehouse.ngrok-free.app/login')->assertOk()
            ->assertSee('href="https://warehouse.ngrok-free.app/build/assets/', false)
            ->assertSee('src="https://warehouse.ngrok-free.app/build/assets/', false)
            ->assertSee('action="https://warehouse.ngrok-free.app/login"', false)
            ->assertDontSee('http://warehouse.ngrok-free.app', false);

        $this->get('http://warehouse.ngrok-free.app/')
            ->assertRedirect('https://warehouse.ngrok-free.app/login');
    }

    public static function loopbackAddresses(): array
    {
        return [['127.0.0.1'], ['::1']];
    }

    public function test_direct_local_requests_keep_working_without_a_tls_server(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->get('http://localhost:8000/login')->assertOk()
            ->assertSee('href="http://localhost:8000/build/assets/', false)
            ->assertSee('action="http://localhost:8000/login"', false);
    }

    public function test_forwarded_https_headers_from_an_untrusted_client_are_ignored(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])
            ->withHeaders(['X-Forwarded-Proto' => 'https'])
            ->get('http://warehouse.example/login')->assertOk()
            ->assertSee('action="http://warehouse.example/login"', false);
    }
}
