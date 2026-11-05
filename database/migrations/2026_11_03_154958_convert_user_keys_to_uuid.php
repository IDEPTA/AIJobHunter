<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /** Перевести существующих пользователей и их сессии на UUID без удаления данных. */
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->convertPostgresKeysToText();
        } else {
            Schema::table('users', function (Blueprint $table): void {
                $table->uuid('id')->autoIncrement(false)->change();
            });
            Schema::table('sessions', function (Blueprint $table): void {
                $table->foreignUuid('user_id')->nullable()->change();
            });
        }

        foreach (DB::table('users')->select('id')->get() as $user) {
            $uuid = (string) Str::uuid7();
            DB::table('users')->where('id', $user->id)->update(['id' => $uuid]);
            DB::table('sessions')->where('user_id', $user->id)->update(['user_id' => $uuid]);
        }

        if (DB::getDriverName() === 'pgsql') {
            Schema::table('users', function (Blueprint $table): void {
                $table->uuid('id')->using('id::uuid')->change();
            });
            Schema::table('sessions', function (Blueprint $table): void {
                $table->foreignUuid('user_id')->nullable()->using('user_id::uuid')->change();
            });
        }
    }

    /** Вернуть числовые ключи, сохранив привязку сессий к пользователям. */
    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            $this->convertPostgresKeysToText();
        }

        foreach (DB::table('users')->select('id')->orderBy('id')->get() as $index => $user) {
            $id = $index + 1;
            DB::table('users')->where('id', $user->id)->update(['id' => (string) $id]);
            DB::table('sessions')->where('user_id', $user->id)->update(['user_id' => (string) $id]);
        }

        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE sessions ALTER COLUMN user_id TYPE bigint USING user_id::bigint');
            DB::statement('ALTER TABLE users ALTER COLUMN id TYPE bigint USING id::bigint');
            DB::statement('CREATE SEQUENCE IF NOT EXISTS users_id_seq OWNED BY users.id');
            DB::statement("ALTER TABLE users ALTER COLUMN id SET DEFAULT nextval('users_id_seq'::regclass)");
            DB::statement("SELECT setval('users_id_seq', COALESCE((SELECT MAX(id) FROM users), 0) + 1, false)");

            return;
        }

        Schema::table('sessions', function (Blueprint $table): void {
            $table->foreignId('user_id')->nullable()->change();
        });
        Schema::table('users', function (Blueprint $table): void {
            $table->bigIncrements('id')->change();
        });
    }

    /** Allow numeric keys and UUIDs during conversion without dropping rows or indexes. */
    private function convertPostgresKeysToText(): void
    {
        DB::statement('ALTER TABLE users ALTER COLUMN id DROP IDENTITY IF EXISTS');
        DB::statement('ALTER TABLE users ALTER COLUMN id DROP DEFAULT');
        DB::statement('ALTER TABLE users ALTER COLUMN id TYPE text USING id::text');
        DB::statement('ALTER TABLE sessions ALTER COLUMN user_id TYPE text USING user_id::text');
    }
};
