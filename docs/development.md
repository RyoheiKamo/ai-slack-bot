# 開発ガイド

## ディレクトリ構成

```text
.
├── src/                    Laravel アプリケーション
│   ├── app/
│   │   ├── Console/Commands/   Artisan コマンド（admin:create-user）
│   │   ├── Http/
│   │   │   ├── Controllers/    SlackEventController、Admin/*（管理 API）
│   │   │   ├── Requests/       フォームリクエスト（ログイン）
│   │   │   └── Resources/      管理 API のレスポンス整形
│   │   ├── Jobs/               キュージョブ
│   │   ├── Models/             Eloquent モデル
│   │   ├── Repositories/       会話の永続化で使うリポジトリ
│   │   └── Services/           業務ロジック（Slack / OpenAI / 会話履歴）
│   ├── config/openai.php       システムプロンプト、履歴のトークン上限
│   ├── routes/api.php          Slack イベント、管理 API
│   ├── routes/console.php      スケジュール定義
│   └── tests/                  PHPUnit（Feature / Unit）
├── admin/                  管理画面（React + TypeScript + Vite）
├── docker/                 Dockerfile、nginx 設定
├── docs/                   ドキュメント
└── docker-compose.yml
```

業務ロジックは `Services/` に置き、コントローラーとジョブは薄く保つ方針です。各クラスの役割は [architecture.md](architecture.md#主要クラス) を参照してください。

## テスト

### バックエンド（PHPUnit）

```bash
docker compose exec app php artisan test
```

```bash
docker compose exec app php artisan test --filter=OpenAIServiceTest
```

- DB は `phpunit.xml` で SQLite のインメモリに切り替わります。キューは `sync` です
- 会話履歴や重複排除のテストは実際の Redis を使います。`redis` コンテナが起動している必要があります
- 外部 API（Slack / OpenAI）は `Http::fake()` で差し替えており、実際には呼びません

### 管理画面（Vitest）

```bash
cd admin && npx vitest run
```

`fetch` をモックしてページ単位でテストしています。

## 品質チェック

CI と同じチェックをローカルで実行できます。

| チェック | コマンド |
|---|---|
| コードスタイル（Pint） | `docker compose exec app composer lint` |
| コードスタイルの自動修正 | `docker compose exec app ./vendor/bin/pint` |
| 静的解析（PHPStan / Larastan level 5） | `docker compose exec app composer analyse` |
| 管理画面の lint（警告もエラー扱い） | `cd admin && npm run lint -- --deny-warnings` |
| 管理画面の型チェックとビルド | `cd admin && npm run build` |

## CI（GitHub Actions）

`.github/workflows/ci.yml` で、`main` と `feature/**` への push、`main` 向けのプルリクエストのたびに次の 3 ジョブが並列で動きます。

| ジョブ | 内容 |
|---|---|
| `backend-quality` | `composer validate`、`composer audit`、Pint、PHPStan |
| `backend-test` | MySQL / Redis を立てて migrate と PHPUnit |
| `admin` | `npm audit`（high 以上で失敗）、oxlint、Vitest、型チェックとビルド |

同じブランチに新しい push があると、古い実行はキャンセルされます。また、コードに変更がなくても新しい脆弱性が公開されるため、毎週月曜 9:00（JST）に `main` で実行します。

依存パッケージの更新は Dependabot（`.github/dependabot.yml`）が週次でプルリクエストにします。パッチ・マイナー更新は 1 つにまとめ、メジャー更新は個別に作られます。

## 開発の流れ

1. `main` から `feature/〇〇` ブランチを切る
2. 実装とテストを書き、上の品質チェックを通す
3. PHP コードを変えたら `docker compose restart queue-worker` で動作確認する
4. プルリクエストを作り、CI が通ったらマージする

コミットメッセージは `feat:`、`fix:`、`chore:`、`docs:`、`ci:`、`style:`、`test:` などのプレフィックスを付けています。

## よく変える設定

| やりたいこと | 場所 |
|---|---|
| ボットの口調・ルールを変える | `src/config/openai.php` の `instructions` |
| OpenAI へ送る履歴の量を変える | `src/config/openai.php` の `max_history_tokens` |
| モデルを変える | `.env` の `OPENAI_MODEL` |
| 永続化までの待ち時間（30 分）や実行間隔（5 分）を変える | `src/routes/console.php` |
| Redis に残す履歴の件数（20 件）・保持期間（24 時間）を変える | `src/app/Services/ChatHistoryService.php` の定数 |

設定を変えたら `docker compose restart queue-worker` で反映してください。
