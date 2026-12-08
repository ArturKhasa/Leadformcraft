<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // По ним Яндекс Метрика связывает регистрацию и оплату с визитом: ClientID посетителя и id клика в Директе.
            $table->string('ym_client_id', 32)->nullable();
            $table->string('yclid', 32)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['ym_client_id', 'yclid']);
        });
    }
};
