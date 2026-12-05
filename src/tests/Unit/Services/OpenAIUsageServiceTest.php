<?php

namespace Tests\Unit\Services;

use App\Models\OpenAIUsageLog;
use App\Services\OpenAIUsageService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class OpenAIUsageServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_records_openai_usage(): void
    {
        $service = app(OpenAIUsageService::class);

        $usageLog = $service->record(
            model: 'gpt-5',
            inputTokens: 1200,
            outputTokens: 300,
            totalTokens: 1500,
        );

        $this->assertDatabaseHas('openai_usage_logs', [
            'model' => 'gpt-5',
            'input_tokens' => 1200,
            'output_tokens' => 300,
            'total_tokens' => 1500,
        ]);

        $this->assertInstanceOf(
            OpenAIUsageLog::class,
            $usageLog
        );

        $this->assertNotNull(
            $usageLog->requested_at
        );
    }
}
