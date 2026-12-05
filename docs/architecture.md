# アーキテクチャ

このドキュメントでは、Slack のメンションから返信までの処理の流れ、会話履歴の保存方法、データ構造を説明します。

## 処理の全体像

処理は大きく 2 つの流れに分かれます。

1. **返信の流れ**：Slack からのイベントを受け取り、OpenAI で回答を作ってスレッドに返す（リアルタイム）
2. **永続化の流れ**：しばらくやり取りのない会話を Redis から MySQL へ移す（定期実行）

### 1. 返信の流れ

```mermaid
sequenceDiagram
    participant S as Slack
    participant A as app（PHP-FPM）
    participant R as Redis
    participant W as queue-worker
    participant O as OpenAI
    participant D as MySQL

    S->>A: POST /api/slack/events（app_mention）
    A->>A: 署名検証（SlackSignatureService）
    A->>R: event_id で重複チェック（SET NX, 10 分）
    A->>R: ProcessSlackMessageJob を投入
    A-->>S: 200 {"ok": true}（3 秒以内に応答）
    R->>W: ジョブ取得
    W->>D: Slack ユーザー / チャンネルを登録・更新
    W->>R: ユーザー発言を会話履歴に追加
    W->>R: 会話履歴を取得
    W->>W: トークン上限で履歴を切り詰め
    W->>O: Responses API で回答生成
    W->>D: トークン使用量を記録
    W->>R: 回答を会話履歴に追加
    W->>S: chat.postMessage でスレッドに返信
```

ポイント：

- **すぐに 200 を返し、重い処理はキューで行う**。Slack はイベントに 3 秒以内の応答を求め、応答がないと同じイベントを再送します。
- **再送は `event_id` で弾く**。Redis に `slack:event:{event_id}` を `SET NX`（10 分で失効）で書き込み、すでにあれば処理しません。
- **対象は `app_mention` のみ**。ボット自身や他のボットの発言（`bot_id` 付き）は無視します。
- **スレッド単位で会話を区別する**。キーは `channel` と `thread_ts`（スレッド外のメンションならそのメッセージの `ts`）です。
- **`/reset`**：メンションを除いた本文が `/reset` のときは、OpenAI を呼ばずにそのスレッドの履歴を消して完了を返信します。
- **エラー時もユーザーに伝える**。OpenAI の利用枠不足・レート制限・API キー不備などは、利用者向けのメッセージに変換してスレッドに返信します。

### 2. 永続化の流れ

```mermaid
sequenceDiagram
    participant Sch as scheduler
    participant R as Redis
    participant W as queue-worker
    participant D as MySQL

    loop 5 分ごと
        Sch->>R: 最終更新から 30 分以上経った会話を検索
        Sch->>R: 会話ごとに PersistChatHistoryJob を投入
    end
    R->>W: ジョブ取得
    W->>R: 会話履歴を取得
    W->>D: conversations / conversation_messages に保存（トランザクション）
    W->>R: Redis の会話履歴を削除
```

- 定期処理の定義は `src/routes/console.php` にあります（`ChatHistoryPersistenceDispatcher::dispatchInactiveConversations(30)`）。
- メッセージは Redis 上で発行した UUID（`message_id`）を一意キーとして保存するため、ジョブが再実行されても重複しません。
- 永続化後に同じスレッドでやり取りが再開した場合、OpenAI へ送る文脈は Redis に残っている分（再開後の発言）だけです。

## Redis のデータ構造

| キー | 型 | 内容 | 有効期限 |
|---|---|---|---|
| `slack:chat:{channel}:{thread_ts}` | List | 会話履歴。各要素は `{"id", "role", "content", "created_at", "slack_user_id"}` の JSON | 最終更新から 24 時間 |
| `slack:chat:updated` | Sorted Set | 会話ごとの最終更新時刻（score は UNIX 時刻）。永続化対象の検索に使う | なし |
| `slack:event:{event_id}` | String | 処理済みイベントの印（重複排除） | 10 分 |
| `queues:default` ほか | List など | Laravel のキュー（`QUEUE_CONNECTION=redis` のとき） | — |

