<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use RuntimeException;
use Tests\TestCase;

class ApiErrorResponseTest extends TestCase
{
    use RefreshDatabase;

    public function test_api_authentication_and_authorization_errors_use_the_shared_shape(): void
    {
        $this->getJson('/api/admin/stations')
            ->assertUnauthorized()
            ->assertExactJson([
                'success' => false,
                'message' => 'Autentikasi diperlukan.',
                'errors' => [],
            ]);

        $customer = User::factory()->create();

        $this->actingAs($customer, 'sanctum')
            ->getJson('/api/admin/stations')
            ->assertForbidden()
            ->assertExactJson([
                'success' => false,
                'message' => 'Anda tidak memiliki izin untuk melakukan tindakan ini.',
                'errors' => [],
            ]);
    }

    public function test_api_not_found_error_does_not_expose_internal_details(): void
    {
        $this->getJson('/api/unknown-resource')
            ->assertNotFound()
            ->assertExactJson([
                'success' => false,
                'message' => 'Resource tidak ditemukan.',
                'errors' => [],
            ]);
    }

    public function test_api_validation_errors_are_indonesian_even_if_app_locale_is_english(): void
    {
        $admin = User::factory()->create();
        $admin->role = User::ROLE_ADMIN;
        $admin->save();
        $this->actingAs($admin, 'sanctum');
        app()->setLocale('en');

        $this->postJson('/api/admin/stations', [])
            ->assertUnprocessable()
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Data yang dikirim tidak valid.')
            ->assertJsonPath('errors.code.0', 'kode wajib diisi.')
            ->assertJsonStructure(['success', 'message', 'errors']);
    }

    public function test_api_rate_limit_error_uses_the_shared_shape(): void
    {
        for ($attempt = 0; $attempt < 60; $attempt++) {
            $this->getJson('/api/stations')->assertOk();
        }

        $this->getJson('/api/stations')
            ->assertTooManyRequests()
            ->assertExactJson([
                'success' => false,
                'message' => 'Terlalu banyak permintaan. Silakan coba kembali nanti.',
                'errors' => [],
            ]);
    }

    public function test_api_server_error_does_not_leak_exception_details(): void
    {
        Route::get('/api/testing-server-error', function (): never {
            throw new RuntimeException('private internal diagnostic');
        });

        $this->getJson('/api/testing-server-error')
            ->assertInternalServerError()
            ->assertExactJson([
                'success' => false,
                'message' => 'Terjadi kesalahan pada server.',
                'errors' => [],
            ])
            ->assertDontSee('private internal diagnostic');
    }
}
