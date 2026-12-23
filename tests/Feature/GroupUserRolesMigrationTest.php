<?php

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\MapPoint;
use App\Models\User;
use App\Services\SessionService;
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

test('a migrated member neither maintains the map nor sees contact data', function (): void {
    $migration = require database_path('migrations/2026_12_23_100000_create_group_user_roles_table.php');
    $group = Group::factory()->create();
    $member = User::factory()->withRole(GroupRole::ADVISOR, $group)->create(['is_admin' => false]);
    $mapPoint = MapPoint::factory()->create(['group_id' => $group->id, 'published' => true, 'contact_email' => 'kontakt@example.org']);

    $migration->down();
    $migration->up();

    $this->actingAs($member);
    app(SessionService::class)->actAsGroup($group);

    $this->get(route('advices'))->assertOk();

    foreach ([route('mappoints.index'), route('mappoints.edit', $mapPoint), route('map-points-map'), route('mappoints.export'), route('mappoint-categories.index'), route('map-embeds.index')] as $url) {
        $this->get($url)->assertForbidden()->assertDontSee('kontakt@example.org');
    }

    $this->delete(route('mappoints.destroy', $mapPoint))->assertForbidden();
    expect($mapPoint->fresh())->not->toBeNull();
});
