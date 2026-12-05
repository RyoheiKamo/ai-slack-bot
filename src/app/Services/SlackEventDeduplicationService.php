<?php

namespace App\Services;

use Illuminate\Support\Facades\Redis;

class SlackEventDeduplicationService
{
    private const TTL_SECONDS = 600;

    /**
     * 初回イベントならtrue、処理済みならfalse
     */
    public function acquire(string $eventId): bool
    {
        $key = "slack:event:{$eventId}";

        $result = Redis::connection()->set(
            $key,
            'processed',
            'EX',
            self::TTL_SECONDS,
            'NX'
        );

        // phpredis は true/false、predis は Status('OK')/null を返すため真偽値で判定する
        return (bool) $result;
    }
}
