<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leads', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('form_id')->constrained()->cascadeOnDelete();
            $table->string('status');
            $table->string('visitor_id', 64)->nullable();
            $table->string('name')->nullable();
            $table->string('phone')->nullable();
            $table->string('email')->nullable();
            $table->json('answers');
            $table->string('source')->nullable();
            $table->string('utm_source')->nullable();
            $table->string('utm_medium')->nullable();
            $table->string('utm_campaign')->nullable();
            $table->string('utm_content')->nullable();
            $table->string('utm_term')->nullable();
            $table->string('referrer', 2048)->nullable();
            $table->string('page_url', 2048)->nullable();
            $table->string('ip', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->string('platform')->nullable();
            $table->string('os')->nullable();
            $table->string('browser')->nullable();
            $table->string('locale', 35)->nullable();
            $table->string('timezone', 64)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('missed_at')->nullable();
            $table->timestamps();

            $table->index(['form_id', 'status', 'created_at']);
            $table->index(['form_id', 'visitor_id']);
            $table->index(['status', 'updated_at']);
        });

        Schema::create('form_views', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('form_id')->constrained()->cascadeOnDelete();
            $table->string('visitor_id', 64)->nullable();
            $table->timestamp('created_at');

            $table->index(['form_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('form_views');
        Schema::dropIfExists('leads');
    }
};
