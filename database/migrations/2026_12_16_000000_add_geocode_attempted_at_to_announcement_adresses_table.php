<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Когда app:announcement-addresses:geocode уже пробовал этот адрес. Ненайденные и расплывчатые
     * («адрес при собеседовании») иначе уходили бы в геокодер каждую ночь и съедали дневной лимит.
     */
    public function up(): void
    {
        Schema::table('announcement_adresses', function (Blueprint $table) {
            $table->timestamp('geocode_attempted_at')->nullable()->after('longitude');
        });
    }

    public function down(): void
    {
        Schema::table('announcement_adresses', function (Blueprint $table) {
            $table->dropColumn('geocode_attempted_at');
        });
    }
};
