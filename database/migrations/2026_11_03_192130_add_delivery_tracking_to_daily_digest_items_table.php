<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /** Добавить получателя и неизменяемый текст подготовленного сообщения. */
    public function up(): void
    {
        Schema::table('daily_digest_items', function (Blueprint $table): void {
            $table->foreignUuid('user_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('telegram_chat_id', 32)->nullable();
            $table->text('message_text')->nullable();
        });

        DB::table('daily_digest_items')->update([
            'user_id' => DB::raw('(select user_id from daily_digests where daily_digests.id = daily_digest_items.daily_digest_id)'),
        ]);

        Schema::table('daily_digest_items', function (Blueprint $table): void {
            // Ограничение действует между всеми днями, а не только внутри одной подборки.
            $table->unique(['user_id', 'vacancy_id']);
        });
    }

    public function down(): void
    {
        Schema::table('daily_digest_items', function (Blueprint $table): void {
            $table->dropUnique(['user_id', 'vacancy_id']);
            $table->dropForeign(['user_id']);
            $table->dropColumn(['user_id', 'telegram_chat_id', 'message_text']);
        });
    }
};
