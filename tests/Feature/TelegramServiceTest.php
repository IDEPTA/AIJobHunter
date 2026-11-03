<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\TelegramService;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use RuntimeException;
use Tests\TestCase;

/** HTTP fake гарантирует, что тесты не отправляют реальные сообщения. */
class TelegramServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.telegram.bot_token' => 'test-token',
            'services.telegram.chat_id' => '12345',
            'services.telegram.ca_bundle' => null,
        ]);
        Http::preventStrayRequests();
    }

    public function test_message_is_sent_as_plain_text_to_configured_chat(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 42]])]);

        $message = app(TelegramService::class)->sendMessage('PHP < Laravel & PostgreSQL');

        $this->assertSame(42, $message['message_id']);
        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.telegram.org/bottest-token/sendMessage'
            && $request['chat_id'] === '12345'
            && $request['text'] === 'PHP < Laravel & PostgreSQL'
            && !isset($request['parse_mode']));
        Http::assertSentCount(1);
    }

    public function test_explicit_recipient_overrides_default_chat(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 43]])]);

        app(TelegramService::class)->sendMessage('Другой пользователь', '67890');

        Http::assertSent(fn ($request): bool => $request['chat_id'] === '67890');
    }

    public function test_command_checks_bot_and_sends_a_message(): void
    {
        Http::fake([
            'api.telegram.org/*/getMe' => Http::response(['ok' => true, 'result' => ['id' => 1, 'is_bot' => true, 'username' => 'test_bot']]),
            'api.telegram.org/*/sendMessage' => Http::response(['ok' => true, 'result' => ['message_id' => 42]]),
        ]);

        $this->artisan('telegram:test', ['message' => 'Test message'])
            ->expectsOutput('Бот: @test_bot')
            ->expectsOutput('Сообщение отправлено. Message ID: 42')
            ->assertSuccessful();

        Http::assertSentCount(2);
        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/sendMessage') && $request['text'] === 'Test message');
    }

    public function test_invalid_token_stops_command_before_sending(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 401], 401)]);

        $this->artisan('telegram:test')->expectsOutput('Telegram отклонил токен бота.')->assertFailed();

        Http::assertSentCount(1);
    }

    public function test_missing_token_is_reported_without_a_network_request(): void
    {
        config(['services.telegram.bot_token' => null]);

        $this->artisan('telegram:test')->expectsOutput('Укажи TELEGRAM_BOT_TOKEN в .env.')->assertFailed();

        Http::assertNothingSent();
    }

    public function test_missing_chat_id_is_rejected(): void
    {
        config(['services.telegram.chat_id' => null]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Укажи TELEGRAM_CHAT_ID');

        app(TelegramService::class)->sendMessage('Test');
    }

    public function test_oversized_messages_are_rejected_before_sending(): void
    {
        $this->expectException(InvalidArgumentException::class);

        app(TelegramService::class)->sendMessage(str_repeat('я', 4097));
    }

    public function test_network_errors_do_not_expose_the_token_and_are_not_retried(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts): never {
            $attempts++;
            throw new ConnectionException('cURL error 60: Failed https://api.telegram.org/bottest-token/sendMessage');
        });

        try {
            app(TelegramService::class)->sendMessage('Test');
            $this->fail('Expected an exception.');
        } catch (RuntimeException $exception) {
            $this->assertStringNotContainsString('test-token', $exception->getMessage());
            $this->assertStringContainsString('cURL 60', $exception->getMessage());
            $this->assertNull($exception->getPrevious());
            $this->assertSame(1, $attempts);
        }
    }

    public function test_unconfirmed_message_is_not_considered_sent(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => []])]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('не подтвердил отправку');

        app(TelegramService::class)->sendMessage('Test');
    }

    public function test_blocked_bot_is_reported_without_exposing_response_details(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'error_code' => 403, 'description' => 'test-token'], 403)]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('нажми /start');

        app(TelegramService::class)->sendMessage('Test');
    }
}
