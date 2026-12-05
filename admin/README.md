# 管理画面（admin）

AI Slack Bot の管理画面です。React 19 + TypeScript + Vite で作られており、Laravel の管理 API（`/api/admin/*`）を使います。

## 画面

| パス | 画面 |
|---|---|
| `/admin/login` | ログイン |
| `/admin/conversations` | 会話履歴の一覧（チャンネル・スレッドで検索） |
| `/admin/conversations/:id` | 会話履歴の詳細（メッセージ一覧） |
| `/admin/slack-users` | Slack ユーザーの一覧 |
| `/admin/slack-channels` | Slack チャンネルの一覧 |
| `/admin/failed-jobs` | 失敗ジョブの一覧（キュー名で検索） |
| `/admin/failed-jobs/:uuid` | 失敗ジョブの詳細、再実行、削除 |

ログインしていない状態でどの画面を開いてもログイン画面に移り、ログイン後に元の画面へ戻ります。

## 起動

前提：バックエンドが `localhost:8080` で動いていること（ルートの README を参照）。

```bash
npm install
```

```bash
npm run dev
```

http://localhost:5173/admin を開きます。ログインユーザーは `docker compose exec app php artisan admin:create-user <email>` で作ります。

開発サーバーは `/api` と `/sanctum` を `localhost:8080` へプロキシします（`vite.config.ts`）。ブラウザからは同じオリジンに見えるため、Cookie による認証がそのまま使えます。

## スクリプト

| コマンド | 内容 |
|---|---|
| `npm run dev` | 開発サーバー |
| `npm run build` | 型チェックと本番ビルド（`dist/`） |
| `npm run lint` | oxlint（CI では `-- --deny-warnings` で警告もエラー扱い） |
| `npm test` / `npx vitest run` | テスト（前者はウォッチモード） |

## ディレクトリ構成

```text
src/
├── api/          API 呼び出し（client.ts が共通処理）
├── auth/         認証状態（AuthProvider / useAuth）とログインガード（RequireAuth）
├── components/   テーブルなどの部品
├── pages/        画面（*.test.tsx がテスト）
├── types/        API レスポンスの型
├── utils/        日付整形など
└── test/         テストの共通設定と fetch モック
```

## 実装のルール

- **API 呼び出しは必ず `api/client.ts` の `apiFetch` を通す。** CSRF トークン（`X-XSRF-TOKEN`）の付与と、401 を受けたときのログイン画面への遷移をまとめて行います
- 一覧ページの検索条件とページ番号は URL のクエリに持たせ、再読み込みやブラウザの戻るで状態が保たれるようにしています
- 読み込み中かどうかは「取得が済んだ検索条件」と「現在の検索条件」が一致するかで判定しています（effect の中で同期的に `setState` しないため）
- 色は `index.css` の CSS 変数で定義しており、OS のダークモードにも追従します

API の仕様は [docs/admin-api.md](../docs/admin-api.md) を参照してください。
