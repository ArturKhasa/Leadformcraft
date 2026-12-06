<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('max_bots', function (Blueprint $table) {
            // В таблице теперь и боты Telegram: id и ник уникальны в пределах своего мессенджера.
            $table->string('platform', 16)->default('max');
            $table->dropUnique(['max_user_id']);
            $table->dropUnique(['username']);
            $table->unique(['platform', 'max_user_id']);
            $table->unique(['platform', 'username']);
        });

        Schema::table('leads', function (Blueprint $table) {
            // Соцсеть, в мини-приложении которой открыта форма: max, telegram, vk, ok.
            // Колонки max_user_id, max_name, max_username хранят профиль человека в этой соцсети.
            $table->string('social_network', 16)->nullable();
        });

        DB::table('leads')->whereNotNull('max_user_id')->update(['social_network' => 'max']);
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn('social_network');
        });

        Schema::table('max_bots', function (Blueprint $table) {
            $table->dropUnique(['platform', 'max_user_id']);
            $table->dropUnique(['platform', 'username']);
            $table->unique('max_user_id');
            $table->unique('username');
            $table->dropColumn('platform');
        });
    }
};
