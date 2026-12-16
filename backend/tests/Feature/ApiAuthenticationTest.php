<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiAuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_customer_can_register_and_receives_the_existing_response_shape(): void
    {
        $response = $this->postJson('/api/register', [
            'name' => 'Customer Test',
            'email' => 'customer@example.com',
            'password' => 'customer-password',
            'password_confirmation' => 'customer-password',
        ]);

        $response
            ->assertCreated()
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    'user' => ['id', 'name', 'email', 'role'],
                    'token',
                    'token_type',
                ],
            ])
            ->assertJsonPath('data.user.role', User::ROLE_CUSTOMER);
    }

    public function test_customer_can_log_in_and_log_out(): void
    {
        $user = User::factory()->create([
            'email' => 'customer@example.com',
            'password' => 'customer-password',
        ]);

        $login = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'customer-password',
        ])->assertOk();

        $login->assertJsonStructure([
            'success',
            'message',
            'data' => [
                'user' => ['id', 'name', 'email', 'role'],
                'token',
                'token_type',
            ],
        ]);

        $this->withToken($login->json('data.token'))
            ->postJson('/api/logout')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_duplicate_email_is_rejected(): void
    {
        User::factory()->create(['email' => 'duplicate@example.com']);

        $this->postJson('/api/register', [
            'name' => 'Duplicate Test',
            'email' => 'duplicate@example.com',
            'password' => 'customer-password',
            'password_confirmation' => 'customer-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_email_array_is_rejected_with_validation_errors(): void
    {
        $this->postJson('/api/login', [
            'email' => ['not', 'an', 'email'],
            'password' => 'customer-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_customer_login_limit_is_five_per_email_and_ip(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/login', [
                'email' => 'first@example.com',
                'password' => 'incorrect-password',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => 'second@example.com',
            'password' => 'incorrect-password',
        ])->assertUnprocessable();

        $this->postJson('/api/login', [
            'email' => 'first@example.com',
            'password' => 'incorrect-password',
        ])->assertTooManyRequests();
    }

    public function test_customer_login_limit_is_twenty_per_ip_across_emails(): void
    {
        for ($attempt = 1; $attempt <= 20; $attempt++) {
            $this->postJson('/api/login', [
                'email' => 'customer'.$attempt.'@example.com',
                'password' => 'incorrect-password',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/login', [
            'email' => 'customer21@example.com',
            'password' => 'incorrect-password',
        ])->assertTooManyRequests();
    }

    public function test_register_limit_is_three_per_ip(): void
    {
        for ($attempt = 1; $attempt <= 3; $attempt++) {
            $this->postJson('/api/register', [
                'name' => 'Customer '.$attempt,
                'email' => 'customer'.$attempt.'@example.com',
                'password' => 'customer-password',
                'password_confirmation' => 'customer-password',
            ])->assertCreated();
        }

        $this->postJson('/api/register', [
            'name' => 'Fourth Customer',
            'email' => 'fourth@example.com',
            'password' => 'customer-password',
            'password_confirmation' => 'customer-password',
        ])->assertTooManyRequests();
    }

    public function test_admin_login_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/admin/login', [
                'email' => 'admin@example.com',
                'password' => 'incorrect-password',
            ])->assertUnprocessable();
        }

        $this->postJson('/api/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'incorrect-password',
        ])->assertTooManyRequests();
    }

    public function test_customer_cannot_log_in_to_the_admin_endpoint(): void
    {
        User::factory()->create([
            'email' => 'customer@example.com',
            'password' => 'customer-password',
        ]);

        $this->postJson('/api/admin/login', [
            'email' => 'customer@example.com',
            'password' => 'customer-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_admin_cannot_log_in_to_the_customer_endpoint(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => 'admin-password',
        ]);
        $admin->role = User::ROLE_ADMIN;
        $admin->save();

        $this->postJson('/api/login', [
            'email' => 'admin@example.com',
            'password' => 'admin-password',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('email');
    }

    public function test_admin_can_log_in_view_profile_and_log_out(): void
    {
        $admin = User::factory()->create([
            'email' => 'admin@example.com',
            'password' => 'admin-password',
        ]);
        $admin->role = User::ROLE_ADMIN;
        $admin->save();

        $login = $this->postJson('/api/admin/login', [
            'email' => 'admin@example.com',
            'password' => 'admin-password',
        ])->assertOk()
            ->assertJsonPath('data.user.role', User::ROLE_ADMIN);

        $token = $login->json('data.token');

        $this->withToken($token)
            ->getJson('/api/admin/profile')
            ->assertOk()
            ->assertJsonPath('data.email', 'admin@example.com');

        $this->withToken($token)
            ->postJson('/api/admin/logout')
            ->assertOk()
            ->assertJsonPath('success', true);
    }

    public function test_customer_is_forbidden_from_admin_profile(): void
    {
        $customer = User::factory()->create();
        $token = $customer->createToken('test-customer')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/admin/profile')
            ->assertForbidden();
    }

    public function test_admin_profile_requires_authentication(): void
    {
        $this->getJson('/api/admin/profile')
            ->assertUnauthorized();
    }
}
