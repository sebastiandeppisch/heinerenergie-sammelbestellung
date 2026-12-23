<?php

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->group = Group::factory()->create();
    $this->admin = User::factory()->create(['is_admin' => true]);
    $this->group->addMember($this->admin, GroupRole::ADMIN);
});

test('system admin can change password of other users', function (): void {
    $this->withoutExceptionHandling();
    $this->actingAs($this->admin)
        ->post('/actAsSystemAdmin');

    $this->put(route('users.changePassword', $this->user), ['password' => 'new-password'])
        ->assertSessionHasNoErrors();

    $user = $this->user->fresh();

    $this->assertTrue(Hash::check('new-password', $user->password));
});

test('group admins can not change password of other users', function (): void {
    $this->actingAs($this->admin)
        ->post("/actAsGroup/{$this->group->uuid}", ['asAdmin' => true]);

    $this->put(route('users.changePassword', $this->user), ['password' => 'new-password'])
        ->assertStatus(403);
});
