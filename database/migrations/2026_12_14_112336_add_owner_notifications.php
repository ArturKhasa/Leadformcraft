<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            // Присылать ли автору формы письмо о каждой отправленной заявке.
            $table->boolean('notify_on_lead')->default(true);
        });

        Schema::table('users', function (Blueprint $table) {
            // Когда ушло напоминание «форма без заявок»; null — ещё не отправляли. Письмо уходит один раз.
            $table->timestamp('first_lead_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('forms', function (Blueprint $table) {
            $table->dropColumn('notify_on_lead');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('first_lead_reminded_at');
        });
    }
};