※ 実際のキー名には Laravel の Redis プレフィックス（`REDIS_PREFIX`。未設定なら `APP_NAME` から作られ、既定は `laravel-database-`）が付きます。

会話履歴は 1 スレッドあたり最新 20 件まで保持します。

## OpenAI へ送る履歴の上限

`ConversationHistoryLimiter` が、新しいメッセージから順にトークン数を見積もり、`config/openai.php` の `max_history_tokens`（既定 4000）を超えない範囲だけを送ります。

- トークン数は「文字数 ÷ 3」で概算しています（正確なトークナイザーは使っていません）
- 最新のメッセージは上限を超えても必ず含めます
- システムプロンプトは `config/openai.php` の `instructions` です

## データベース

```mermaid
erDiagram
    conversations ||--o{ conversation_messages : "has"
    slack_users ||--o{ conversation_messages : "sends"

    conversations {
        bigint id PK
        string channel "Slack チャンネル ID"
        string thread_ts "スレッドの ts（channel と組で一意）"
    }
    conversation_messages {
        bigint id PK
        bigint conversation_id FK
        bigint slack_user_id FK "assistant の発言は NULL"
        uuid message_id "Redis 上で発行した ID（一意）"
        string role "user / assistant"
        text content
        timestampTz message_created_at
    }
    slack_users {
        bigint id PK
        string slack_user_id "Slack のユーザー ID（一意）"
        string display_name
        string real_name
        timestampTz first_used_at
        timestampTz last_used_at
    }
    slack_channels {
        bigint id PK
        string slack_channel_id
        string name
        timestampTz first_used_at
        timestampTz last_used_at
    }
    openai_usage_logs {
        bigint id PK
        string model
        int input_tokens
        int output_tokens
        int total_tokens
        timestampTz requested_at
    }
    users {
        bigint id PK
        string name
        string email "管理画面のログイン ID"
        string password
    }
```

- `slack_channels` と `conversations.channel` は同じチャンネル ID を持ちますが、外部キーではつないでいません
- `users` は管理画面のログインユーザーです（全員が管理者扱い）
- Laravel 標準のテーブル（`sessions`、`cache`、`jobs`、`failed_jobs` など）は省略しています

## 主要クラス

| クラス | 役割 |
|---|---|
| `SlackEventController` → `SlackService` | エンドポイント。署名検証、`url_verification` への応答 |
| `SlackSignatureService` | `X-Slack-Signature` の検証（5 分より古いリクエストは拒否） |
| `SlackEventService` | イベントの選別、重複排除、`ProcessSlackMessageJob` の投入 |
| `SlackEventDeduplicationService` | `event_id` による重複排除（Redis） |
| `ProcessSlackMessageJob` | 返信処理のジョブ（最大 3 回、間隔 5 / 15 / 30 秒で再試行） |
| `ConversationService` | 返信処理の本体（履歴の追加・取得、OpenAI 呼び出し、返信） |
| `ChatHistoryService` | Redis 上の会話履歴の読み書き |
| `ConversationHistoryLimiter` | OpenAI へ送る履歴のトークン上限による切り詰め |
| `OpenAIService` | OpenAI Responses API の呼び出しとエラーの変換 |
| `OpenAIUsageService` | トークン使用量の記録 |
| `SlackMessageService` | `chat.postMessage` による返信 |
| `SlackUserService` / `SlackChannelService` | Slack ユーザー / チャンネルの登録と最終利用日時の更新 |
| `ChatHistoryPersistenceDispatcher` | 非アクティブな会話を探して `PersistChatHistoryJob` を投入 |
| `PersistChatHistoryJob` → `ConversationPersistenceService` | Redis の会話履歴を MySQL へ保存して Redis から削除 |
| `Admin\*Controller` | 管理 API（[admin-api.md](admin-api.md)） |
