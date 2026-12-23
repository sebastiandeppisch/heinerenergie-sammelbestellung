<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('group_user_roles', function (Blueprint $table): void {
            $table->foreignId('group_id');
            $table->foreignId('user_id');
            $table->string('role', 20);

            $table->primary(['group_id', 'user_id', 'role']);
            $table->index(['user_id', 'role']);
            $table->foreign(['group_id', 'user_id'])->references(['group_id', 'user_id'])->on('group_user')->cascadeOnDelete();
        });

        // Members do not become mappers, because map data was reserved for admins before.
        $this->copyRole(isAdmin: true, role: 'admin');
        $this->copyRole(isAdmin: false, role: 'advisor');

        Schema::table('group_user', function (Blueprint $table): void {
            $table->dropColumn('is_admin');
        });
    }

    public function down(): void
    {
        Schema::table('group_user', function (Blueprint $table): void {
            $table->boolean('is_admin')->default(false);
        });

        DB::table('group_user')
            ->whereExists(fn (Builder $query) => $query->from('group_user_roles')
                ->whereColumn('group_user_roles.group_id', 'group_user.group_id')
                ->whereColumn('group_user_roles.user_id', 'group_user.user_id')
                ->where('role', 'admin'))
            ->update(['is_admin' => true]);

        Schema::dropIfExists('group_user_roles');
    }

    private function copyRole(bool $isAdmin, string $role): void
    {
        DB::table('group_user_roles')->insertUsing(
            ['group_id', 'user_id', 'role'],
            DB::table('group_user')->where('is_admin', $isAdmin)->select('group_id', 'user_id')->selectRaw('? as role', [$role]),
        );
    }
};
