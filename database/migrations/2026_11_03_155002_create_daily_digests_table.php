<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /** Создать ежедневные подборки пользователей. */
    public function up(): void
    {
        Schema::create('daily_digests', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->date('digest_date')->comment('Календарная дата по Europe/Moscow.');
            $table->enum('status', ['pending', 'sending', 'sent', 'failed', 'unknown'])->default('pending');
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable()->comment('Вся подборка доставлена.');
            $table->timestamps();

            $table->unique(['user_id', 'digest_date']);
        });
    }

    /** Отменить изменения этой миграции. */
    public function down(): void
    {
        Schema::dropIfExists('daily_digests');
    }
};
