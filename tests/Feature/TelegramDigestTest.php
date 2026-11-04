<?php

namespace Tests\Feature;

use App\Enums\DeliveryStatus;
use App\Jobs\SendTelegramVacancy;
use App\Models\DailyDigestItem;
use App\Models\User;
use App\Services\TelegramDigestService;
use App\Services\TelegramService;
use App\Services\VacancyBatchService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class TelegramDigestTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.telegram.bot_token' => 'test-token', 'services.telegram.chat_id' => 'owner-chat']);
        Http::preventStrayRequests();
    }

    private function recipient(string $chat = '123'): User
    {
        return User::create(['name' => 'Developer', 'telegram_chat_id' => $chat, 'is_subscribed' => true]);
    }

    private function vacancy(string $id, int $score = 90, string $eligibility = 'eligible', array $mismatches = []): array
    {
        return [
            'source' => 'company', 'external_id' => $id, 'company' => 'Company',
            'title' => 'PHP Developer', 'description' => 'Laravel', 'url' => 'https://example.com/jobs/' . $id,
            'match' => ['score' => $score, 'reason' => str_repeat('Опыт Laravel. ', 500),
                'eligibility' => $eligibility, 'critical_mismatches' => $mismatches],
        ];
    }

    public function test_import_queues_ranked_matches_with_a_daily_cap_and_no_resends_on_another_day(): void
    {
        Queue::fake();
        $user = $this->recipient();
        $data = [];

        for ($i = 0; $i < 12; $i++) {
            $data[] = $this->vacancy((string) $i, 80 + $i);
        }

        $service = app(VacancyBatchService::class);
        $result = $service->store($user, $data);
        $this->assertSame(10, $result['delivery']['queued']);
        $this->assertSame('queued', $result['delivery']['status']);
        Queue::assertPushed(SendTelegramVacancy::class, 10);
        $this->assertDatabaseMissing('daily_digest_items', ['vacancy_id' => $user->vacancyMatches()->where('score', 80)->value('vacancy_id')]);
        $this->assertSame(0, $service->store($user, $data)['delivery']['queued']);
        $this->travel(1)->days();
        $this->assertSame(2, $service->store($user, $data)['delivery']['queued']);
        $this->assertDatabaseCount('daily_digest_items', 12);
        Http::assertNothingSent();
    }

    public function test_filters_and_missing_chat_never_fall_back_to_the_owner_chat(): void
    {
        Queue::fake();
        $user = $this->recipient();
        $service = app(VacancyBatchService::class);
        $data = [$this->vacancy('low', 69), $this->vacancy('unknown', 90, 'unknown'),
            $this->vacancy('blocked', 90, 'ineligible'), $this->vacancy('critical', 95, 'eligible', ['English C1'])];
        $this->assertSame('skipped', $service->store($user, $data)['delivery']['status']);
        $user->update(['include_unknown_eligibility' => true]);
        $this->assertSame(1, $service->store($user, $data)['delivery']['queued']);
        $this->assertStringContainsString('не подтверждена', DailyDigestItem::firstOrFail()->message_text);
        $user->update(['telegram_chat_id' => null]);
        $this->assertSame('not_configured', $service->store($user, [$this->vacancy('other')])['delivery']['status']);
        $this->assertDatabaseCount('daily_digest_items', 1);
    }

    public function test_confirmed_delivery_is_idempotent_and_each_user_receives_their_own_copy(): void
    {
        Queue::fake();
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 42]])]);
        $service = app(VacancyBatchService::class);
        $a = $this->recipient('111');
        $b = $this->recipient('222');
        $service->store($a, [$this->vacancy('shared')]);
        $service->store($b, [$this->vacancy('shared')]);

        foreach (DailyDigestItem::all() as $item) {
            $job = new SendTelegramVacancy($item->id, $item->user_id);
            $job->handle(app(TelegramDigestService::class), app(TelegramService::class));
            $job->handle(app(TelegramDigestService::class), app(TelegramService::class));
            $this->assertSame(DeliveryStatus::Sent, $item->fresh()->status);
            $this->assertSame(DeliveryStatus::Sent, $item->dailyDigest->fresh()->status);
            $this->assertNotNull($item->fresh()->sent_at);
        }

        Http::assertSentCount(2);
        foreach (['111', '222'] as $chat) {
            Http::assertSent(fn ($request) => $request['chat_id'] === $chat
                && mb_strlen($request['text']) <= 4096 && str_ends_with($request['text'], '/shared'));
        }
    }

    public function test_unconfirmed_delivery_is_not_retried_and_partial_digest_is_not_marked_sent(): void
    {
        Queue::fake();
        Http::fakeSequence()->push(['ok' => true, 'result' => ['message_id' => 42]])->push(['ok' => false], 500);
        app(VacancyBatchService::class)->store($this->recipient(), [$this->vacancy('a'), $this->vacancy('b')]);
        [$first, $second] = DailyDigestItem::all();
        $digests = app(TelegramDigestService::class);
        $telegram = app(TelegramService::class);
        $digests->deliver($first->id, $telegram);
        $this->assertNull($first->dailyDigest->fresh()->sent_at);
        $digests->deliver($second->id, $telegram);
        $digests->deliver($second->id, $telegram);
        $this->assertSame(DeliveryStatus::Unknown, $second->fresh()->status);
        $this->assertSame(DeliveryStatus::Unknown, $first->dailyDigest->fresh()->status);
        Http::assertSentCount(2);
    }

    public function test_changed_recipient_or_unsubscription_cancels_a_queued_message(): void
    {
        Queue::fake();
        $user = $this->recipient();
        app(VacancyBatchService::class)->store($user, [$this->vacancy('a')]);
        $item = DailyDigestItem::firstOrFail();
        $user->update(['telegram_chat_id' => 'different']);
        app(TelegramDigestService::class)->deliver($item->id, app(TelegramService::class));
        $this->assertSame(DeliveryStatus::Failed, $item->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_real_database_queue_is_committed_or_rolled_back_with_the_import(): void
    {
        $user = $this->recipient();
        DB::beginTransaction();
        app(VacancyBatchService::class)->store($user, [$this->vacancy('rollback')]);
        $this->assertDatabaseHas('jobs', ['queue' => 'telegram']);
        DB::rollBack();
        $this->assertDatabaseCount('jobs', 0);
        $this->assertDatabaseCount('daily_digest_items', 0);

        app(VacancyBatchService::class)->store($user, [$this->vacancy('commit')]);
        $this->assertDatabaseHas('jobs', ['queue' => 'telegram']);
    }
}
