<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('max_bots', function (Blueprint $table) {
            // Общий бот сервиса: в нём открываются формы любого пространства
            $table->boolean('is_shared')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('max_bots', function (Blueprint $table) {
            $table->dropColumn('is_shared');
        });
    }
};
