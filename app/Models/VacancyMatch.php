<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Результат анализа одной вакансии для одного пользователя.
 *
 * Оценка является эвристикой AI, а не вероятностью трудоустройства.
 * Отсутствие сведений о доступности означает unknown, а не eligible.
 *
 * @property string $id
 * @property string $user_id
 * @property string $vacancy_id
 * @property int $score Оценка соответствия от 0 до 100.
 * @property string $reason Краткое объяснение оценки.
 * @property 'eligible'|'ineligible'|'unknown' $eligibility
 * @property list<string> $critical_mismatches Критические несоответствия профилю.
 * @property Carbon $analyzed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read Vacancy $vacancy
 */
class VacancyMatch extends Model
{
    use HasUuids;

    /** @var list<string> Поля, доступные для массового заполнения. */
    protected $fillable = [
        'user_id',
        'vacancy_id',
        'score',
        'reason',
        'eligibility',
        'critical_mismatches',
        'analyzed_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['eligibility' => 'unknown', 'critical_mismatches' => '[]'];

    /** @var array<string, string> Преобразования значений атрибутов. */
    protected $casts = [
        'score' => 'integer',
        'critical_mismatches' => 'array',
        'analyzed_at' => 'datetime',
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Vacancy, $this> */
    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class);
    }
}
