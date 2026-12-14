<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Бот, через который сервис принимает обращения в поддержку.
        Schema::create('support_channels', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('max_bot_id')->unique()->constrained('max_bots')->cascadeOnDelete();
            // Секрет, с которым мессенджер присылает сообщения на наш адрес
            $table->string('webhook_secret', 64);
            // Чат операторов: пока он не привязан, канал не принимает обращения
            $table->bigInteger('operator_chat_id')->nullable();
            // Одноразовый код, которым оператор привязывает чат командой /operators
            $table->string('link_code', 32)->nullable();
            $table->timestamps();
        });

        // Диалог бота с человеком, который написал в поддержку.
        Schema::create('support_chats', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('support_channel_id')->constrained()->cascadeOnDelete();
            $table->bigInteger('chat_id');
            $table->unsignedBigInteger('messenger_user_id');
            $table->string('name');
            $table->string('username')->nullable();
            // Аккаунт сервиса: известен, когда человек пришёл по кнопке «Поддержка» из кабинета
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();

            $table->unique(['support_channel_id', 'messenger_user_id']);
        });

        // Сообщение в чате операторов, ответ на которое уходит человеку.
        Schema::create('support_relays', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('support_chat_id')->constrained()->cascadeOnDelete();
            $table->string('operator_message_id');
            $table->timestamps();

            $table->index('operator_message_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_relays');
        Schema::dropIfExists('support_chats');
        Schema::dropIfExists('support_channels');
    }
};
