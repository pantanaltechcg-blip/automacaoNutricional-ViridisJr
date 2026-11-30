<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->text('role')->default('MEMBER');
            $table->boolean('is_active')->default(true);
            $table->foreignId('invited_by_user_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();
            $table->timestamp('last_login_at')->nullable();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE users
            ADD CONSTRAINT users_role_check
            CHECK (role IN ('ADMIN', 'MEMBER'))
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_role_check');

        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['invited_by_user_id']);
            $table->dropColumn([
                'role',
                'is_active',
                'invited_by_user_id',
                'last_login_at',
            ]);
        });
    }
};
