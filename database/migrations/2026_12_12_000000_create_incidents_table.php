<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Инциденты бота обнаружения ошибок: одна строка на открытую проблему, повторы
     * увеличивают occurrences (склейка по fingerprint), а не плодят уведомления.
     */
    public function up(): void
    {
        Schema::create('incidents', function (Blueprint $table) {
            $table->id();
            $table->string('type', 64);
            $table->string('severity', 16);
            $table->string('status', 16)->default('detected');
            $table->string('fingerprint', 64);
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('section')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('ip', 45)->nullable();
            $table->json('context')->nullable();
            $table->unsignedInteger('occurrences')->default(1);
            // useCurrent: на проде explicit_defaults_for_timestamp=OFF, и вторая NOT NULL timestamp
            // без default получала '0000-00-00' — миграция падала с 1067 Invalid default value.
            $table->timestamp('first_seen_at')->useCurrent();
            $table->timestamp('last_seen_at')->useCurrent();
            $table->timestamp('last_notified_at')->nullable();
            $table->string('status_changed_by')->nullable();
            $table->timestamp('status_changed_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->index(['fingerprint', 'status']);
            $table->index(['status', 'severity']);
            $table->index('first_seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('incidents');
    }
};
