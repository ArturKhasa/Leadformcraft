<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('max_bots', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('max_user_id')->unique();
            $table->string('username')->unique();
            $table->string('name');
            $table->text('token');
            $table->foreignUuid('default_form_id')->nullable()->constrained('forms')->nullOnDelete();
            $table->timestamps();

            $table->index('user_id');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->foreignUuid('max_bot_id')->nullable()->constrained('max_bots')->nullOnDelete();
            $table->unsignedBigInteger('max_user_id')->nullable();
            $table->bigInteger('max_chat_id')->nullable();
            $table->string('max_name')->nullable();
            $table->string('max_username')->nullable();

            $table->index(['form_id', 'max_user_id']);
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropIndex(['form_id', 'max_user_id']);
            $table->dropConstrainedForeignId('max_bot_id');
            $table->dropColumn(['max_user_id', 'max_chat_id', 'max_name', 'max_username']);
        });

        Schema::dropIfExists('max_bots');
    }
};
