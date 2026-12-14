<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('support_channels', function (Blueprint $table) {
            // Telegram: с какого обновления запрашивать сообщения в следующий раз (getUpdates)
            $table->unsignedBigInteger('update_offset')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('support_channels', function (Blueprint $table) {
            $table->dropColumn('update_offset');
        });
    }
};
