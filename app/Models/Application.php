<?php

namespace App\Models;

use App\Enums\ApplicationStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Отклик пользователя на выбранную им вакансию.
 *
 * sent допускается только после подтверждения внешней отправки.
 * Если отправка началась, но результат неизвестен, требуется проверка,
 * а не автоматическая повторная отправка резюме.
 *
 * @property string $id
 * @property string $user_id
 * @property string $vacancy_id
 * @property ApplicationStatus $status
 * @property string|null $channel Фактически выбранный канал: email, linkedin, website и другие.
 * @property string|null $cover_letter Сохранённое персональное сопроводительное письмо.
 * @property string|null $external_reference Подтверждение отправки во внешней системе.
 * @property string|null $error_message
 * @property Carbon|null $submission_started_at Начало внешней отправки для проверки неопределённого результата.
 * @property Carbon|null $applied_at Время подтверждённой отправки.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read Vacancy $vacancy
 */
class Application extends Model
{
    use HasUuids;

    /** @var list<string> Поля, доступные для массового заполнения. */
    protected $fillable = [
        'user_id',
        'vacancy_id',
        'status',
        'channel',
        'cover_letter',
        'external_reference',
        'error_message',
        'submission_started_at',
        'applied_at',
    ];

    protected $attributes = [
        'status' => ApplicationStatus::Pending->value
    ];

    /** @var array<string, string> Преобразования значений атрибутов. */
    protected $casts = [
        'status' => ApplicationStatus::class,
        'submission_started_at' => 'datetime',
        'applied_at' => 'datetime',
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
