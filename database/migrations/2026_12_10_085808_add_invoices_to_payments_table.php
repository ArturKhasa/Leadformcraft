<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            // Оплата по счёту: сквозной номер счёта и реквизиты покупателя на момент выставления.
            $table->unsignedInteger('invoice_number')->nullable()->unique();
            $table->json('buyer')->nullable();
        });

        Schema::table('workspaces', function (Blueprint $table) {
            // Реквизиты плательщика из последнего счёта — подставляются в следующий.
            $table->json('billing_details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropColumn('billing_details');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['invoice_number']);
            $table->dropColumn(['invoice_number', 'buyer']);
        });
    }
};
