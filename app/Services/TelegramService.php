<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;

/** Отправка обычных текстовых сообщений через Telegram Bot API. */
class TelegramService
{
    /**
     * Проверить токен и получить сведения о боте.
     *
     * @return array<string, mixed>
     */
    public function getMe(): array
    {
        $bot = $this->request('getMe');

        if (!isset($bot['id']) || ($bot['is_bot'] ?? false) !== true) {
            throw new RuntimeException('Telegram вернул некорректные сведения о боте.');
        }

        return $bot;
    }

    /**
     * Отправить текст в указанный чат или в TELEGRAM_CHAT_ID.
     *
     * @return array<string, mixed> Подтверждённое сообщение с message_id.
     */
    public function sendMessage(string $text, ?string $chatId = null): array
    {
        if (trim($text) === '' || mb_strlen($text, 'UTF-8') > 4096) {
            throw new InvalidArgumentException('Сообщение должно содержать от 1 до 4096 символов.');
        }

        $chatId ??= (string) config('services.telegram.chat_id');

        if (trim($chatId) === '') {
            throw new RuntimeException('Укажи TELEGRAM_CHAT_ID в .env.');
        }

        $message = $this->request('sendMessage', [
            'chat_id' => $chatId,
            'text' => $text,
            'link_preview_options' => ['is_disabled' => true],
        ]);

        if (!is_int($message['message_id'] ?? null)) {
            throw new RuntimeException('Telegram не подтвердил отправку сообщения. Проверь чат перед повторной отправкой.');
        }

        return $message;
    }

    /**
     * Выполнить запрос, исключив токен из сообщений об ошибках.
     *
     * @param array<string, mixed> $parameters
     * @return array<string, mixed>
     */
    private function request(string $method, array $parameters = []): array
    {
        $token = (string) config('services.telegram.bot_token');

        if ($token === '') {
            throw new RuntimeException('Укажи TELEGRAM_BOT_TOKEN в .env.');
        }

        try {
            $request = Http::connectTimeout(5)->timeout(20);

            if ($caBundle = config('services.telegram.ca_bundle')) {
                // При необходимости используем локальный PEM-файл доверенных сертификатов.
                $request->withOptions(['verify' => $caBundle]);
            }

            $response = $request->post('https://api.telegram.org/bot'.$token.'/'.$method, $parameters);
        } catch (ConnectionException $exception) {
            // Исходное исключение содержит URL с токеном, поэтому не передаём его дальше.
            $code = preg_match('/cURL error (\d+)/', $exception->getMessage(), $matches) === 1
                ? ' (cURL '.$matches[1].')'
                : '';

            throw new RuntimeException('Нет подтверждения от Telegram: сетевая ошибка'.$code.'. Проверь чат перед повторной отправкой.');
        }

        if (!$response->successful() || $response->json('ok') !== true) {
            $errorCode = $response->json('error_code') ?? $response->status();

            throw new RuntimeException(match ($errorCode) {
                401 => 'Telegram отклонил токен бота.',
                400, 403 => 'Telegram отклонил запрос. Открой личный чат с ботом, нажми /start и проверь TELEGRAM_CHAT_ID.',
                429 => 'Telegram ограничил частоту запросов. Попробуй позже.',
                default => 'Telegram не подтвердил запрос. Проверь чат перед повторной отправкой.',
            });
        }

        $result = $response->json('result');

        if (!is_array($result)) {
            throw new RuntimeException('Telegram вернул некорректный ответ.');
        }

        return $result;
    }
}
