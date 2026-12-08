<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    // ثبت نام موفق
    public function test_user_can_register_and_receive_token(): void
    {
        $payload = [
            'name' => 'مبینا موسوی',
            'username' => 'mobina_dev',
            'phone' => '09111234567',
            'email' => 'mobina@example.com',
            'password' => 'Password123!',
            'password_confirmation' => 'Password123!',
        ];

        $response = $this->postJson('/api/register', $payload);

        $response->assertOk()
            ->assertJsonStructure([
                'message',
                'access_token',
                'token_type',
                'user' => [
                    'id',
                    'name',
                    'email',
                ],
            ])
            ->assertJson([
                'token_type' => 'Bearer',
            ]);

        $this->assertDatabaseHas('users', [
            'email' => 'mobina@example.com',
            'username' => 'mobina_dev',
        ]);

        $user = User::where('email', 'mobina@example.com')->first();
        $this->assertNotNull($user);
        $this->assertTrue(Hash::check('Password123!', $user->password));
        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'auth_token',
        ]);
    }

    // خطای ولیدیشن ثبت نام
    public function test_register_fails_validation_on_invalid_or_duplicate_data(): void
    {
        User::factory()->create([
            'email' => 'taken@example.com',
            'username' => 'taken_user',
        ]);

        // ایمیل تکراری، یوزرنیم تکراری، رمز کوتاه و تاییدنشده
        $response = $this->postJson('/api/register', [
            'name' => 'Test',
            'username' => 'taken_user',
            'email' => 'taken@example.com',
            'password' => '123',
            'password_confirmation' => '456',
        ]);

        $response->assertStatus(422)
            ->assertJsonValidationErrors([
                'username',
                'email',
                'password',
            ]);
    }

    // ورود موفق
    public function test_user_can_login_with_valid_credentials(): void
    {
        $password = 'Password123!';
        $user = User::factory()->create([
            'email' => 'login@example.com',
            'password' => Hash::make($password),
        ]);

        $response = $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => $password,
        ]);

        $response->assertOk()
            ->assertJsonStructure([
                'message',
                'access_token',
                'token_type',
                'user' => [
                    'id',
                    'email',
                ],
            ])
            ->assertJson([
                'token_type' => 'Bearer',
                'user' => [
                    'id' => $user->id,
                    'email' => $user->email,
                ],
            ]);

        $this->assertDatabaseHas('personal_access_tokens', [
            'tokenable_id' => $user->id,
            'name' => 'auth_token',
        ]);
    }

    // ورود ناموفق
    public function test_login_fails_with_wrong_password_or_nonexistent_email(): void
    {
        $user = User::factory()->create([
            'email' => 'real@example.com',
            'password' => Hash::make('CorrectPass123!'),
        ]);

        // رمز اشتباه
        $this->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'WrongPass123!',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);

        // ایمیل ناموجود
        $this->postJson('/api/login', [
            'email' => 'unknown@example.com',
            'password' => 'CorrectPass123!',
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email']);
    }

    // محافظت از روت ها
    public function test_protected_routes_require_authentication(): void
    {
        $this->getJson('/api/v1/user')->assertUnauthorized();
        $this->postJson('/api/v1/logout')->assertUnauthorized();
        $this->getJson('/api/v1/workspaces')->assertUnauthorized();
    }

    // دریافت اطلاعات کاربر وخروج
    public function test_token_can_fetch_current_user_and_is_deleted_on_logout(): void
    {
        $user = User::factory()->create([
            'email' => 'session@example.com',
        ]);

        $token = $user->createToken('auth_token')->plainTextToken;

        $this->withToken($token)
            ->getJson('/api/v1/user')
            ->assertOk()
            ->assertJson([
                'user'=>[
                'id' => $user->id,
                'email' => 'session@example.com',
                ],
            ]);

        $this->withToken($token)
            ->postJson('/api/v1/logout')
            ->assertOk()
            ->assertJsonStructure(['message']);

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }
}