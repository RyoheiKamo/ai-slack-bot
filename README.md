# AI Slack Bot

## Environment

- Laravel 12
- PHP 8.3
- MySQL 8.4
- Redis 7
- Docker Desktop

## Startup

```bash
docker compose up -d --build
```

## URL

http://localhost:8080

## コンテナ構成

| サービス | 役割 | コマンド |
|---|---|---|
| `app` | PHP-FPM（nginx 経由で HTTP リクエストを処理） | `php-fpm` |
| `queue-worker` | キューワーカー（Slack メッセージ処理・会話履歴の永続化） | `php artisan queue:work --tries=3 --timeout=90 --max-time=3600` |
| `scheduler` | 定期処理（5 分ごとに非アクティブな会話を DB へ永続化） | `php artisan schedule:work` |
| `nginx` | Web サーバー（`localhost:8080`） | — |
| `mysql` / `redis` | データベース / キュー・会話履歴 | — |

- `app` / `queue-worker` / `scheduler` は同じイメージ（`ai-slack-bot-php:local`）を共有します
- PHP 系コンテナは MySQL / Redis のヘルスチェックが通ってから起動し、異常終了時は自動で再起動します
- キューワーカーの `--timeout`（90 秒）は `config/queue.php` の `retry_after`（120 秒）より短くしてください。同じジョブが二重実行されるのを防ぐためです

### コード変更後のワーカー反映

`queue:work` は起動時のコードをメモリに保持するため、PHP コードを変更したらワーカーを再起動してください（スケジューラは毎分新しいプロセスで実行されるため不要です）。

```bash
docker compose restart queue-worker
```

### ログの確認

```bash
docker compose logs -f queue-worker scheduler
```

## 管理画面

管理API（`/api/admin/*`）は Laravel Sanctum の SPA 認証（Cookie セッション）で保護されています。

### 管理ユーザーの作成

```bash
docker compose exec app php artisan admin:create-user admin@example.com --name=Admin
```

パスワードは対話形式で入力します（8文字以上）。

### 起動

```bash
cd admin && npm install && npm run dev
```

http://localhost:5173/admin にアクセスし、作成したユーザーでログインします。

## 品質チェック

CI（GitHub Actions）では以下を実行します。ローカルでも同じコマンドで確認できます。

```bash
docker compose exec app composer lint      # Pint（コードスタイル）
docker compose exec app composer analyse   # PHPStan / Larastan（level 5）
docker compose exec app php artisan test
```

```bash
cd admin && npm run lint -- --deny-warnings && npx vitest run && npm run build
```

コードスタイルの自動修正は `docker compose exec app ./vendor/bin/pint` です。
