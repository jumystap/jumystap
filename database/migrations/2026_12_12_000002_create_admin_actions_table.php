<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Журнал действий в админке: входы, все изменения и просмотр чувствительных страниц
     * (коды подтверждения, выгрузки). Пароли и токены в input не пишутся.
     */
    public function up(): void
    {
        Schema::create('admin_actions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 128);
            $table->string('method', 8);
            $table->string('path');
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->json('input')->nullable();
            $table->unsignedSmallInteger('status')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->index(['user_id', 'created_at']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_actions');
    }
};
