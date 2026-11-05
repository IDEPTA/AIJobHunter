<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\DailyDigest;
use App\Models\DailyDigestItem;
use App\Models\User;
use App\Models\Vacancy;
use App\Models\VacancyMatch;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Проверяем схему SQLite, связи моделей и ограничения, важные для нескольких пользователей. */
class JobHunterModelsTest extends TestCase
{
    use RefreshDatabase;

    private int $nextTelegramId = 100000;

    /** Создать пользователя напрямую, без фабрик. */
    private function createUser(array $attributes = []): User
    {
        $telegramId = (string) $this->nextTelegramId++;

        return User::create(array_replace([
            'name' => 'Test User',
            'telegram_user_id' => $telegramId,
            'telegram_chat_id' => $telegramId,
            'profile' => ['skills' => ['PHP', 'Laravel', 'PostgreSQL']],
        ], $attributes));
    }

    /** Создать вакансию с уникальным внешним идентификатором. */
    private function createVacancy(array $attributes = []): Vacancy
    {
        $id = (string) Str::uuid7();

        return Vacancy::create(array_replace([
            'source' => 'demo', 'external_id' => $id, 'company' => 'Test Company',
            'title' => 'PHP Developer', 'description' => 'PHP and Laravel development.',
            'url' => 'https://example.com/jobs/'.$id,
            'salary' => ['min' => 180000, 'max' => 230000, 'currency' => 'RUB', 'gross' => false],
            'application_methods' => [['channel' => 'website']], 'discovered_at' => now(),
        ], $attributes));
    }

    /** Создать персональную оценку вакансии. */
    private function createMatch(array $attributes = []): VacancyMatch
    {
        return VacancyMatch::create(array_replace([
            'user_id' => $attributes['user_id'] ?? $this->createUser()->id,
            'vacancy_id' => $attributes['vacancy_id'] ?? $this->createVacancy()->id,
            'score' => 85, 'reason' => 'Relevant experience.', 'analyzed_at' => now(),
        ], $attributes));
    }

    /** Создать отклик без выполнения внешней отправки. */
    private function createJobApplication(array $attributes = []): Application
    {
        return Application::create(array_replace([
            'user_id' => $attributes['user_id'] ?? $this->createUser()->id,
            'vacancy_id' => $attributes['vacancy_id'] ?? $this->createVacancy()->id,
            'channel' => 'website',
        ], $attributes));
    }

    /** Создать подборку на текущий московский день. */
    private function createDigest(array $attributes = []): DailyDigest
    {
        return DailyDigest::create(array_replace([
            'user_id' => $attributes['user_id'] ?? $this->createUser()->id,
            'digest_date' => now('Europe/Moscow')->toDateString(),
        ], $attributes));
    }

    /** Создать элемент подборки с независимым статусом доставки. */
    private function createItem(array $attributes = []): DailyDigestItem
    {
        return DailyDigestItem::create(array_replace([
            'daily_digest_id' => $attributes['daily_digest_id'] ?? $this->createDigest()->id,
            'vacancy_id' => $attributes['vacancy_id'] ?? $this->createVacancy()->id,
        ], $attributes));
    }

    public function test_all_models_generate_uuid_primary_keys(): void
    {
        foreach ([$this->createUser(), $this->createVacancy(), $this->createMatch(), $this->createJobApplication(), $this->createDigest(), $this->createItem()] as $model) {
            $this->assertTrue(Str::isUuid($model->id));
            $this->assertFalse($model->getIncrementing());
        }
    }

