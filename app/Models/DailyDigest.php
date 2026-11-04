<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Подборка вакансий пользователя за календарный день по Москве.
 *
 * Каждое Telegram-сообщение хранится в отдельном DailyDigestItem:
 * подборка может быть доставлена частично.
 *
 * @property string $id
 * @property string $user_id
 * @property CarbonImmutable $digest_date Дата подборки без времени.
 * @property DeliveryStatus $status
 * @property string|null $error_message
 * @property Carbon|null $sent_at Время доставки всей подборки.
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 * @property-read Collection<int, DailyDigestItem> $items
 */
class DailyDigest extends Model
{
    use HasUuids;

    /** @var list<string> Поля, доступные для массового заполнения. */
    protected $fillable = [
        'user_id',
        'digest_date',
        'status',
        'error_message',
        'sent_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => DeliveryStatus::Pending->value];

    /** @var array<string, string> Преобразования значений атрибутов. */
    protected $casts = [
        'status' => DeliveryStatus::class,
        'digest_date' => 'immutable_date:Y-m-d',
        'sent_at' => 'datetime',
    ];

    /**
     * Сохраняем DATE как Y-m-d, чтобы поиск по дате одинаково работал и в SQLite.
     *
     * @return Attribute<never, string>
     */
    protected function digestDate(): Attribute
    {
        return Attribute::make(
            set: static fn (DateTimeInterface|string $value): string => $value instanceof DateTimeInterface
                ? $value->format('Y-m-d')
                : CarbonImmutable::parse($value)->toDateString(),
        );
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<DailyDigestItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(DailyDigestItem::class);
    }
}
