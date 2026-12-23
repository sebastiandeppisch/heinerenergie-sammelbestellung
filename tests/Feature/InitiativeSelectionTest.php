<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->group = Group::factory()->create();
});

test('user with no group does not get into the internal area', function (): void {
    actingAs($this->user)
        ->get('/backend')
        ->assertForbidden();
});

test('user with single group gets it auto-selected', function (): void {
    // Add user to single group
    $this->group->addMember($this->user, GroupRole::ADVISOR);

    $response = actingAs($this->user)
        ->get('/backend');

    // Should redirect to dashboard with group selected
    $response->assertRedirect('/dashboard');
    expect(session('actAsGroupId'))->toBe($this->group->id);
});

test('user with multiple groups is redirected to selection', function (): void {
    // Create and attach multiple groups
    $this->group->addMember($this->user, GroupRole::ADVISOR);
    $secondGroup = Group::factory()->create();
    $secondGroup->addMember($this->user, GroupRole::ADVISOR);

    actingAs($this->user)
        ->get('/backend')
        ->assertRedirect('/initiatives/select');
});

test('user with already selected group is redirected to dashboard', function (): void {
    $this->group->addMember($this->user, GroupRole::ADVISOR);

    // First set the group
    actingAs($this->user)
        ->post("/actAsGroup/{$this->group->uuid}");

    // Then access backend
    $response = actingAs($this->user)
        ->get('/backend');

    $response->assertRedirect('/dashboard');
});
