<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\OpenAIUsageLog>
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
