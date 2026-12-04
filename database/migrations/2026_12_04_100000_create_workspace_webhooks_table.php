<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Сохранённые интеграции пространства: админ заводит адрес один раз, участники выбирают его в своих формах.
        Schema::create('workspace_webhooks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('url', 2048);
            $table->string('secret');
            $table->timestamps();

            $table->index('workspace_id');
        });

        Schema::table('forms', function (Blueprint $table) {
            $table->foreignUuid('workspace_webhook_id')->nullable()->constrained()->nullOnDelete();
        });

        Schema::table('webhook_deliveries', function (Blueprint $table) {
            // Через какую интеграцию ушла отправка: её секретом подписывается запрос
            $table->foreignUuid('workspace_webhook_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('webhook_deliveries', function (Blueprint $table) {
            $table->dropConstrainedForeignId('workspace_webhook_id');
        });

        Schema::table('forms', function (Blueprint $table) {
            $table->dropConstrainedForeignId('workspace_webhook_id');
        });

        Schema::dropIfExists('workspace_webhooks');
    }
};
