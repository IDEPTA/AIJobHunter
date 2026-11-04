<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Вакансия внутри подборки и состояние доставки её Telegram-сообщения.
 *
 * sending или unknown после сбоя не являются разрешением на повторную отправку:
 * результат доставки сначала необходимо проверить.
 *
 * @property string $id
 * @property string $daily_digest_id
 * @property string $vacancy_id
 * @property string|null $user_id Получатель; null допустим только для старых записей.
 * @property string|null $telegram_chat_id Зафиксированный чат получателя.
 * @property string|null $message_text Подготовленный текст сообщения.
 * @property DeliveryStatus $status
 * @property string|null $telegram_message_id Идентификатор сообщения внутри чата пользователя.
 * @property string|null $error_message
 * @property Carbon|null $sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read DailyDigest $dailyDigest
 * @property-read Vacancy $vacancy
 */
class DailyDigestItem extends Model
{
    use HasUuids;

    /** @var list<string> Поля, доступные для массового заполнения. */
    protected $fillable = [
        'daily_digest_id',
        'vacancy_id',
        'user_id',
        'telegram_chat_id',
        'message_text',
        'status',
        'telegram_message_id',
        'error_message',
        'sent_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => DeliveryStatus::Pending->value];

    /** @var array<string, string> Преобразования значений атрибутов. */
    protected $casts = [
        'status' => DeliveryStatus::class,
        'sent_at' => 'datetime',
    ];

    /** @return BelongsTo<DailyDigest, $this> */
    public function dailyDigest(): BelongsTo
    {
        return $this->belongsTo(DailyDigest::class);
    }

    /** @return BelongsTo<Vacancy, $this> */
    public function vacancy(): BelongsTo
    {
        return $this->belongsTo(Vacancy::class);
    }
}
