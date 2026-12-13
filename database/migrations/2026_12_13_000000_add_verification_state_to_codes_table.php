<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Код подтверждения больше не удаляется сразу после проверки: регистрация и смена пароля
     * на сервере требуют код, подтверждённый недавно (verified_at), и гасят его. attempts —
     * неверные попытки, чтобы шестизначный код нельзя было перебрать.
     */
    public function up(): void
    {
        Schema::table('codes', function (Blueprint $table) {
            $table->unsignedTinyInteger('attempts')->default(0)->after('type');
            $table->timestamp('verified_at')->nullable()->after('attempts');
        });
    }

    public function down(): void
    {
        Schema::table('codes', function (Blueprint $table) {
            $table->dropColumn(['attempts', 'verified_at']);
        });
    }
};
