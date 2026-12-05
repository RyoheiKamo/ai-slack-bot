<?php

namespace Database\Factories;

use App\Models\OpenAIUsageLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<OpenAIUsageLog>
 */
class OpenAIUsageLogFactory extends Factory
{
    public function definition(): array
    {
        $inputTokens = fake()->numberBetween(100, 5000);
        $outputTokens = fake()->numberBetween(50, 2000);

        return [
            'model' => 'gpt-5',
            'input_tokens' => $inputTokens,
            'output_tokens' => $outputTokens,
            'total_tokens' => $inputTokens + $outputTokens,
            'requested_at' => now(),
        ];
    }
}
