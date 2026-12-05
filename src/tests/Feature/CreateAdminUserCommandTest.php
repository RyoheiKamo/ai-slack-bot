<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CreateAdminUserCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_creates_admin_user(): void
    {
        $this->artisan('admin:create-user', ['email' => 'admin@example.com'])
            ->expectsQuestion('パスワード（8文字以上）', 'secret-password')
            ->expectsQuestion('パスワード（確認）', 'secret-password')
            ->assertSuccessful();

        $user = User::where('email', 'admin@example.com')->firstOrFail();

        $this->assertSame('admin', $user->name);
        $this->assertTrue(Hash::check('secret-password', $user->password));
    }

    public function test_fails_when_password_confirmation_does_not_match(): void
    {
        $this->artisan('admin:create-user', ['email' => 'admin@example.com'])
            ->expectsQuestion('パスワード（8文字以上）', 'secret-password')
            ->expectsQuestion('パスワード（確認）', 'different-password')
            ->assertFailed();

        $this->assertDatabaseCount('users', 0);
    }

    public function test_fails_when_email_already_exists(): void
    {
        User::factory()->create(['email' => 'admin@example.com']);

        $this->artisan('admin:create-user', ['email' => 'admin@example.com'])
            ->expectsQuestion('パスワード（8文字以上）', 'secret-password')
            ->expectsQuestion('パスワード（確認）', 'secret-password')
            ->assertFailed();

        $this->assertDatabaseCount('users', 1);
    }
}
