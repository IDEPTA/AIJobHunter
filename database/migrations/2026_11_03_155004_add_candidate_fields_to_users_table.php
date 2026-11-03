<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /** Добавить Telegram-профиль и сделать email-аутентификацию необязательной. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Пользователю бота не требуется выдуманный email или пароль.
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
            $table->string('telegram_user_id', 32)->nullable()->unique();
            $table->string('telegram_chat_id', 32)->nullable();
            $table->boolean('is_subscribed')->default(false)->index();
            $table->json('profile')->nullable()->comment('Опыт, стек, язык и предпочтения кандидата.');
            $table->string('resume_path')->nullable()->comment('Путь к PDF в приватном хранилище.');
            $table->text('resume_text')->nullable();
            $table->unsignedTinyInteger('minimum_match_score')->default(70);
            $table->boolean('include_unknown_eligibility')->default(false);
        });
    }

    /** Отменить изменения этой миграции. */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['telegram_user_id']);
            $table->dropIndex(['is_subscribed']);
            $table->dropColumn([
                'telegram_user_id', 'telegram_chat_id', 'is_subscribed', 'profile',
                'resume_path', 'resume_text', 'minimum_match_score', 'include_unknown_eligibility',
            ]);

            // Перед откатом Telegram-пользователям необходимо заполнить email и пароль.
            $table->string('email')->nullable(false)->change();
            $table->string('password')->nullable(false)->change();
        });
    }
};
