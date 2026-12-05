<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class FailedJobApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->create(), 'web');
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createFailedJob(array $overrides = []): string
    {
        $uuid = $overrides['uuid'] ?? (string) Str::uuid();
        $displayName = $overrides['display_name'] ?? 'App\\Jobs\\ProcessSlackMessageJob';

        DB::table('failed_jobs')->insert([
            'uuid' => $uuid,
            'connection' => $overrides['connection'] ?? 'redis',
            'queue' => $overrides['queue'] ?? 'default',
            'payload' => json_encode([
                'uuid' => $uuid,
                'displayName' => $displayName,
                'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
                'maxTries' => 3,
                'attempts' => 3,
                'data' => [
                    'commandName' => $displayName,
                    'command' => 'O:8:"stdClass":0:{}',
                ],
            ]),
            'exception' => $overrides['exception']
                ?? "RuntimeException: OpenAI APIへの接続に失敗しました。 in /var/www/html/app/Services/OpenAIService.php:52\nStack trace:\n#0 {main}",
            'failed_at' => $overrides['failed_at'] ?? now(),
        ]);

        return $uuid;
    }

    public function test_failed_job_list_can_be_fetched(): void
    {
        $uuid = $this->createFailedJob();

        $this->getJson('/api/admin/failed-jobs')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $uuid)
            ->assertJsonPath('data.0.queue', 'default')
            ->assertJsonPath('data.0.connection', 'redis')
            ->assertJsonPath('data.0.job_name', 'App\\Jobs\\ProcessSlackMessageJob')
            ->assertJsonPath(
                'data.0.exception_summary',
                'RuntimeException: OpenAI APIへの接続に失敗しました。 in /var/www/html/app/Services/OpenAIService.php:52'
            )
            ->assertJsonStructure([
                'data' => [
                    '*' => ['id', 'uuid', 'connection', 'queue', 'job_name', 'exception_summary', 'failed_at'],
                ],
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ]);
    }

    public function test_failed_jobs_are_ordered_by_failed_at_desc(): void
    {
        $old = $this->createFailedJob(['failed_at' => now()->subDay()]);
        $new = $this->createFailedJob(['failed_at' => now()]);

        $this->getJson('/api/admin/failed-jobs')
            ->assertOk()
            ->assertJsonPath('data.0.uuid', $new)
            ->assertJsonPath('data.1.uuid', $old);
    }

    public function test_failed_jobs_are_paginated(): void
    {
        for ($i = 0; $i < 21; $i++) {
            $this->createFailedJob();
        }

        $this->getJson('/api/admin/failed-jobs?page=2')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('meta.last_page', 2)
            ->assertJsonPath('meta.total', 21);
    }

    public function test_can_filter_by_queue(): void
    {
        $this->createFailedJob(['queue' => 'default']);
        $persist = $this->createFailedJob(['queue' => 'persist']);

        $this->getJson('/api/admin/failed-jobs?queue=persist')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.uuid', $persist);
    }

    public function test_failed_job_detail_can_be_fetched(): void
    {
        $uuid = $this->createFailedJob();

        $response = $this->getJson("/api/admin/failed-jobs/{$uuid}")
            ->assertOk()
            ->assertJsonPath('data.uuid', $uuid)
            ->assertJsonPath('data.attempts', 3)
            ->assertJsonPath('data.max_tries', 3)
            ->assertJsonPath('data.job_name', 'App\\Jobs\\ProcessSlackMessageJob');

        $this->assertStringContainsString('Stack trace:', $response->json('data.exception'));
        $this->assertSame(
            'App\\Jobs\\ProcessSlackMessageJob',
            json_decode($response->json('data.payload'), true)['displayName']
        );
    }

    public function test_failed_job_detail_returns_404_when_not_found(): void
    {
        $this->getJson('/api/admin/failed-jobs/' . Str::uuid())
            ->assertNotFound();
    }

    public function test_failed_job_can_be_retried(): void
    {
        Queue::fake();

        $uuid = $this->createFailedJob();

        $this->postJson("/api/admin/failed-jobs/{$uuid}/retry")
            ->assertStatus(202);

        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $uuid]);
        $this->assertCount(1, Queue::pushedRaw());
    }

    public function test_retry_returns_404_when_not_found(): void
    {
        Queue::fake();

        $this->postJson('/api/admin/failed-jobs/' . Str::uuid() . '/retry')
            ->assertNotFound();

        $this->assertCount(0, Queue::pushedRaw());
    }

    public function test_failed_job_can_be_deleted(): void
    {
        $uuid = $this->createFailedJob();
        $other = $this->createFailedJob();

        $this->deleteJson("/api/admin/failed-jobs/{$uuid}")
            ->assertNoContent();

        $this->assertDatabaseMissing('failed_jobs', ['uuid' => $uuid]);
        $this->assertDatabaseHas('failed_jobs', ['uuid' => $other]);
    }

    public function test_delete_returns_404_when_not_found(): void
    {
        $this->deleteJson('/api/admin/failed-jobs/' . Str::uuid())
            ->assertNotFound();
    }
}
