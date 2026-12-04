<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Оплаченный тариф пространства; строки нет или срок вышел — действует бесплатный.
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->unique()->constrained()->cascadeOnDelete();
            $table->string('plan_code');
            $table->timestamp('starts_at');
            $table->timestamp('expires_at');
            $table->timestamps();
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('plan_code');
            $table->unsignedSmallInteger('period_days');
            $table->unsignedInteger('amount');
            $table->string('status');
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();

            $table->index(['workspace_id', 'created_at']);
            $table->index(['status', 'created_at']);
        });

        // Заявка сверх лимита тарифа сохраняется, но скрыта и не уходит в CRM, пока тариф не повысят.
        Schema::table('leads', function (Blueprint $table) {
            $table->timestamp('locked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn('locked_at');
        });

        Schema::dropIfExists('payments');
        Schema::dropIfExists('subscriptions');
    }
};
