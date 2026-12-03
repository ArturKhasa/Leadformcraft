<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workspaces', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('name');
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignUuid('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->string('role')->default('member');
        });

        // Формы и боты хранят пространство сами: админ выбирает всё пространство одним запросом.
        Schema::table('forms', function (Blueprint $table) {
            $table->foreignUuid('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->index(['workspace_id', 'status', 'created_at']);
        });

        Schema::table('max_bots', function (Blueprint $table) {
            $table->foreignUuid('workspace_id')->nullable()->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('max_bots', function (Blueprint $table) {
            $table->dropConstrainedForeignId('workspace_id');
        });

        Schema::table('forms', function (Blueprint $table) {
            $table->dropIndex(['workspace_id', 'status', 'created_at']);
            $table->dropConstrainedForeignId('workspace_id');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('workspace_id');
            $table->dropColumn('role');
        });

        Schema::dropIfExists('workspaces');
    }
};
