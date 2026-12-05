<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

class OpenAIService
{
    private const ENDPOINT = 'https://api.openai.com/v1/responses';

    public function __construct(
        private readonly OpenAIUsageService $usageService,
    ) {
    }

    /**
     * 会話履歴をOpenAIへ送信し、生成されたテキストを返す。
     *
     * @param array<int, array<string, mixed>> $messages
     */
    public function generateReply(array $messages): string
    {
        if ($messages === []) {
            throw new RuntimeException('OpenAIへ送信する会話履歴が空です。');
        }

        $apiKey = config('services.openai.api_key');

        if (! is_string($apiKey) || $apiKey === '') {
            throw new RuntimeException('OPENAI_API_KEYが設定されていません。');
        }

        $input = $this->normalizeMessages($messages);

        if ($input === []) {
            throw new RuntimeException(
                'OpenAIへ送信可能な会話履歴がありません。'
            );
        }

        try {
            $response = Http::withToken($apiKey)
                ->acceptJson()
                ->timeout(config('services.openai.timeout', 30))
                ->retry(2, 500, throw: false)
                ->post(self::ENDPOINT, [
                    'model' => config('services.openai.model'),
                    'instructions' => config('openai.instructions'),
                    'input' => $input,
                ]);
        } catch (ConnectionException $e) {
            Log::error('OpenAI API connection failed', [
                'message' => $e->getMessage(),
            ]);

            throw new RuntimeException(
                'OpenAI APIへの接続に失敗しました。',
                previous: $e
            );
        }

        if (! $response->successful()) {
            $errorCode = $response->json('error.code');

            Log::error('OpenAI API request failed', [
                'status' => $response->status(),
                'request_id' => $response->header('x-request-id'),
                'error_code' => $errorCode,
                'error' => $response->json('error'),
            ]);

            throw new RuntimeException(
                $this->createExceptionMessage($errorCode)
            );
        }

        $reply = $this->extractOutputText($response->json());

        if ($reply === '') {
            Log::warning('OpenAI API returned no text output', [
                'response_id' => $response->json('id'),
                'status' => $response->json('status'),
            ]);

            throw new RuntimeException(
                'OpenAI APIから回答テキストを取得できませんでした。'
            );
        }

        Log::info('OpenAI response generated', [
            'response_id' => $response->json('id'),
            'request_id' => $response->header('x-request-id'),
            'model' => $response->json('model'),
            'input_tokens' => $response->json('usage.input_tokens'),
            'output_tokens' => $response->json('usage.output_tokens'),
            'total_tokens' => $response->json('usage.total_tokens'),
            'processing_ms' => $response->header('openai-processing-ms'),
        ]);

        $this->recordUsage($response->json());

        return $reply;
    }

    /**
     * レスポンスのusageを使用量ログとして保存する。
     *
     * ログ保存の失敗でSlackへの回答を止めないよう、例外は握りつぶして記録のみ行う。
     *
     * @param array<string, mixed> $response
     */
    private function recordUsage(array $response): void
    {
        $usage = $response['usage'] ?? null;

        if (! is_array($usage)) {
            Log::warning('OpenAI API returned no usage', [
                'response_id' => $response['id'] ?? null,
            ]);

            return;
        }

        $model = $response['model'] ?? config('services.openai.model');
        $inputTokens = (int) ($usage['input_tokens'] ?? 0);
        $outputTokens = (int) ($usage['output_tokens'] ?? 0);

        try {
            $this->usageService->record(
                model: is_string($model) && $model !== '' ? $model : 'unknown',
                inputTokens: $inputTokens,
                outputTokens: $outputTokens,
                totalTokens: (int) ($usage['total_tokens'] ?? $inputTokens + $outputTokens),
            );
        } catch (Throwable $e) {
            Log::error('Failed to record OpenAI usage', [
                'response_id' => $response['id'] ?? null,
                'message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Redis等から取得した会話履歴を、
     * OpenAI Responses APIへ送信可能な形式へ変換する。
     *
     * created_at 等のアプリ内部用データはOpenAIへ送信しない。
     *
     * @param array<int, array<string, mixed>> $messages
     * @return array<int, array{role: string, content: string}>
     */
    private function normalizeMessages(array $messages): array
    {
        $normalized = [];

        foreach ($messages as $message) {
            $role = $message['role'] ?? null;
            $content = $message['content'] ?? null;

            if (! is_string($role) || ! is_string($content)) {
                continue;
            }

            if (! in_array($role, ['user', 'assistant'], true)) {
                continue;
            }

            if ($content === '') {
                continue;
            }

            $normalized[] = [
                'role' => $role,
                'content' => $content,
            ];
        }

        return $normalized;
    }

    /**
     * Responses APIのoutput配列から全output_textを抽出する。
     *
     * @param array<string, mixed> $response
     */
    private function extractOutputText(array $response): string
    {
        $texts = [];

        foreach ($response['output'] ?? [] as $outputItem) {
            if (($outputItem['type'] ?? null) !== 'message') {
                continue;
            }

            foreach ($outputItem['content'] ?? [] as $contentItem) {
                if (($contentItem['type'] ?? null) !== 'output_text') {
                    continue;
                }

                $text = $contentItem['text'] ?? null;

                if (is_string($text) && $text !== '') {
                    $texts[] = $text;
                }
            }
        }

        return trim(implode("\n", $texts));
    }

    /**
     * OpenAI APIエラーコードに対応するユーザー向けメッセージを返却する。
     */
    private function createExceptionMessage(?string $errorCode): string
    {
        return match ($errorCode) {
            'insufficient_quota',
            'credit_balance_exhausted'
            => '現在OpenAI APIの利用枠が不足しています。管理者へお問い合わせください。',

            'invalid_api_key'
            => 'OpenAI APIキーが正しく設定されていません。管理者へお問い合わせください。',

            'rate_limit_exceeded'
            => '現在アクセスが集中しています。しばらくしてから再度お試しください。',

            'context_length_exceeded'
            => '送信内容が長すぎます。入力内容を短くして再度お試しください。',

            'model_not_found'
            => '指定されたAIモデルが利用できません。管理者へお問い合わせください。',

            default
            => 'OpenAI APIで予期しないエラーが発生しました。しばらくしてから再度お試しください。',
        };
    }
}
