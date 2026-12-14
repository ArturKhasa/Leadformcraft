<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Шаги пользователя на пути к первой заявке и оплате: по ним видно, где люди останавливаются.
        Schema::create('product_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignUuid('form_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name', 32);
            $table->timestamp('created_at');

            $table->index(['user_id', 'name']);
            $table->index(['name', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_events');
    }
};
