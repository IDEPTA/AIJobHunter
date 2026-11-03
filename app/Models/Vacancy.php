<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Общие данные вакансии, не зависящие от профиля пользователя.
 *
 * Оценка соответствия хранится в VacancyMatch, а не в самой вакансии.
 *
 * @property string $id
 * @property string $source Источник: hh, linkedin, company и другие.
 * @property string $external_id Идентификатор в исходной системе.
 * @property string $company
 * @property string $title
 * @property string $description
 * @property string|null $requirements
 * @property array{min?: int|float|null, max?: int|float|null, currency?: string, gross?: bool|null, period?: string}|null $salary
 * @property string|null $location
 * @property 'remote'|'hybrid'|'office'|'unknown' $remote_type
 * @property string|null $english_level
 * @property string|null $geographic_restrictions Ограничения, прямо указанные работодателем.
 * @property string $url
 * @property array<int, array<string, mixed>>|null $application_methods Каналы отклика и опубликованные контакты с источником.
 * @property Carbon|null $published_at
 * @property Carbon $discovered_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, VacancyMatch> $matches
 * @property-read Collection<int, Application> $applications
 * @property-read Collection<int, DailyDigestItem> $dailyDigestItems
 */
class Vacancy extends Model
{
    use HasUuids;

    /** @var list<string> Поля, доступные для массового заполнения. */
    protected $fillable = [
        'source',
        'external_id',
        'company',
        'title',
        'description',
        'requirements',
        'salary',
        'location',
        'remote_type',
        'english_level',
        'geographic_restrictions',
        'url',
        'application_methods',
        'published_at',
        'discovered_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['remote_type' => 'unknown'];

    /** @var array<string, string> Преобразования значений атрибутов. */
    protected $casts = [
        'salary' => 'array',
        'application_methods' => 'array',
        'published_at' => 'datetime',
        'discovered_at' => 'datetime',
    ];

    /** @return HasMany<VacancyMatch, $this> Оценки для разных пользователей. */
    public function matches(): HasMany
    {
        return $this->hasMany(VacancyMatch::class);
    }

    /** @return HasMany<Application, $this> */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /** @return HasMany<DailyDigestItem, $this> Включения вакансии в подборки. */
    public function dailyDigestItems(): HasMany
    {
        return $this->hasMany(DailyDigestItem::class);
    }
}
