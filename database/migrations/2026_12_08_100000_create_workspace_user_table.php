<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Пользователь может состоять в нескольких пространствах: роль переезжает из users в членство,
     * а users.workspace_id теперь означает пространство, в котором он работает сейчас.
     */
    public function up(): void
    {
        Schema::create('workspace_user', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('member');
            $table->timestamps();
            $table->unique(['workspace_id', 'user_id']);
            $table->index('user_id');
        });

        // Владелец — тот, кто создал пространство: по нему считается, какое пространство бесплатное.
        Schema::table('workspaces', function (Blueprint $table) {
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
        });

        DB::table('users')->whereNotNull('workspace_id')->orderBy('id')->each(function (object $user): void {
            DB::table('workspace_user')->insert([
                'workspace_id' => $user->workspace_id,
                'user_id' => $user->id,
                'role' => $user->role,
                'created_at' => $user->created_at,
                'updated_at' => $user->created_at,
            ]);
        });

        // У существующих пространств владельцем становится самый ранний админ.
        DB::table('workspace_user')->where('role', 'admin')->orderBy('user_id')->each(function (object $membership): void {
            DB::table('workspaces')->where('id', $membership->workspace_id)->whereNull('owner_id')->update(['owner_id' => $membership->user_id]);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('role');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('member');
        });

        DB::table('workspace_user')->orderBy('id')->each(function (object $membership): void {
            DB::table('users')->where('id', $membership->user_id)->where('workspace_id', $membership->workspace_id)->update(['role' => $membership->role]);
        });

        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropConstrainedForeignId('owner_id');
        });

        Schema::dropIfExists('workspace_user');
    }
};
