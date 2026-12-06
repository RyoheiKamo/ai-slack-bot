# AI Slack Bot

Slack でメンションされると、スレッドの会話履歴をふまえて OpenAI で回答を生成し、同じスレッドに返信するボットです。会話履歴・利用状況・失敗したジョブは、React 製の管理画面で確認できます。

## 主な機能

- **Slack での会話**：`@ボット 質問` でスレッド内に回答。同じスレッドでは過去のやり取りを文脈として使う
- **会話のリセット**：`@ボット /reset` でそのスレッドの会話履歴を消去
- **会話履歴の保存**：直近の履歴は Redis に保持し、30 分やり取りがない会話は MySQL へ永続化
- **OpenAI 使用量の記録**：リクエストごとのトークン数を `openai_usage_logs` に保存
- **管理画面**：会話履歴・Slack ユーザー・Slack チャンネル・失敗ジョブの一覧と詳細（失敗ジョブは再実行・削除も可能）

## 技術スタック

| 領域 | 使用技術 |
|---|---|
| バックエンド | PHP 8.3 / Laravel 13 / Laravel Sanctum |
| データストア | MySQL 8.4（永続データ）/ Redis 7（キュー・会話履歴・重複排除） |
| 管理画面 | React 19 / TypeScript / Vite / React Router |
| 外部 API | Slack Events API・Web API（`chat.postMessage`）/ OpenAI Responses API |
| 実行環境 | Docker Compose（app / queue-worker / scheduler / nginx / mysql / redis） |
| CI | GitHub Actions（Pint / PHPStan / PHPUnit / oxlint / Vitest / ビルド） |

## 全体像

```mermaid
flowchart LR
    Slack[Slack] -- "app_mention イベント" --> Nginx[nginx :8080]
    Nginx --> App["app（PHP-FPM）<br/>署名検証・重複排除"]
    App -- "ジョブ投入" --> Redis[(Redis)]
    Redis --> Worker["queue-worker"]
    Worker -- "回答生成" --> OpenAI[OpenAI API]
    Worker -- "スレッドに返信" --> Slack
    Worker <-- "会話履歴" --> Redis
    Scheduler["scheduler<br/>5 分ごと"] -- "永続化ジョブ投入" --> Redis
    Worker -- "永続化" --> MySQL[(MySQL)]
    Admin["管理画面<br/>localhost:5173"] -- "/api/admin/*" --> Nginx
    App <--> MySQL
```

処理の詳細は [docs/architecture.md](docs/architecture.md) を参照してください。

## クイックスタート

前提：Docker Desktop、Node.js（管理画面を動かす場合）

### 1. 環境変数を用意する

```bash
cp src/.env.example src/.env
```

`src/.env` の以下を設定します（Slack アプリの作り方は [docs/slack-app-setup.md](docs/slack-app-setup.md)）。

| 変数 | 内容 |
|---|---|
| `SLACK_BOT_TOKEN` | Slack アプリの Bot User OAuth Token（`xoxb-...`） |
| `SLACK_SIGNING_SECRET` | Slack アプリの Signing Secret |
| `OPENAI_API_KEY` | OpenAI の API キー |
| `OPENAI_MODEL` | 使用するモデル（既定値 `gpt-5.6`） |

### 2. コンテナを起動する

```bash
docker compose up -d --build
```

### 3. 初期化する

```bash
docker compose exec app composer install
```

```bash
docker compose exec app php artisan key:generate
```

```bash
docker compose exec app php artisan migrate
```

### 4. 管理ユーザーを作る（管理画面を使う場合）

```bash
docker compose exec app php artisan admin:create-user admin@example.com --name=Admin
```

パスワードは対話形式で入力します（8 文字以上）。

### 5. 管理画面を起動する

```bash
cd admin && npm install && npm run dev
```

http://localhost:5173/admin を開き、作成したユーザーでログインします。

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
- **PHP コードを変更したら `docker compose restart queue-worker` が必要です**（`queue:work` は起動時のコードを保持するため）

運用時の操作（ログ、失敗ジョブ、トラブルシューティング）は [docs/operations.md](docs/operations.md) を参照してください。

## ドキュメント

| ドキュメント | 内容 |
|---|---|
| [docs/architecture.md](docs/architecture.md) | 処理の流れ、Redis のデータ構造、DB テーブル、主要クラス |
| [docs/slack-app-setup.md](docs/slack-app-setup.md) | Slack アプリの作成とローカル環境への接続 |
| [docs/admin-api.md](docs/admin-api.md) | 管理 API のリファレンス（認証・エンドポイント） |
| [docs/operations.md](docs/operations.md) | 運用手順（ログ、キュー、失敗ジョブ、スケジューラ、セキュリティ・脆弱性対策、トラブルシューティング） |
| [docs/development.md](docs/development.md) | 開発の進め方（ディレクトリ構成、テスト、品質チェック、CI） |
| [admin/README.md](admin/README.md) | 管理画面（React）の構成と開発方法 |
