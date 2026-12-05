# AI Slack Bot

## Environment

- Laravel 12
- PHP 8.3
- MySQL 8.4
- Redis 7
- Docker Desktop

## Startup

docker compose up -d

## URL

http://localhost:8080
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
