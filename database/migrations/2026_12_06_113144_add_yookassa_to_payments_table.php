<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // Id платежа в ЮKassa и ссылка на оплату; ссылка есть, пока платёж в ЮKassa не завершён.
            $table->string('provider_payment_id')->nullable()->unique();
            $table->text('confirmation_url')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['provider_payment_id']);
            $table->dropColumn(['provider_payment_id', 'confirmation_url']);
        });
    }
};