    public function test_uuid_migration_preserves_existing_users_and_session_links(): void
    {
        $this->artisan('migrate:rollback', ['--step' => count(glob(database_path('migrations/*.php'))) - 3, '--force' => true])->assertSuccessful();

        DB::table('users')->insert([
            'id' => 7, 'name' => 'Existing User', 'email' => 'existing@example.com', 'password' => 'existing-hash',
        ]);
        DB::table('users')->insert([
            'id' => 42, 'name' => 'Another User', 'email' => 'another@example.com', 'password' => 'another-hash',
        ]);
        DB::table('sessions')->insert([
            'id' => 'existing-session', 'user_id' => 7, 'payload' => 'session-payload', 'last_activity' => time(),
        ]);
        DB::table('sessions')->insert([
            ['id' => 'another-session', 'user_id' => 42, 'payload' => 'another-payload', 'last_activity' => time()],
            ['id' => 'guest-session', 'user_id' => null, 'payload' => 'guest-payload', 'last_activity' => time()],
        ]);

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();

        $user = User::where('email', 'existing@example.com')->firstOrFail();
        $this->assertTrue(Str::isUuid($user->id));
        $this->assertSame('Existing User', $user->name);
        $this->assertDatabaseHas('sessions', ['id' => 'existing-session', 'user_id' => $user->id, 'payload' => 'session-payload']);
        $otherUser = User::where('email', 'another@example.com')->firstOrFail();
        $this->assertTrue(Str::isUuid($otherUser->id));
        $this->assertNotSame($user->id, $otherUser->id);
        $this->assertDatabaseHas('sessions', ['id' => 'another-session', 'user_id' => $otherUser->id]);
        $this->assertDatabaseHas('sessions', ['id' => 'guest-session', 'user_id' => null]);

        $this->artisan('migrate:rollback', ['--step' => count(glob(database_path('migrations/*.php'))) - 3, '--force' => true])->assertSuccessful();
        $numericId = DB::table('users')->where('email', 'existing@example.com')->value('id');
        $this->assertIsInt($numericId);
        $this->assertDatabaseHas('sessions', ['id' => 'existing-session', 'user_id' => $numericId]);
        $otherNumericId = DB::table('users')->where('email', 'another@example.com')->value('id');
        $this->assertIsInt($otherNumericId);
        $this->assertNotSame($numericId, $otherNumericId);
        $this->assertDatabaseHas('sessions', ['id' => 'another-session', 'user_id' => $otherNumericId]);
        $this->assertDatabaseHas('sessions', ['id' => 'guest-session', 'user_id' => null]);
        $newNumericId = DB::table('users')->insertGetId([
            'name' => 'New User', 'email' => 'new@example.com', 'password' => 'new-hash',
        ]);
        $this->assertGreaterThan(max($numericId, $otherNumericId), $newNumericId);

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
    }

    public function test_telegram_users_do_not_need_email_or_password_and_are_not_subscribed_by_default(): void
    {
        $user = $this->createUser()->fresh();
        $other = $this->createUser();

        $this->assertNull($user->email);
        $this->assertNull($user->password);
        $this->assertFalse($user->is_subscribed);
        $this->assertFalse($user->include_unknown_eligibility);
        $this->assertSame(70, $user->minimum_match_score);
        $this->assertIsString($user->telegram_user_id);
        $this->assertNotSame($user->telegram_user_id, $other->telegram_user_id);
        $this->assertSame(['PHP', 'Laravel', 'PostgreSQL'], $user->profile['skills']);
    }

    public function test_telegram_identity_is_unique(): void
    {
        $user = $this->createUser();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->createUser(['telegram_user_id' => $user->telegram_user_id]);
    }

    public function test_resume_content_and_storage_path_are_not_serialized(): void
    {
        $user = $this->createUser([
            'resume_path' => 'resumes/private.pdf',
            'resume_text' => 'Private resume content.',
        ]);

        $this->assertArrayNotHasKey('resume_path', $user->toArray());
        $this->assertArrayNotHasKey('resume_text', $user->toArray());
        $this->assertSame('Private resume content.', $user->resume_text);
    }

    public function test_vacancy_json_and_dates_are_restored_with_correct_types(): void
    {
        $vacancy = $this->createVacancy()->fresh();

        $this->assertFalse($vacancy->salary['gross']);
        $this->assertSame('RUB', $vacancy->salary['currency']);
        $this->assertSame('website', $vacancy->application_methods[0]['channel']);
        $this->assertInstanceOf(Carbon::class, $vacancy->discovered_at);
    }

    public function test_source_and_external_id_cannot_be_imported_twice(): void
    {
        $vacancy = $this->createVacancy();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->createVacancy(['source' => $vacancy->source, 'external_id' => $vacancy->external_id]);
    }

    public function test_same_url_is_unique_even_across_different_sources(): void
    {
        $vacancy = $this->createVacancy();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->createVacancy(['source' => 'another_source', 'url' => $vacancy->url]);
    }

    public function test_one_vacancy_has_independent_matches_and_applications_for_different_users(): void
    {
        $vacancy = $this->createVacancy();
        $a = $this->createUser();
        $b = $this->createUser();

        $matchA = $this->createMatch(['user_id' => $a->id, 'vacancy_id' => $vacancy->id, 'score' => 90]);
        $this->createMatch(['user_id' => $b->id, 'vacancy_id' => $vacancy->id, 'score' => 40]);
        $applicationA = $this->createJobApplication(['user_id' => $a->id, 'vacancy_id' => $vacancy->id]);
        $this->createJobApplication(['user_id' => $b->id, 'vacancy_id' => $vacancy->id]);

        $this->assertSame(90, $a->vacancyMatches()->firstOrFail()->score);
        $this->assertSame(40, $b->vacancyMatches()->firstOrFail()->score);
        $this->assertSame('unknown', $matchA->eligibility);
        $this->assertSame([], $matchA->critical_mismatches);
        $this->assertSame(2, $vacancy->matches()->count());
        $this->assertSame(2, $vacancy->applications()->count());
        $this->assertTrue($matchA->user->is($a));
        $this->assertTrue($applicationA->vacancy->is($vacancy));
    }

