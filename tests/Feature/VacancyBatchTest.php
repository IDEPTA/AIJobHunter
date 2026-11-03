<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Vacancy;
use App\Models\VacancyMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

/** Проверки импорта используют тестовую SQLite и не вызывают внешние сервисы. */
class VacancyBatchTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'test-ingest-token-at-least-32-characters';

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.chatgpt.ingest_token' => self::TOKEN]);
        Http::preventStrayRequests();
    }

    private function user(): User
    {
        return User::create(['name' => 'Developer']);
    }

    private function vacancy(array $changes = []): array
    {
        return array_replace([
            'source' => 'hh', 'external_id' => '123456',
            'company' => 'Test Company', 'title' => 'Middle PHP Developer',
            'description' => 'Разработка backend на PHP и Laravel.',
            'url' => 'https://example.com/jobs/123456',
            'salary' => ['min' => 180000, 'max' => 230000, 'currency' => 'RUB', 'gross' => false, 'period' => 'month'],
            'remote_type' => 'remote',
            'match' => ['score' => 90, 'reason' => 'Подходящий опыт PHP и Laravel.', 'eligibility' => 'eligible', 'critical_mismatches' => []],
        ], $changes);
    }

    private function sendBatch(string $userId, array $vacancies): \Illuminate\Testing\TestResponse
    {
        return $this->postJson('/api/v1/vacancy-batches', [
            'user_id' => $userId, 'vacancies' => $vacancies,
        ], ['Authorization' => 'Bearer '.self::TOKEN]);
    }

    public function test_import_requires_a_separate_service_token(): void
    {
        $this->postJson('/api/v1/vacancy-batches')->assertUnauthorized();
        $this->postJson('/api/v1/vacancy-batches', [], ['Authorization' => 'Bearer wrong-token'])->assertUnauthorized();
        $this->assertDatabaseCount('vacancies', 0);
    }

    public function test_unconfigured_endpoint_is_closed(): void
    {
        config(['services.chatgpt.ingest_token' => null]);
        $this->postJson('/api/v1/vacancy-batches')->assertStatus(503);
    }

    public function test_unexpected_service_error_returns_a_safe_json_response(): void
    {
        $this->mock(\App\Services\VacancyBatchService::class, function (\Mockery\MockInterface $mock): void {
            $mock->shouldReceive('store')->once()->andThrow(new \RuntimeException('Internal database details.'));
        });

        $this->sendBatch($this->user()->id, [$this->vacancy()])
            ->assertStatus(500)
            ->assertExactJson(['message' => 'Не удалось сохранить вакансии. Попробуйте позже.']);
    }

    public function test_valid_batch_saves_vacancy_and_personal_match_without_external_actions(): void
    {
        $user = $this->user();
        $response = $this->sendBatch($user->id, [$this->vacancy()])->assertOk()
            ->assertJsonPath('data.processed', 1)->assertJsonPath('data.created', 1)->assertJsonPath('data.existing', 0);
        $vacancy = Vacancy::findOrFail($response->json('data.items.0.vacancy_id'));
        $match = VacancyMatch::findOrFail($response->json('data.items.0.match_id'));

        $this->assertTrue(Str::isUuid($vacancy->id));
        $this->assertSame($user->id, $match->user_id);
        $this->assertSame(90, $match->score);
        $this->assertFalse($vacancy->salary['gross']);
        $this->assertDatabaseCount('applications', 0);
        $this->assertDatabaseCount('daily_digests', 0);
        Http::assertNothingSent();
    }

    public function test_repeated_batches_update_the_match_without_duplicating_vacancies(): void
    {
        $user = $this->user();
        $first = $this->sendBatch($user->id, [$this->vacancy()])->assertOk();
        $data = $this->vacancy();
        $data['title'] = 'Changed by repeated import';
        $data['match']['score'] = 80;
        $this->sendBatch($user->id, [$data])->assertOk()->assertJsonPath('data.created', 0)
            ->assertJsonPath('data.existing', 1)->assertJsonPath('data.items.0.vacancy_id', $first->json('data.items.0.vacancy_id'));

        $this->assertDatabaseCount('vacancies', 1);
        $this->assertDatabaseCount('vacancy_matches', 1);
        $this->assertSame(80, VacancyMatch::firstOrFail()->score);
        $this->assertSame('Middle PHP Developer', Vacancy::firstOrFail()->title);
    }

    public function test_shared_url_uses_one_vacancy_and_independent_scores_for_two_users(): void
    {
        $a = $this->user();
        $b = $this->user();
        $this->sendBatch($a->id, [$this->vacancy()])->assertOk();
        $data = $this->vacancy(['source' => 'company', 'external_id' => 'different-id']);
        $data['match']['score'] = 72;
        $this->sendBatch($b->id, [$data])->assertOk()->assertJsonPath('data.existing', 1);

        $this->assertDatabaseCount('vacancies', 1);
        $this->assertDatabaseCount('vacancy_matches', 2);
        $this->assertSame(90, $a->vacancyMatches()->firstOrFail()->score);
        $this->assertSame(72, $b->vacancyMatches()->firstOrFail()->score);
    }

    public function test_missing_eligibility_is_unknown(): void
    {
        $data = $this->vacancy();
        unset($data['match']['eligibility']);
        $this->sendBatch($this->user()->id, [$data])->assertOk();
        $this->assertSame('unknown', VacancyMatch::firstOrFail()->eligibility);
    }

    public function test_empty_result_is_allowed_without_inventing_vacancies(): void
    {
        $this->sendBatch($this->user()->id, [])->assertOk()
            ->assertJsonPath('data.processed', 0)->assertJsonPath('data.items', []);
        $this->assertDatabaseCount('vacancies', 0);
    }

    public function test_invalid_entry_rejects_the_entire_batch(): void
    {
        $invalid = $this->vacancy(['external_id' => 'other', 'url' => 'https://example.com/jobs/other']);
        $invalid['match']['score'] = 101;
        $this->sendBatch($this->user()->id, [$this->vacancy(), $invalid])->assertUnprocessable()
            ->assertJsonValidationErrors('vacancies.1.match.score');
        $this->assertDatabaseCount('vacancies', 0);
        $this->assertDatabaseCount('vacancy_matches', 0);
    }

    public function test_invalid_urls_unknown_fields_and_duplicates_are_rejected(): void
    {
        $user = $this->user();
        $this->sendBatch($user->id, [$this->vacancy(['url' => 'javascript:alert(1)'])])->assertUnprocessable();
        $this->sendBatch($user->id, [$this->vacancy(['surprise_field' => true])])->assertUnprocessable();
        $this->sendBatch($user->id, [$this->vacancy(), $this->vacancy()])->assertUnprocessable();
        $this->sendBatch($user->id, [$this->vacancy(), $this->vacancy(['url' => 'https://example.com/jobs/other'])])
            ->assertUnprocessable()->assertJsonValidationErrors('vacancies.1.external_id');
    }

    public function test_unknown_user_is_rejected(): void
    {
        $this->sendBatch((string) Str::uuid(), [$this->vacancy()])->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');
    }

    public function test_salary_bounds_and_email_evidence_are_validated(): void
    {
        $user = $this->user();
        $this->sendBatch($user->id, [$this->vacancy(['salary' => ['min' => 230000, 'max' => 180000, 'currency' => 'RUB']])])
            ->assertUnprocessable()->assertJsonValidationErrors('vacancies.0.salary.max');
        $this->sendBatch($user->id, [$this->vacancy(['salary' => ['max' => 230000, 'currency' => 'RUB']])])->assertOk();
        $this->sendBatch($user->id, [$this->vacancy(['application_methods' => [['channel' => 'email', 'email' => 'jobs@example.com']]])])
            ->assertUnprocessable();
        $this->sendBatch($user->id, [$this->vacancy(['salary' => null])])->assertOk();
    }

    public function test_conflicting_stored_identifiers_roll_back_the_whole_import(): void
    {
        $user = $this->user();
        $this->sendBatch($user->id, [
            $this->vacancy(),
            $this->vacancy(['external_id' => 'second', 'url' => 'https://example.com/jobs/second']),
        ])->assertOk();

        $new = $this->vacancy(['external_id' => 'new', 'url' => 'https://example.com/jobs/new']);
        $conflict = $this->vacancy(['url' => 'https://example.com/jobs/second']);
        $this->sendBatch($user->id, [$new, $conflict])->assertUnprocessable()
            ->assertJsonValidationErrors('vacancies.1.url');

        $this->assertDatabaseCount('vacancies', 2);
        $this->assertDatabaseCount('vacancy_matches', 2);
    }
}
