<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use stdClass;

/**
 * キュー処理に失敗したジョブ(failed_jobs)の確認・再実行・削除を行う管理API。
 */
class FailedJobController extends Controller
{
    private const EXCEPTION_SUMMARY_LENGTH = 200;

    public function __construct(
        private readonly FailedJobProviderInterface $failer,
    ) {
    }

    public function index(Request $request): JsonResponse
    {
        $query = $this->table();

        if ($request->filled('queue')) {
            $query->where('queue', $request->string('queue'));
        }

        $failedJobs = $query
            ->orderByDesc('failed_at')
            ->orderByDesc('id')
            ->paginate(20);

        return response()->json([
            'data' => array_map(
                fn (stdClass $job) => $this->summary($job),
                $failedJobs->items()
            ),
            'meta' => [
                'current_page' => $failedJobs->currentPage(),
                'last_page' => $failedJobs->lastPage(),
                'per_page' => $failedJobs->perPage(),
                'total' => $failedJobs->total(),
            ],
        ]);
    }

    public function show(string $uuid): JsonResponse
    {
        $job = $this->findOrFail($uuid);
        $payload = $this->decodePayload($job);

        return response()->json([
            'data' => [
                ...$this->summary($job),
                'attempts' => $payload['attempts'] ?? null,
                'max_tries' => $payload['maxTries'] ?? null,
                'exception' => $job->exception,
                'payload' => json_encode(
                    $payload,
                    JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
                ) ?: $job->payload,
            ],
        ]);
    }

    /**
     * 失敗したジョブを元のキューへ戻す。
     * 成功するとfailed_jobsから削除される(queue:retryと同じ挙動)。
     */
    public function retry(string $uuid): JsonResponse
    {
        $job = $this->findOrFail($uuid);

        Artisan::call('queue:retry', ['id' => [$uuid]]);

        Log::info('Failed job retried from admin', [
            'uuid' => $uuid,
            'job_name' => $this->jobName($job),
        ]);

        return response()->json([
            'message' => 'ジョブを再実行キューへ投入しました。',
        ], 202);
    }

    public function destroy(string $uuid): Response
    {
        $job = $this->findOrFail($uuid);

        $this->failer->forget($uuid);

        Log::info('Failed job deleted from admin', [
            'uuid' => $uuid,
            'job_name' => $this->jobName($job),
        ]);

        return response()->noContent();
    }

    private function table(): Builder
    {
        return DB::connection(config('queue.failed.database'))
            ->table(config('queue.failed.table', 'failed_jobs'));
    }

    private function findOrFail(string $uuid): stdClass
    {
        $job = $this->table()->where('uuid', $uuid)->first();

        abort_if($job === null, 404, '指定された失敗ジョブは存在しません。');

        return $job;
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(stdClass $job): array
    {
        return [
            'id' => $job->id,
            'uuid' => $job->uuid,
            'connection' => $job->connection,
            'queue' => $job->queue,
            'job_name' => $this->jobName($job),
            'exception_summary' => Str::limit(
                Str::before(trim($job->exception), "\n"),
                self::EXCEPTION_SUMMARY_LENGTH
            ),
            'failed_at' => Carbon::parse($job->failed_at)->toIso8601String(),
        ];
    }

    private function jobName(stdClass $job): string
    {
        $payload = $this->decodePayload($job);

        return $payload['displayName'] ?? $payload['job'] ?? 'Unknown';
    }

    /**
     * @return array<string, mixed>
     */
    private function decodePayload(stdClass $job): array
    {
        $payload = json_decode($job->payload, true);

        return is_array($payload) ? $payload : [];
    }
}
