<?php

namespace Tests\Feature;

use App\Services\OpenAIService;
use App\Services\OpenAIUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class OpenAIServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Config::set('services.openai.api_key', 'test-api-key');
        Config::set('services.openai.model', 'gpt-test');
        Config::set('services.openai.timeout', 30);
    }

    public function test_generate_reply_returns_output_text(): void
    {
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response([
                'id' => 'resp_test',
                'status' => 'completed',
                'model' => 'gpt-test',
                'output' => [
                    [
                        'type' => 'message',
                        'content' => [
                            [
                                'type' => 'output_text',
                                'text' => 'PHPはプログラミング言語です。',
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $service = app(OpenAIService::class);

        $reply = $service->generateReply([
            [
                'role' => 'user',
                'content' => 'PHPとは？',
            ],
        ]);

        $this->assertSame(
            'PHPはプログラミング言語です。',
            $reply
        );

        Http::assertSent(function ($request) {
            return $request->url()
                === 'https://api.openai.com/v1/responses'
                && $request['model'] === 'gpt-test'
                && $request['input'] === [
                    [
                        'role' => 'user',
                        'content' => 'PHPとは？',
                    ],
                ];
        });
    }

    public function test_generate_reply_throws_exception_when_api_key_is_invalid(): void
    {
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response([
                'error' => [
                    'code' => 'invalid_api_key',
                    'message' => 'Invalid API key',
                ],
            ], 401),
        ]);

        $service = app(OpenAIService::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'OpenAI APIキーが正しく設定されていません。管理者へお問い合わせください。'
        );

        $service->generateReply([
            [
                'role' => 'user',
                'content' => 'PHPとは？',
            ],
        ]);
    }

    public function test_generate_reply_throws_exception_when_quota_is_exceeded(): void
    {
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response([
                'error' => [
                    'code' => 'insufficient_quota',
                    'message' => 'Quota exceeded',
                ],
            ], 429),
        ]);

        $service = app(OpenAIService::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            '現在OpenAI APIの利用枠が不足しています。管理者へお問い合わせください。'
        );

        $service->generateReply([
            [
                'role' => 'user',
                'content' => 'PHPとは？',
            ],
        ]);
    }

    public function test_generate_reply_throws_exception_when_output_text_is_missing(): void
    {
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response([
                'id' => 'resp_test',
                'status' => 'completed',
                'model' => 'gpt-test',
                'output' => [],
            ], 200),
        ]);

        $service = app(OpenAIService::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'OpenAI APIから回答テキストを取得できませんでした。'
        );

        $service->generateReply([
            [
                'role' => 'user',
                'content' => 'PHPとは？',
            ],
        ]);
    }

    public function test_generate_reply_throws_exception_when_api_key_is_missing(): void
    {
        Config::set('services.openai.api_key', '');

        $service = app(OpenAIService::class);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage(
            'OPENAI_API_KEYが設定されていません。'
        );

        $service->generateReply([
            [
                'role' => 'user',
                'content' => 'PHPとは？',
            ],
        ]);
    }

    public function test_generate_reply_records_usage(): void
    {
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response(
                $this->successResponse(usage: [
                    'input_tokens' => 1200,
                    'output_tokens' => 300,
                    'total_tokens' => 1500,
                ]),
                200
            ),
        ]);

        app(OpenAIService::class)->generateReply([
            ['role' => 'user', 'content' => 'PHPとは？'],
        ]);

        $this->assertDatabaseCount('openai_usage_logs', 1);
        $this->assertDatabaseHas('openai_usage_logs', [
            'model' => 'gpt-test',
            'input_tokens' => 1200,
            'output_tokens' => 300,
            'total_tokens' => 1500,
        ]);
    }

    public function test_generate_reply_does_not_record_usage_when_usage_is_missing(): void
    {
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response(
                $this->successResponse(),
                200
            ),
        ]);

        $reply = app(OpenAIService::class)->generateReply([
            ['role' => 'user', 'content' => 'PHPとは？'],
        ]);

        $this->assertSame('PHPはプログラミング言語です。', $reply);
        $this->assertDatabaseCount('openai_usage_logs', 0);
    }

    public function test_generate_reply_does_not_record_usage_when_request_fails(): void
    {
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response([
                'error' => ['code' => 'rate_limit_exceeded'],
                'usage' => ['input_tokens' => 1, 'output_tokens' => 1, 'total_tokens' => 2],
            ], 429),
        ]);

        try {
            app(OpenAIService::class)->generateReply([
                ['role' => 'user', 'content' => 'PHPとは？'],
            ]);
            $this->fail('RuntimeException was not thrown.');
        } catch (RuntimeException) {
            // expected
        }

        $this->assertDatabaseCount('openai_usage_logs', 0);
    }

    public function test_generate_reply_returns_reply_even_if_usage_recording_fails(): void
    {
        Http::fake([
            'https://api.openai.com/v1/responses' => Http::response(
                $this->successResponse(usage: [
                    'input_tokens' => 10,
                    'output_tokens' => 5,
                    'total_tokens' => 15,
                ]),
                200
            ),
        ]);

        $usageService = Mockery::mock(OpenAIUsageService::class);
        $usageService->shouldReceive('record')
            ->once()
            ->andThrow(new RuntimeException('DB error'));

        $this->app->instance(OpenAIUsageService::class, $usageService);

        $reply = app(OpenAIService::class)->generateReply([
            ['role' => 'user', 'content' => 'PHPとは？'],
        ]);

        $this->assertSame('PHPはプログラミング言語です。', $reply);
    }

    /**
     * @param  array<string, int>|null  $usage
     * @return array<string, mixed>
     */
    private function successResponse(?array $usage = null): array
    {
        $response = [
            'id' => 'resp_test',
            'status' => 'completed',
            'model' => 'gpt-test',
            'output' => [
                [
                    'type' => 'message',
                    'content' => [
                        [
                            'type' => 'output_text',
                            'text' => 'PHPはプログラミング言語です。',
                        ],
                    ],
                ],
            ],
        ];

        if ($usage !== null) {
            $response['usage'] = $usage;
        }

        return $response;
    }
}
