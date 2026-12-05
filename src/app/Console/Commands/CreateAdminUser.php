<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;

class CreateAdminUser extends Command
{
    protected $signature = 'admin:create-user
        {email : ログインに使うメールアドレス}
        {--name= : 表示名（省略時はメールアドレスのローカル部）}';

    protected $description = '管理画面にログインできるユーザーを作成する';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $name = (string) ($this->option('name') ?: strstr($email, '@', true) ?: $email);

        $password = (string) $this->secret('パスワード（8文字以上）');
        $confirmation = (string) $this->secret('パスワード（確認）');

        $validator = Validator::make(
            [
                'email' => $email,
                'password' => $password,
                'password_confirmation' => $confirmation,
            ],
            [
                'email' => ['required', 'email', 'unique:users,email'],
                'password' => ['required', 'string', 'min:8', 'confirmed'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        User::create([
            'name' => $name,
            'email' => $email,
            'password' => $password,
        ]);

        $this->info("管理ユーザーを作成しました: {$email}");

        return self::SUCCESS;
    }
}
