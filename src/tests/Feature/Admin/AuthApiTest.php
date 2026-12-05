<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AuthApiTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 管理画面(SPA)からのリクエストとしてSanctumにセッション認証させるためのヘッダー。
     */
    private const SPA_HEADERS = [
        'Referer' => 'http://localhost:5173/admin/login',
    ];

    private function createAdmin(): User
    {
        return User::factory()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'secret-password',
        ]);
    }

    public function test_admin_can_login_and_fetch_me(): void
    {
        $admin = $this->createAdmin();

        $this->withHeaders(self::SPA_HEADERS)
            ->postJson('/api/admin/login', [
                'email' => 'admin@example.com',
                'password' => 'secret-password',
            ])
            ->assertOk()
            ->assertExactJson([
                'data' => [
                    'id' => $admin->id,
                    'name' => 'Admin',
                    'email' => 'admin@example.com',
                ],
            ]);

        $this->assertAuthenticatedAs($admin, 'web');

        $this->withHeaders(self::SPA_HEADERS)
            ->getJson('/api/admin/me')
            ->assertOk()
            ->assertJsonPath('data.email', 'admin@example.com');
    }

    public function test_login_fails_with_wrong_password(): void
    {
        $this->createAdmin();

        $this->withHeaders(self::SPA_HEADERS)
            ->postJson('/api/admin/login', [
                'email' => 'admin@example.com',
                'password' => 'wrong-password',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        $this->assertGuest('web');
    }

    public function test_login_requires_email_and_password(): void
    {
        $this->withHeaders(self::SPA_HEADERS)
            ->postJson('/api/admin/login', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_login_is_rate_limited(): void
    {
        $this->createAdmin();

        for ($i = 0; $i < 5; $i++) {
            $this->withHeaders(self::SPA_HEADERS)
                ->postJson('/api/admin/login', [
                    'email' => 'admin@example.com',
                    'password' => 'wrong-password',
                ])
                ->assertStatus(422);
        }

        $this->withHeaders(self::SPA_HEADERS)
            ->postJson('/api/admin/login', [
                'email' => 'admin@example.com',
                'password' => 'secret-password',
            ])
            ->assertStatus(429);

        $this->assertGuest('web');
    }

    public function test_admin_can_logout(): void
    {
        $this->createAdmin();

        $this->withHeaders(self::SPA_HEADERS)
            ->postJson('/api/admin/login', [
                'email' => 'admin@example.com',
                'password' => 'secret-password',
            ])
            ->assertOk();

        $this->withHeaders(self::SPA_HEADERS)
            ->postJson('/api/admin/logout')
            ->assertNoContent();

        $this->assertGuest('web');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function protectedEndpoints(): array
    {
        return [
            'me' => ['/api/admin/me'],
            'conversations' => ['/api/admin/conversations'],
            'conversation detail' => ['/api/admin/conversations/1'],
            'slack channels' => ['/api/admin/slack-channels'],
            'slack users' => ['/api/admin/slack-users'],
            'failed jobs' => ['/api/admin/failed-jobs'],
            'failed job detail' => ['/api/admin/failed-jobs/9b2f6c1e-0000-4000-8000-000000000000'],
        ];
    }

    #[DataProvider('protectedEndpoints')]
    public function test_admin_endpoints_require_authentication(string $uri): void
    {
        $this->withHeaders(self::SPA_HEADERS)
            ->getJson($uri)
            ->assertUnauthorized();
    }

    public function test_logout_requires_authentication(): void
    {
        $this->withHeaders(self::SPA_HEADERS)
            ->postJson('/api/admin/logout')
            ->assertUnauthorized();
    }

    public function test_failed_job_mutations_require_authentication(): void
    {
        $uuid = '9b2f6c1e-0000-4000-8000-000000000000';

        $this->withHeaders(self::SPA_HEADERS)
            ->postJson("/api/admin/failed-jobs/{$uuid}/retry")
            ->assertUnauthorized();

        $this->withHeaders(self::SPA_HEADERS)
            ->deleteJson("/api/admin/failed-jobs/{$uuid}")
            ->assertUnauthorized();
    }
}
