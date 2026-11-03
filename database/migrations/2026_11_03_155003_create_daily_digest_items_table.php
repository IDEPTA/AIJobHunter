<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /** Создать вакансии подборок с отдельным состоянием доставки. */
    public function up(): void
    {
        Schema::create('daily_digest_items', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('daily_digest_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('vacancy_id')->constrained()->restrictOnDelete();
            $table->enum('status', ['pending', 'sending', 'sent', 'failed', 'unknown'])->default('pending');
            $table->string('telegram_message_id')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            // При частичной доставке уже отправленные элементы не нужно отправлять заново.
            $table->unique(['daily_digest_id', 'vacancy_id']);
            $table->index(['daily_digest_id', 'status']);
        });
    }

    /** Отменить изменения этой миграции. */
    public function down(): void
    {
        Schema::dropIfExists('daily_digest_items');
    }
};
