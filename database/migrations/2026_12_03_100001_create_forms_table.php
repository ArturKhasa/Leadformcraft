<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('forms', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('status');
            $table->string('company_title')->nullable();
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->foreignUuid('avatar_image_id')->nullable()->constrained('images')->nullOnDelete();
            $table->boolean('cover_enabled')->default(true);
            $table->foreignUuid('cover_image_id')->nullable()->constrained('images')->nullOnDelete();
            $table->string('theme');
            $table->string('button_text');
            $table->string('success_title');
            $table->text('success_message')->nullable();
            $table->string('success_url', 2048)->nullable();
            $table->boolean('submit_once')->default(false);
            $table->boolean('privacy_enabled')->default(true);
            $table->string('privacy_url', 2048)->nullable();
            $table->string('webhook_url', 2048)->nullable();
            $table->string('webhook_secret');
            $table->boolean('webhook_on_completed')->default(true);
            $table->boolean('webhook_on_missed')->default(true);
            $table->timestamps();

            $table->index(['user_id', 'status', 'created_at']);
        });

        Schema::create('form_blocks', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('form_id')->constrained()->cascadeOnDelete();
            $table->string('type');
            $table->unsignedInteger('position');
            $table->json('data');
            $table->timestamps();

            $table->index(['form_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_blocks');
        Schema::dropIfExists('forms');
    }
};
