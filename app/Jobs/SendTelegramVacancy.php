<?php

namespace App\Jobs;

use App\Services\TelegramDigestService;
use App\Services\TelegramService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Middleware\RateLimited;
use Throwable;

/** Одна задача — одно сообщение; повторный запуск проверяет состояние записи доставки. */
class SendTelegramVacancy implements ShouldQueue
{
    use Queueable;

    /** Попытки нужны для ожидания ограничения частоты; внешние ошибки обрабатывает сервис. */
    public int $tries = 120;

    public int $timeout = 30;

    public bool $failOnTimeout = true;

    public function __construct(public string $itemId, public string $userId)
    {
        // Та же SQLite, что у импорта: запись задачи коммитится вместе с подборкой.
        $this->onConnection('database');
        $this->onQueue('telegram');
    }

    /** @return list<RateLimited> */
    public function middleware(): array
    {
        return [(new RateLimited('telegram-digests'))->releaseAfter(1)];
    }

    public function handle(TelegramDigestService $digests, TelegramService $telegram): void
    {
        $digests->deliver($this->itemId, $telegram);
    }

    /** После аварии воркера результат начавшейся отправки считается неопределённым. */
    public function failed(?Throwable $exception): void
    {
        app(TelegramDigestService::class)->markInterrupted($this->itemId);
    }
}
