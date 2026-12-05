# 管理 API リファレンス

管理画面（`admin/`）が使う API です。ベース URL は `http://localhost:8080/api/admin` です（管理画面の開発サーバーからは Vite のプロキシ経由で `/api/admin`）。

## 認証

Laravel Sanctum の **SPA 認証（Cookie セッション）** を使います。トークンは発行しません。

1. `GET /sanctum/csrf-cookie` で `XSRF-TOKEN` Cookie を受け取る
2. `POST /api/admin/login` に、Cookie の値を `X-XSRF-TOKEN` ヘッダーに入れて送る
3. 以降はセッション Cookie で認証される。`POST` / `DELETE` には毎回 `X-XSRF-TOKEN` が必要

注意点：

- リクエストの `Origin` / `Referer` が `config/sanctum.php` の stateful ドメインに含まれている必要があります。初期値は `localhost`、`localhost:5173`、`127.0.0.1:5173` などです。本番では `SANCTUM_STATEFUL_DOMAINS` に管理画面のドメインを設定してください
- 未ログインは `401`、CSRF トークンの不一致や期限切れは `419` です
- ログインは、同じメールアドレスと IP の組み合わせで 1 分 5 回までです（超えると `429`）
- 管理ユーザーは `php artisan admin:create-user <email> [--name=]` で作ります。`users` テーブルのユーザーは全員が管理者扱いです

## 共通仕様

- リクエストには `Accept: application/json` を付けます
- 一覧は 20 件ずつのページングで、`?page=N` でページを指定します。レスポンスの形は次のとおりです

```json
{
  "data": [ ... ],
  "meta": { "current_page": 1, "last_page": 3, "per_page": 20, "total": 45 }
}
```

- 日時は ISO 8601 形式です
- バリデーションエラーは `422` で、`errors` にフィールドごとのメッセージが入ります

## エンドポイント一覧

| メソッド | パス | 内容 | 認証 |
|---|---|---|---|
| POST | `/login` | ログイン | 不要 |
| POST | `/logout` | ログアウト | 必要 |
| GET | `/me` | ログイン中のユーザー | 必要 |
| GET | `/conversations` | 会話一覧 | 必要 |
| GET | `/conversations/{id}` | 会話詳細（メッセージ付き） | 必要 |
| GET | `/slack-users` | Slack ユーザー一覧 | 必要 |
| GET | `/slack-channels` | Slack チャンネル一覧 | 必要 |
| GET | `/failed-jobs` | 失敗ジョブ一覧 | 必要 |
| GET | `/failed-jobs/{uuid}` | 失敗ジョブ詳細 | 必要 |
| POST | `/failed-jobs/{uuid}/retry` | 失敗ジョブの再実行 | 必要 |
| DELETE | `/failed-jobs/{uuid}` | 失敗ジョブの削除 | 必要 |

## ログイン・ログアウト

### `POST /login`

```json
{ "email": "admin@example.com", "password": "..." }
```

成功すると `200` でユーザー情報を返し、セッションを開始します。

```json
{ "data": { "id": 1, "name": "Admin", "email": "admin@example.com" } }
```

失敗すると `422`（`errors.email` にメッセージ）、試行回数の超過は `429` です。

### `POST /logout`

セッションを破棄します。`204`。

### `GET /me`

`/login` の成功時と同じ形でユーザー情報を返します。

## 会話履歴

MySQL に永続化済みの会話だけが対象です。Redis にしかない直近の会話は含まれません（[architecture.md](architecture.md#2-永続化の流れ)）。

### `GET /conversations`

| クエリ | 内容 |
|---|---|
| `channel` | チャンネル ID で絞り込み（完全一致） |
| `thread_ts` | スレッドの ts で絞り込み（完全一致） |

最新メッセージの日時が新しい順です。各要素は `id`、`channel`、`thread_ts`、`message_count`、`latest_message`、`started_at`、`created_at`、`updated_at` です。

### `GET /conversations/{id}`

一覧の項目に加えて、`messages`（古い順）を返します。各メッセージは `id`、`message_id`、`role`（`user` / `assistant`）、`content`、`message_created_at` などです。存在しない ID は `404` です。

## Slack ユーザー

### `GET /slack-users`

| クエリ | 内容 |
|---|---|
| `slack_user_id` | Slack ユーザー ID で絞り込み（完全一致） |
| `display_name` | 表示名で絞り込み（完全一致） |

最終利用日時が新しい順です。各要素は `id`、`slack_user_id`、`display_name`、`real_name`、`first_used_at`、`last_used_at`、`message_count`、`created_at`、`updated_at` です。

## Slack チャンネル

### `GET /slack-channels`

| クエリ | 内容 |
|---|---|
| `slack_channel_id` | チャンネル ID で絞り込み（完全一致） |
| `name` | チャンネル名で絞り込み（完全一致） |

最終利用日時が新しい順です。各要素は `id`、`slack_channel_id`、`name`、`first_used_at`、`last_used_at`、`created_at`、`updated_at` です。

## 失敗ジョブ

キュー処理に最大回数まで失敗し、`failed_jobs` テーブルに記録されたジョブです。

### `GET /failed-jobs`

| クエリ | 内容 |
|---|---|
| `queue` | キュー名で絞り込み（完全一致） |

失敗日時が新しい順です。各要素は次のとおりです。

| 項目 | 内容 |
|---|---|
| `uuid` | ジョブの UUID（詳細・再実行・削除に使う） |
| `connection` / `queue` | キューの接続名とキュー名 |
| `job_name` | ジョブのクラス名（例 `App\Jobs\ProcessSlackMessageJob`） |
| `exception_summary` | 例外メッセージの 1 行目（最大 200 文字） |
| `failed_at` | 失敗日時 |

### `GET /failed-jobs/{uuid}`

一覧の項目に加えて、`attempts`（試行回数）、`max_tries`（最大試行回数）、`exception`（スタックトレースを含む全文）、`payload`（整形した JSON 文字列）を返します。

### `POST /failed-jobs/{uuid}/retry`

`php artisan queue:retry` と同じく、ジョブを元のキューに戻し、`failed_jobs` から削除します。`202`。

### `DELETE /failed-jobs/{uuid}`

ジョブを再実行せずに削除します。`204`。

失敗ジョブの 3 つの API はいずれも、存在しない UUID（すでに再実行・削除されたものを含む）に `404` を返します。再実行と削除はアプリのログに記録されます。
