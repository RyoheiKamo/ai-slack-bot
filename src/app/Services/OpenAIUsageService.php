<?php

namespace App\Services;

use App\Models\OpenAIUsageLog;

class OpenAIUsageService
{
    public function record(
        string $model,
        int $inputTokens,
        int $outputTokens,
        int $totalTokens,
    ): OpenAIUsageLog {
        return OpenAIUsageLog::create([
            'model' => $model,
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'total_tokens' => $totalTokens,
            'requested_at' => now(),
        ]);
    }
}
