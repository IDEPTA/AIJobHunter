<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Jobs\SendTelegramVacancy;
use App\Models\DailyDigest;
use App\Models\DailyDigestItem;
use App\Models\User;
use App\Models\VacancyMatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/** Подготовка персональной подборки и учёт подтверждённых отправок в Telegram. */
class TelegramDigestService
{
    /**
     * Импорт и задания сохраняются в одной БД; повторный импорт не создаёт рассылку заново.
     *
     * @param list<string> $vacancyIds Только вакансии текущего импорта.
     * @return array{status: string, queued: int, digest_id: ?string, reason: ?string}
     */
    public function queueFor(User $user, array $vacancyIds): array
    {
        return DB::transaction(function () use ($user, $vacancyIds): array {
            $user = User::query()->lockForUpdate()->findOrFail($user->id);

            if (!config('services.telegram.bot_token') || !$user->telegram_chat_id) {
                return $this->result('not_configured', reason: 'Не настроен бот или Telegram-чат пользователя.');
            }

            if (!$user->is_subscribed) {
                return $this->result('disabled', reason: 'Рассылка отключена пользователем.');
            }

            $date = now('Europe/Moscow')->toDateString();
            $digest = DailyDigest::where('user_id', $user->id)->where('digest_date', $date)->first();
            $remaining = max(0, (int) config('services.telegram.digest_limit', 10) - ($digest?->items()->count() ?? 0));

            if ($remaining === 0 || $vacancyIds === []) {
                return $this->result('skipped', digestId: $digest?->id, reason: 'Пустой импорт или достигнут дневной лимит.');
            }

            $matches = VacancyMatch::query()->where('user_id', $user->id)
                ->whereIn('vacancy_id', $vacancyIds)
                ->where('score', '>=', $user->minimum_match_score)
                ->whereIn('eligibility', $user->include_unknown_eligibility ? ['eligible', 'unknown'] : ['eligible'])
                ->whereJsonLength('critical_mismatches', 0)
                ->whereNotIn('vacancy_id', DailyDigestItem::select('vacancy_id')->where('user_id', $user->id))
                ->with('vacancy')->orderByDesc('score')->orderBy('id')->limit($remaining)->get();

            if ($matches->isEmpty()) {
                return $this->result('skipped', digestId: $digest?->id, reason: 'Нет новых вакансий, соответствующих фильтрам профиля.');
            }

            $digest ??= DailyDigest::create(['user_id' => $user->id, 'digest_date' => $date]);

            foreach ($matches as $match) {
                $item = $digest->items()->create([
                    'user_id' => $user->id,
                    'vacancy_id' => $match->vacancy_id,
                    'telegram_chat_id' => $user->telegram_chat_id,
                    'message_text' => $this->message($match),
                ]);
                SendTelegramVacancy::dispatch($item->id, $user->id);
            }

            $digest->update(['status' => DeliveryStatus::Pending, 'sent_at' => null, 'error_message' => null]);

            return $this->result('queued', $matches->count(), $digest->id);
        }, 3);
    }

    /** Атомарно занять сообщение перед запросом: повторный запуск не повторяет отправку. */
    public function deliver(string $itemId, TelegramService $telegram): void
    {
        $claimed = DailyDigestItem::whereKey($itemId)->where('status', DeliveryStatus::Pending->value)
            ->update(['status' => DeliveryStatus::Sending->value, 'updated_at' => now()]);

        if (!$claimed) {
            return;
        }

        $item = DailyDigestItem::with('dailyDigest.user')->findOrFail($itemId);
        $user = $item->dailyDigest->user;

        if (!$user->is_subscribed || $item->user_id !== $user->id || !$item->telegram_chat_id
            || $item->telegram_chat_id !== $user->telegram_chat_id || !$item->message_text
            || !config('services.telegram.bot_token')) {
            $item->update(['status' => DeliveryStatus::Failed, 'error_message' => 'Доставка отменена: изменились настройки получателя или бота.']);
            $this->refreshDigest($item->daily_digest_id);

            return;
        }

        try {
            $result = $telegram->sendMessage($item->message_text, $item->telegram_chat_id);
        } catch (Throwable $exception) {
            // Telegram мог принять сообщение до обрыва связи. Автоматический повтор запрещён.
            $item->update(['status' => DeliveryStatus::Unknown, 'error_message' => 'Telegram не подтвердил доставку. Автоматический повтор отключён.']);
            Log::warning('Telegram delivery was not confirmed.', ['item_id' => $item->id]);
            $this->refreshDigest($item->daily_digest_id);

            return;
        }

        $item->update([
            'status' => DeliveryStatus::Sent,
            'telegram_message_id' => (string) $result['message_id'],
            'sent_at' => now(),
            'error_message' => null,
        ]);
        $this->refreshDigest($item->daily_digest_id);
        Log::info('Telegram vacancy delivered.', ['item_id' => $item->id]);
    }

