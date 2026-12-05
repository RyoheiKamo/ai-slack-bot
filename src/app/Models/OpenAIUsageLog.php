<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class OpenAIUsageLog extends Model
{
    use HasFactory;

    protected $table = 'openai_usage_logs';

    protected $fillable = [
        'model',
        'input_tokens',
        'output_tokens',
        'total_tokens',
        'requested_at',
    ];

    protected function casts(): array
    {
        return [
            'input_tokens' => 'integer',
            'output_tokens' => 'integer',
            'total_tokens' => 'integer',
            'requested_at' => 'datetime',
        ];
    }
}
