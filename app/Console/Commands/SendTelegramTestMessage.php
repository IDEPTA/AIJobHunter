<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\TelegramService;
use Illuminate\Console\Command;
use InvalidArgumentException;
use RuntimeException;

/** Проверить подключение бота и отправить одно тестовое сообщение. */
class SendTelegramTestMessage extends Command
{
    protected $signature = 'telegram:test {message? : Текст тестового сообщения}';

    protected $description = 'Проверить Telegram-бота и отправить сообщение в настроенный чат';

    public function handle(TelegramService $telegram): int
    {
        try {
            $bot = $telegram->getMe();
            $this->info('Бот: @'.($bot['username'] ?? $bot['id']));

            $message = $telegram->sendMessage(
                (string) ($this->argument('message') ?? 'AI Job Hunter подключён! Отправка сообщений из Laravel работает.'),
            );
        } catch (RuntimeException | InvalidArgumentException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info('Сообщение отправлено. Message ID: '.$message['message_id']);

        return self::SUCCESS;
    }
}
