<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * IP, с которого зарегистрирован аккаунт: по нему бот ловит массовые регистрации.
     * Колонка `ip` у users — это «ИП» (индивидуальный предприниматель), не адрес.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('registration_ip', 45)->nullable();
            $table->index(['registration_ip', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['registration_ip', 'created_at']);
            $table->dropColumn('registration_ip');
        });
    }
};
