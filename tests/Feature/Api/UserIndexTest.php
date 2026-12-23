<?php

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->admin = User::factory()->create();
    $this->group = Group::factory()->create();
    $this->group->addMember($this->admin, GroupRole::ADMIN);

    Config::set('app.group_context', 'global');
});

test('inactive user does not appear in api/users lookup', function (): void {
    $active = User::factory()->create(['is_active' => true]);
    $inactive = User::factory()->create(['is_active' => false]);
    $this->group->addMember($active, GroupRole::ADVISOR);
    $this->group->addMember($inactive, GroupRole::ADVISOR);

    actingAs($this->admin)
        ->get('/api/users')
        ->assertOk()
        ->assertJsonFragment(['id' => $active->uuid])
        ->assertJsonMissing(['id' => $inactive->uuid]);
});

test('inactive user does not appear in api/users withoutself lookup', function (): void {
    $active = User::factory()->create(['is_active' => true]);
    $inactive = User::factory()->create(['is_active' => false]);
    $this->group->addMember($active, GroupRole::ADVISOR);
    $this->group->addMember($inactive, GroupRole::ADVISOR);

    actingAs($this->admin)
        ->get('/api/users?withoutself=1')
        ->assertOk()
        ->assertJsonFragment(['id' => $active->uuid])
        ->assertJsonMissing(['id' => $inactive->uuid]);
});
