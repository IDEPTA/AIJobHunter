<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Создать учётные данные OAuth либо добавить их существующему Telegram-профилю. */
class ConfigureMcpUser extends Command
{
    protected $signature = 'mcp:configure-user {email : Email для входа} {--user= : UUID или Telegram ID существующего пользователя}';

    protected $description = 'Настроить вход в AI Job Hunter для подключения ChatGPT через OAuth';

    public function handle(): int
    {
        $email = (string) $this->argument('email');
        $identifier = $this->option('user');
        $user = null;

        if (is_string($identifier) && $identifier !== '') {
            $user = User::where(Str::isUuid($identifier) ? 'id' : 'telegram_user_id', $identifier)->first();
            if (!$user) {
                $this->error('Пользователь не найден. Укажи существующий UUID или Telegram ID.');
                return self::FAILURE;
            }
        } else {
            $user = User::where('email', $email)->first();
        }

        if (!$this->input->isInteractive()) {
            $this->error('Запусти команду интерактивно: пароль вводится скрыто.');
            return self::FAILURE;
        }

        $password = $this->secret('Пароль для входа (не менее 12 символов)');
        $confirmation = $this->secret('Повтори пароль');

        $validator = Validator::make([
            'email' => $email, 'password' => $password, 'password_confirmation' => $confirmation,
        ], [
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user?->id)],
            'password' => ['required', 'string', 'min:12', 'max:255', 'confirmed'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }
            return self::FAILURE;
        }

        $user ??= new User(['name' => $email]);
        $user->fill(['email' => $email, 'password' => $password])->save();

        $this->info('Вход настроен. User ID: '.$user->id);
        $this->line('Страница входа: '.route('login'));
        return self::SUCCESS;
    }
}
