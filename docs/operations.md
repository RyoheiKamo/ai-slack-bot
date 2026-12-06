# 運用手順

## 起動・停止

```bash
docker compose up -d --build
```

```bash
docker compose down
```

`docker compose down -v` は MySQL のボリュームも消えるので注意してください。

## ログ

アプリのログは `src/storage/logs/laravel.log` に出力されます。

```bash
docker compose exec app tail -f storage/logs/laravel.log
```

キューワーカーとスケジューラの実行状況はコンテナのログで見られます。

```bash
docker compose logs -f queue-worker scheduler
```

主なログメッセージ：

| メッセージ | 意味 |
|---|---|
| `Slack Event received` | メンションを受け付けてジョブを投入した |
| `Duplicate Slack event skipped` | Slack の再送を重複として無視した |
| `ProcessSlackMessageJob started` | 返信処理を開始した |
| `OpenAI response generated` | OpenAI から回答を受け取った（トークン数を含む） |
| `OpenAI API request failed` | OpenAI API がエラーを返した（`error_code` を含む） |
| `Conversation processing failed` | 返信処理に失敗し、エラーメッセージをスレッドに返信した |
| `Slack message sending failed` | Slack への返信が失敗した（`error` に Slack のエラーコード） |
| `Inactive chat histories dispatched` | スケジューラが永続化ジョブを投入した（`count` は件数） |
| `PersistChatHistoryJob completed` | 会話を MySQL に保存した |
| `Failed job retried from admin` / `Failed job deleted from admin` | 管理画面から失敗ジョブを再実行 / 削除した |

## キューワーカー

- 設定：`--tries=3 --timeout=90 --max-time=3600`（1 時間ごとにワーカーを入れ替え）
- ジョブ側でも `tries=3`、`timeout=60`、再試行間隔 5 / 15 / 30 秒を指定しています
- **`--timeout` は `retry_after`（120 秒、`REDIS_QUEUE_RETRY_AFTER`）より短くしてください。** 逆になると、処理中のジョブが別のワーカーに再配布されて二重実行されます
- **PHP コードや `.env` を変えたらワーカーを再起動してください。** `queue:work` は起動時の状態を保持します

```bash
docker compose restart queue-worker
```

停止時は処理中のジョブが終わるまで最大 100 秒待ちます（`stop_grace_period`）。

## 失敗ジョブ

最大回数まで失敗したジョブは `failed_jobs` テーブルに記録されます。管理画面の「失敗ジョブ」から、例外の内容を確認して再実行・削除できます。

コマンドで操作する場合：

```bash
docker compose exec app php artisan queue:failed
```

```bash
docker compose exec app php artisan queue:retry <uuid>
```

```bash
docker compose exec app php artisan queue:forget <uuid>
```

**再実行の前に原因を取り除いてください。** たとえば OpenAI の利用枠不足で失敗したジョブは、枠を補充してから再実行しないと再び失敗します。

なお `ProcessSlackMessageJob` は、OpenAI のエラーなど想定内の失敗（`RuntimeException`）ではジョブを失敗させず、エラーメッセージをスレッドに返信して終了します。Slack への返信の失敗もログ（`Slack message sending failed`）に残すだけで、ジョブは成功扱いです。`failed_jobs` に残るのは、MySQL や Redis の障害など想定外の例外です。

## スケジューラ

`scheduler` コンテナが `php artisan schedule:work` を常駐させ、毎分スケジュールを評価します。

| 頻度 | 処理 |
|---|---|
| 5 分ごと | 最終更新から 30 分以上経った会話の永続化ジョブを投入する |

登録内容と次回の実行予定：

```bash
docker compose exec app php artisan schedule:list
```

## OpenAI の使用量

リクエストごとのトークン数が `openai_usage_logs` に記録されます。例：日別・モデル別の集計。

```sql
SELECT DATE(requested_at) AS day, model, COUNT(*) AS requests, SUM(total_tokens) AS tokens
FROM openai_usage_logs
GROUP BY day, model
ORDER BY day DESC;
```

```bash
docker compose exec mysql mysql -u laravel -ppassword ai_slack_bot
```

## セキュリティ・脆弱性対策

