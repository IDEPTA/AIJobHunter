<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * Пользователь Telegram, его профиль кандидата и настройки подборок.
 *
 * Email и пароль необязательны: для работы с ботом достаточно Telegram ID.
 *
 * @property string $id
 * @property string $name
 * @property string|null $email
 * @property string|null $password
 * @property string|null $telegram_user_id Идентификатор пользователя Telegram.
 * @property string|null $telegram_chat_id Личный чат для доставки подборок.
 * @property bool $is_subscribed Согласие получать подборки; по умолчанию выключено.
 * @property array<string, mixed>|null $profile Опыт, стек, язык, зарплатные и географические предпочтения.
 * @property string|null $resume_path Путь к PDF в приватном хранилище.
 * @property string|null $resume_text Текст резюме для анализа агентом.
 * @property int $minimum_match_score Минимальная оценка вакансии для подборки.
 * @property bool $include_unknown_eligibility Показывать вакансии с неизвестной доступностью.
 * @property Carbon|null $email_verified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, VacancyMatch> $vacancyMatches
 * @property-read Collection<int, Application> $applications
 * @property-read Collection<int, DailyDigest> $dailyDigests
 */
class User extends Authenticatable implements OAuthenticatable
{
    use HasApiTokens;
    use HasUuids;
    use Notifiable;

    /** @var list<string> Поля, доступные для массового заполнения. */
    protected $fillable = [
        'name',
        'email',
        'password',
        'telegram_user_id',
        'telegram_chat_id',
        'is_subscribed',
        'profile',
        'resume_path',
        'resume_text',
        'minimum_match_score',
        'include_unknown_eligibility',
    ];

    /** @var list<string> Приватные поля, исключённые из сериализации. */
    protected $hidden = ['password', 'remember_token', 'resume_path', 'resume_text'];

    /** @var array<string, mixed> Значения доступны и до повторного чтения модели из БД. */
    protected $attributes = [
        'is_subscribed' => false,
        'minimum_match_score' => 70,
        'include_unknown_eligibility' => false,
    ];

    /** @var array<string, string> Преобразования значений атрибутов. */
    protected $casts = [
        'email_verified_at' => 'datetime',
        'password' => 'hashed',
        'telegram_user_id' => 'string',
        'telegram_chat_id' => 'string',
        'is_subscribed' => 'boolean',
        'profile' => 'array',
        'minimum_match_score' => 'integer',
        'include_unknown_eligibility' => 'boolean',
    ];

    /**
     * Персональные оценки вакансий: одна и та же вакансия может иметь разные оценки.
     *
     * @return HasMany<VacancyMatch, $this>
     */
    public function vacancyMatches(): HasMany
    {
        return $this->hasMany(VacancyMatch::class);
    }

    /** @return HasMany<Application, $this> Отклики, выбранные этим пользователем. */
    public function applications(): HasMany
    {
        return $this->hasMany(Application::class);
    }

    /** @return HasMany<DailyDigest, $this> История ежедневных подборок пользователя. */
    public function dailyDigests(): HasMany
    {
        return $this->hasMany(DailyDigest::class);
    }
}
