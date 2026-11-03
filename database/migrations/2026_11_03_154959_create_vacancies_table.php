<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /** Создать общую таблицу вакансий и ограничения дедупликации. */
    public function up(): void
    {
        Schema::create('vacancies', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('source', 60)->comment('Источник вакансии.');
            $table->string('external_id')->comment('ID вакансии в источнике.');
            $table->string('company');
            $table->string('title');
            $table->text('description');
            $table->text('requirements')->nullable();
            $table->json('salary')->nullable()->comment('Вилка, валюта, период и gross/net; null означает неизвестно.');
            $table->string('location')->nullable();
            $table->enum('remote_type', ['remote', 'hybrid', 'office', 'unknown'])->default('unknown');
            $table->string('english_level', 32)->nullable();
            $table->text('geographic_restrictions')->nullable();
            $table->string('url', 2048)->unique();
            $table->json('application_methods')->nullable()->comment('Каналы отклика и опубликованные контакты с URL источника.');
            $table->timestamp('published_at')->nullable();
            $table->timestamp('discovered_at')->useCurrent()->index();
            $table->timestamps();

            // Защищаемся от повторного импорта как по ID источника, так и по точному URL.
            $table->unique(['source', 'external_id']);
        });
    }

    /** Отменить изменения этой миграции. */
    public function down(): void
    {
        Schema::dropIfExists('vacancies');
    }
};