    public function test_match_is_unique_for_a_user_and_vacancy(): void
    {
        $match = $this->createMatch();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->createMatch(['user_id' => $match->user_id, 'vacancy_id' => $match->vacancy_id]);
    }

    public function test_application_is_unique_for_a_user_and_vacancy(): void
    {
        $application = $this->createJobApplication();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->createJobApplication(['user_id' => $application->user_id, 'vacancy_id' => $application->vacancy_id]);
    }

    public function test_digest_date_is_stored_without_time_and_can_be_found_again(): void
    {
        $user = $this->createUser();
        $digest = $this->createDigest(['user_id' => $user->id, 'digest_date' => CarbonImmutable::parse('2026-11-03 09:00:00', 'Europe/Moscow')]);

        $sameDigest = DailyDigest::firstOrCreate(['user_id' => $user->id, 'digest_date' => '2026-11-03']);

        $this->assertTrue($sameDigest->is($digest));
        $this->assertInstanceOf(CarbonImmutable::class, $sameDigest->digest_date);
        $this->assertSame('2026-11-03', $sameDigest->getRawOriginal('digest_date'));
        $this->assertTrue($user->dailyDigests()->firstOrFail()->is($digest));
    }

    public function test_a_user_has_only_one_digest_per_day(): void
    {
        $digest = $this->createDigest();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->createDigest(['user_id' => $digest->user_id, 'digest_date' => $digest->digest_date]);
    }

    public function test_items_track_partial_delivery_and_belong_to_their_digest(): void
    {
        $digest = $this->createDigest();
        $delivered = $this->createItem(['daily_digest_id' => $digest->id,
            'status' => 'sent', 'telegram_message_id' => '123', 'sent_at' => now(),
        ]);
        $pending = $this->createItem(['daily_digest_id' => $digest->id]);

        $this->assertSame(2, $digest->items()->count());
        $this->assertTrue($delivered->dailyDigest->is($digest));
        $this->assertTrue($delivered->vacancy->dailyDigestItems()->firstOrFail()->is($delivered));
        $this->assertNotNull($delivered->fresh()->sent_at);
        $this->assertNull($pending->sent_at);
        $this->assertNull($digest->sent_at);
    }

    public function test_a_vacancy_cannot_be_added_twice_to_the_same_digest(): void
    {
        $item = $this->createItem();

        $this->expectException(UniqueConstraintViolationException::class);
        $this->createItem(['daily_digest_id' => $item->daily_digest_id, 'vacancy_id' => $item->vacancy_id]);
    }

    public function test_deleting_a_user_removes_their_history_but_keeps_shared_vacancies(): void
    {
        $user = $this->createUser();
        $vacancy = $this->createVacancy();
        $this->createMatch(['user_id' => $user->id, 'vacancy_id' => $vacancy->id]);
        $this->createJobApplication(['user_id' => $user->id, 'vacancy_id' => $vacancy->id]);
        $digest = $this->createDigest(['user_id' => $user->id]);
        $this->createItem(['daily_digest_id' => $digest->id, 'vacancy_id' => $vacancy->id]);

        $user->delete();

        $this->assertDatabaseCount('vacancies', 1);
        foreach (['vacancy_matches', 'applications', 'daily_digests', 'daily_digest_items'] as $table) {
            $this->assertDatabaseCount($table, 0);
        }
    }

    public function test_vacancies_with_application_history_cannot_be_deleted(): void
    {
        $application = $this->createJobApplication();

        $this->expectException(QueryException::class);
        $application->vacancy->delete();
    }

    public function test_application_status_is_cast_to_enum_and_stored_as_string(): void
    {
        $application = $this->createJobApplication();

        $this->assertSame(ApplicationStatus::Pending, $application->status);
        $application->update(['status' => ApplicationStatus::Sent]);

        $this->assertSame(ApplicationStatus::Sent, $application->fresh()->status);
        $this->assertSame('sent', $application->fresh()->toArray()['status']);
        $this->assertDatabaseHas('applications', ['id' => $application->id, 'status' => 'sent']);
    }

    public function test_unknown_application_status_is_rejected_by_the_enum(): void
    {
        $this->expectException(\ValueError::class);
        $this->createJobApplication(['status' => 'invented_status']);
    }

    public function test_new_migrations_can_be_rolled_back_on_an_empty_database(): void
    {
        $this->artisan('migrate:rollback', ['--step' => count(glob(database_path('migrations/*.php'))) - 3, '--force' => true])->assertSuccessful();

        $this->assertTrue(Schema::hasTable('users'));
        $this->assertFalse(Schema::hasColumn('users', 'telegram_user_id'));
        $this->assertFalse(Schema::hasTable('vacancies'));
        $this->assertFalse(Schema::hasTable('daily_digest_items'));

        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        $this->assertTrue(Schema::hasTable('vacancies'));
    }
}
