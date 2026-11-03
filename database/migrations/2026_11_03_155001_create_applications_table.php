<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /** Создать историю откликов с защитой от повторной отправки. */
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('vacancy_id')->constrained()->restrictOnDelete();
            $table->enum('status', ['pending', 'processing', 'sent', 'failed', 'requires_action'])->default('pending');
            $table->string('channel', 60)->nullable();
            $table->text('cover_letter')->nullable();
            $table->string('external_reference')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('submission_started_at')->nullable()->comment('Отправка началась; неопределённый результат требует проверки.');
            $table->timestamp('applied_at')->nullable()->comment('Заполняется после подтверждения внешней отправки.');
            $table->timestamps();

            // Разные пользователи могут откликнуться на одну вакансию, каждый — только один раз.
            $table->unique(['user_id', 'vacancy_id']);
            $table->index(['user_id', 'status']);
        });
    }

    /** Отменить изменения этой миграции. */
    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