    /** После аварии результат начатого сетевого запроса нельзя считать неуспешной отправкой. */
    public function markInterrupted(string $itemId): void
    {
        $item = DailyDigestItem::find($itemId);

        if (!$item || !in_array($item->status, [DeliveryStatus::Pending, DeliveryStatus::Sending], true)) {
            return;
        }

        $status = $item->status === DeliveryStatus::Sending ? DeliveryStatus::Unknown : DeliveryStatus::Failed;
        DailyDigestItem::whereKey($itemId)->where('status', $item->status->value)->update([
            'status' => $status->value,
            'error_message' => 'Обработка прервана. Автоматический повтор отключён.',
        ]);
        $this->refreshDigest($item->daily_digest_id);
    }

    /** Подборка считается отправленной только после подтверждения каждого сообщения. */
    private function refreshDigest(string $digestId): void
    {
        DB::transaction(function () use ($digestId): void {
            $digest = DailyDigest::lockForUpdate()->findOrFail($digestId);
            $statuses = $digest->items()->toBase()->pluck('status')->all();
            $status = match (true) {
                in_array('pending', $statuses, true), in_array('sending', $statuses, true) => DeliveryStatus::Sending,
                in_array('unknown', $statuses, true) => DeliveryStatus::Unknown,
                in_array('failed', $statuses, true) => DeliveryStatus::Failed,
                default => DeliveryStatus::Sent,
            };
            $digest->update([
                'status' => $status,
                'sent_at' => $status === DeliveryStatus::Sent ? now() : null,
                'error_message' => in_array($status, [DeliveryStatus::Failed, DeliveryStatus::Unknown], true)
                    ? 'Не все сообщения имеют подтверждение доставки.' : null,
            ]);
        }, 3);
    }

    /** Текст без HTML/Markdown; полный URL сохраняется даже при длинном AI-анализе. */
    private function message(VacancyMatch $match): string
    {
        $vacancy = $match->vacancy;
        $salary = $vacancy->salary;
        $amount = static fn ($value): string => number_format((float) $value, 0, '.', ' ');
        $range = match (true) {
            isset($salary['min'], $salary['max']) => $amount($salary['min']) . '–' . $amount($salary['max']),
            isset($salary['min']) => 'от ' . $amount($salary['min']),
            isset($salary['max']) => 'до ' . $amount($salary['max']),
            default => 'не указана',
        };
        $salaryText = $range === 'не указана' ? $range : $range . ' ' . ($salary['currency'] ?? '')
            . ' ' . (['month' => '/ месяц', 'year' => '/ год', 'hour' => '/ час'][$salary['period'] ?? ''] ?? '(период не указан)')
            . ' ' . (isset($salary['gross']) ? ($salary['gross'] ? 'до налогов' : 'на руки') : '(налоги не уточнены)');
        $format = ['remote' => 'удалённо', 'hybrid' => 'гибрид', 'office' => 'офис', 'unknown' => 'не указан'];
        $text = Str::limit($vacancy->title, 180) . ' — ' . Str::limit($vacancy->company, 120)
            . "\n\nЗарплата: " . $salaryText
            . "\nФормат: " . ($format[$vacancy->remote_type] ?? 'не указан')
            . "\nГеография: " . Str::limit($vacancy->location ?? 'не указана', 180)
            . "\nАнглийский: " . ($vacancy->english_level ?? 'не указан')
            . "\nСоответствие: {$match->score}/100"
            . ($match->eligibility === 'unknown' ? "\n⚠ Доступность для вашей страны не подтверждена." : '')
            . "\n\nAI-анализ: " . Str::limit($match->reason, 700);

        return mb_substr($text, 0, max(0, 4096 - mb_strlen($vacancy->url) - 2)) . "\n\n" . $vacancy->url;
    }

    /** @return array{status: string, queued: int, digest_id: ?string, reason: ?string} */
    private function result(string $status, int $queued = 0, ?string $digestId = null, ?string $reason = null): array
    {
        return ['status' => $status, 'queued' => $queued, 'digest_id' => $digestId, 'reason' => $reason];
    }
}
