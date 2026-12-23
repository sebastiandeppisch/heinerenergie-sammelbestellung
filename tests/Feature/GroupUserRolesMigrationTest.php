<?php

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

test('the migration turns admins into admins and members into advisors and can be rolled back', function (): void {
    $migration = require database_path('migrations/2026_12_23_100000_create_group_user_roles_table.php');
    $group = Group::factory()->create();
    [$admin, $member] = User::factory()->count(2)->create()->all();
    $group->addMember($admin, GroupRole::ADMIN);
    $group->addMember($member, GroupRole::ADVISOR, GroupRole::MAPPER);

    $migration->down();

    expect(Schema::hasTable('group_user_roles'))->toBeFalse()
        ->and(DB::table('group_user')->orderBy('user_id')->pluck('is_admin', 'user_id')->map(fn (mixed $isAdmin): bool => (bool) $isAdmin)->all())
        ->toBe([$admin->id => true, $member->id => false]);

    $migration->up();

    expect(Schema::hasColumn('group_user', 'is_admin'))->toBeFalse()
        ->and(DB::table('group_user_roles')->orderBy('user_id')->pluck('role', 'user_id')->all())
        ->toBe([$admin->id => 'admin', $member->id => 'advisor']);
});