### 依存パッケージ

| 対象 | 確認方法 | 自動化 |
|---|---|---|
| PHP パッケージ | `docker compose exec app composer audit` | CI で毎回・毎週チェック、Dependabot が週次で更新 PR |
| 管理画面の npm パッケージ | `cd admin && npm audit` | CI で毎回・毎週チェック（high 以上で失敗）、Dependabot が週次で更新 PR |
| GitHub Actions | — | Dependabot が月次で更新 PR |

脆弱性が見つかったら、修正版への更新で解消します。

```bash
docker compose exec app composer update <パッケージ名> --with-dependencies
```

```bash
cd admin && npm audit fix
```

### PHP 本体・ミドルウェア

PHP のイメージは `php:8.3-fpm`（8.3 系の最新パッチ）を使っています。**PHP のセキュリティ修正は、イメージを取り直して再ビルドしないと反映されません。** 月に 1 回程度、次を実行してください。

```bash
docker compose build --pull
```

```bash
docker compose pull nginx mysql redis
```

```bash
docker compose up -d
```

`docker compose exec app php -v` で反映されたバージョンを確認できます。PHP 8.3 のセキュリティサポートは 2027 年 12 月までです。それまでに 8.4 以降へ上げる計画を立ててください。

### サーバー設定

| 設定 | 場所 | 内容 |
|---|---|---|
| PHP | `docker/php/conf.d/zz-security.ini` | `expose_php=Off`（バージョンを出さない）、`display_errors=Off`（エラー内容をレスポンスに出さない）、`allow_url_include=Off`、アップロードサイズの上限 |
| nginx | `docker/nginx/default.conf` | `server_tokens off`、`X-Content-Type-Options` / `X-Frame-Options` / `Referrer-Policy` ヘッダー、`index.php` 以外の PHP は 404、ドットファイル（`.env`、`.git` など）は 403 |

本番で HTTPS を使う場合は、TLS を終端する場所（ロードバランサーなど）で `Strict-Transport-Security` ヘッダーを付け、`.env` で `SESSION_SECURE_COOKIE=true` を設定してください。あわせて `APP_ENV=production`、`APP_DEBUG=false` にしてください（`APP_DEBUG=true` だと例外の詳細が画面に出ます）。

## トラブルシューティング

### メンションしても返信がない

上から順に確認します。

1. **イベントが届いているか**：`laravel.log` に `Slack Event received` が出ているか
   - 出ていない場合：トンネルが動いているか、Slack の Request URL が合っているか、ボットがチャンネルに招待されているか
   - 401 になっている場合：`SLACK_SIGNING_SECRET` が正しいか。サーバーの時刻が 5 分以上ずれていても拒否されます
2. **ワーカーが動いているか**：`docker compose ps` で `queue-worker` が `Up` か、`docker compose logs queue-worker` にエラーがないか
3. **OpenAI でエラーになっていないか**：`OpenAI API request failed` の `error_code` を確認
4. **Slack への返信が失敗していないか**：`Slack message sending failed` が出ていないか（`error` が `invalid_auth` なら `SLACK_BOT_TOKEN`、`missing_scope` ならスコープ、`not_in_channel` ならチャンネルへの招待を確認）
5. **失敗ジョブに残っていないか**：管理画面の「失敗ジョブ」または `queue:failed`

### 同じメッセージに 2 回返信される

`event_id` による重複排除（Redis、10 分）が効いていない可能性があります。Redis が再起動していないか、複数の環境が同じ Slack アプリにつながっていないかを確認してください。

### 管理画面にログインできない

- `419`：`XSRF-TOKEN` Cookie がない、または期限切れです。ページを再読み込みしてやり直してください
- ログイン後もすぐ 401 になる：アクセス元のドメインが Sanctum の stateful ドメインに入っていません（[admin-api.md](admin-api.md#認証)）
- `429`：ログイン試行が 1 分 5 回を超えました。1 分待ってください

### 管理画面に直近の会話が出ない

会話は、最後のやり取りから 30 分以上経ってから MySQL に保存されます。それまでは Redis にだけあり、管理画面には表示されません。スケジューラが動いているかは `docker compose logs scheduler` で確認できます。
