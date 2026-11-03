<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class () extends Migration {
    /** Перевести существующих пользователей и их сессии на UUID без удаления данных. */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->uuid('id')->autoIncrement(false)->change();
        });
        Schema::table('sessions', function (Blueprint $table): void {
            $table->foreignUuid('user_id')->nullable()->change();
        });

        foreach (DB::table('users')->select('id')->get() as $user) {
            $uuid = (string) Str::uuid7();
            DB::table('users')->where('id', $user->id)->update(['id' => $uuid]);
            DB::table('sessions')->where('user_id', $user->id)->update(['user_id' => $uuid]);
        }
    }

    /** Вернуть числовые ключи, сохранив привязку сессий к пользователям. */
    public function down(): void
    {
        foreach (DB::table('users')->select('id')->orderBy('id')->get() as $index => $user) {
            $id = $index + 1;
            DB::table('users')->where('id', $user->id)->update(['id' => (string) $id]);
            DB::table('sessions')->where('user_id', $user->id)->update(['user_id' => (string) $id]);
        }

        Schema::table('sessions', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->change();
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->bigIncrements('id')->change();
        });
    }
};
