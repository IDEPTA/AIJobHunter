<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\TelegramDigestService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/** Поставить в очередь найденные ранее вакансии, ещё не включённые в подборки. */
class SendTelegramDigest extends Command
{
    protected $signature = 'telegram:send-digest {user : UUID, email или Telegram ID пользователя}';

    protected $description = 'Отправить подходящие сохранённые вакансии пользователя в Telegram';

    public function handle(TelegramDigestService $digests): int
    {
        $identifier = (string) $this->argument('user');
        $column = Str::isUuid($identifier) ? 'id' : (str_contains($identifier, '@') ? 'email' : 'telegram_user_id');
        $user = User::where($column, $identifier)->first();

        if (!$user) {
            $this->error('Пользователь не найден.');
            return self::FAILURE;
        }

        $result = $digests->queueFor($user, $user->vacancyMatches()->pluck('vacancy_id')->all());
        $this->info('Статус: '.$result['status'].'; поставлено в очередь: '.$result['queued']);

        if ($result['reason']) {
            $this->line($result['reason']);
        }

        return in_array($result['status'], ['not_configured', 'disabled'], true) ? self::FAILURE : self::SUCCESS;
    }
}
