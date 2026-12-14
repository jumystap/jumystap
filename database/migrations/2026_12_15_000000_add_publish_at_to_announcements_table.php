<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Отложенная публикация: модератор принял вакансию, но она выходит в назначенное время
     * (по умолчанию в 9 утра). До тех пор статус остаётся «На модерации».
     */
    public function up(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->timestamp('publish_at')->nullable()->after('published_at');
            $table->index(['status', 'publish_at']);
        });
    }

    public function down(): void
    {
        Schema::table('announcements', function (Blueprint $table) {
            $table->dropIndex(['status', 'publish_at']);
            $table->dropColumn('publish_at');
        });
    }
};
