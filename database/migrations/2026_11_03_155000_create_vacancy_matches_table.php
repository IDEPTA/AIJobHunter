<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /** Создать персональные результаты анализа вакансий. */
    public function up(): void
    {
        Schema::create('vacancy_matches', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('vacancy_id')->constrained()->cascadeOnDelete();
            $table->unsignedTinyInteger('score')->comment('Эвристическая оценка от 0 до 100, не вероятность трудоустройства.');
            $table->text('reason');
            $table->enum('eligibility', ['eligible', 'ineligible', 'unknown'])->default('unknown');
            $table->json('critical_mismatches')->default('[]');
            $table->timestamp('analyzed_at')->useCurrent();
            $table->timestamps();

            // Новая оценка обновляет существующую пару, а не создаёт дубликат.
            $table->unique(['user_id', 'vacancy_id']);
            $table->index(['user_id', 'eligibility', 'score']);
        });
    }

    /** Отменить изменения этой миграции. */
    public function down(): void
    {
        Schema::dropIfExists('vacancy_matches');
    }
};
