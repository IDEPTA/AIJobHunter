<?php

namespace App\Services;

use App\Models\User;
use App\Models\Vacancy;
use App\Models\VacancyMatch;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Сохранить общие вакансии и персональные оценки одним атомарным импортом. */
class VacancyBatchService
{
    public function __construct(private TelegramDigestService $digests)
    {
    }

    /**
     * При повторной доставке записи не дублируются.
     * Общие сведения существующей вакансии не перезаписываются чужой подборкой.
     *
     * @param list<array<string, mixed>> $vacancies Проверенные входные данные.
     * @return array{processed: int, created: int, existing: int, items: list<array{vacancy_id: string, match_id: string}>, delivery: array<string, mixed>}
     */
    public function store(User $user, array $vacancies): array
    {
        return DB::transaction(function () use ($user, $vacancies): array {
            $result = ['processed' => count($vacancies), 'created' => 0, 'existing' => 0, 'items' => []];

            foreach ($vacancies as $index => $data) {
                $vacancy = $this->findOrCreateVacancy(Arr::except($data, ['match']), $index);
                $result[$vacancy->wasRecentlyCreated ? 'created' : 'existing']++;

                $match = VacancyMatch::updateOrCreate(
                    ['user_id' => $user->id, 'vacancy_id' => $vacancy->id],
                    [
                        'score' => $data['match']['score'],
                        'reason' => $data['match']['reason'],
                        'eligibility' => $data['match']['eligibility'] ?? 'unknown',
                        'critical_mismatches' => $data['match']['critical_mismatches'],
                        'analyzed_at' => now(),
                    ],
                );

                $result['items'][] = ['vacancy_id' => $vacancy->id, 'match_id' => $match->id];
            }

            $result['delivery'] = $this->digests->queueFor($user, array_column($result['items'], 'vacancy_id'));

            return $result;
        }, 3);
    }

    /** Найти вакансию по идентификатору источника либо по точному URL. */
    private function findOrCreateVacancy(array $data, int $index): Vacancy
    {
        $identity = [
            'source' => $data['source'],
            'external_id' => $data['external_id']
        ];
        $byIdentity = Vacancy::where($identity)->first();
        $byUrl = Vacancy::where('url', $data['url'])->first();

        if ($byIdentity && $byUrl && !$byIdentity->is($byUrl)) {
            throw ValidationException::withMessages([
                'vacancies.' . $index . '.url' => 'The source identifier and URL refer to different stored vacancies.',
            ]);
        }

        if ($byIdentity || $byUrl) {
            return $byIdentity ?? $byUrl;
        }

        try {
            return Vacancy::query()->createOrFirst($identity, [
                ...Arr::except($data, ['source', 'external_id']),
                'discovered_at' => now(),
            ]);
        } catch (UniqueConstraintViolationException $exception) {
            // Другой импорт мог сохранить тот же URL под другим источником.
            return Vacancy::where('url', $data['url'])->first() ?? throw $exception;
        }
    }
}
