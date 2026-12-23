<?php

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\User;
use App\Services\SessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->admin()->create(['first_name' => 'Admin', 'last_name' => 'User']);
    $this->group = Group::factory()->create(['name' => 'Test Initiative']);
    $this->group->addMember($this->user, GroupRole::ADMIN);

    $this->member = User::factory()->create(['first_name' => 'John', 'last_name' => 'Doe', 'is_active' => true]);
    $this->group->addMember($this->member, GroupRole::ADVISOR);

    app(SessionService::class)->actAsGroup($this->group, true);
    $this->actingAs($this->user);
});

test('group users table renders columns and cell formatting', function (): void {
    visit(route('groups.show', $this->group).'#tab=1')
        ->assertNoSmoke()
        ->assertSee('Vorname')
        ->assertSee('Nachname')
        ->assertSee('Admin')
        ->assertSee('Bearbeiten')
        // first/last name split into separate columns
        ->assertSee('John')
        ->assertSee('Doe')
        ->assertSee('Rollen')
        ->assertSee('Beratung')
        ->assertNoJavaScriptErrors();
});

test('choosing admin in the dialog locks the other roles as checked', function (): void {
    visit(route('groups.show', $this->group).'#tab=1')
        ->assertNoSmoke()
        ->click('[data-test="edit-user-'.$this->member->uuid.'"]')
        ->assertSee('Berater:in bearbeiten')
        ->assertAttribute('#role-advisor', 'aria-checked', 'true')
        ->assertAttribute('#role-mapper', 'aria-checked', 'false')
        ->click('#role-admin')
        ->assertAttribute('#role-mapper', 'aria-checked', 'true')
        ->assertDisabled('#role-mapper')
        ->assertDisabled('#role-advisor')
        ->click('[data-test="save-edit"]')
        // The dialog is only closed in the Inertia onFinish callback, so this
        // is what tells us the request has actually been handled.
        ->assertDontSee('Berater:in bearbeiten')
        ->assertNoJavaScriptErrors();

    expect($this->group->fresh()->admins()->where('users.id', $this->member->id)->exists())
        ->toBeTrue();
});

test('removing a user asks for confirmation and detaches', function (): void {
    visit(route('groups.show', $this->group).'#tab=1')
        ->assertNoSmoke()
        ->click('[data-test="remove-user-'.$this->member->uuid.'"]')
        ->assertSee('Berater:in entfernen?')
        ->click('[data-test="confirm-remove"]')
        ->assertDontSee('Berater:in entfernen?')
        ->assertDontSee('John')
        ->assertNoJavaScriptErrors();

    expect($this->group->fresh()->users()->where('users.id', $this->member->id)->exists())
        ->toBeFalse();
});

test('adding a user via the dialog attaches them to the group', function (): void {
    $candidate = User::factory()->create(['first_name' => 'Jane', 'last_name' => 'Smith', 'is_active' => true]);

    visit(route('groups.show', $this->group).'#tab=1')
        ->assertNoSmoke()
        ->click('[data-test="add-user"]')
        ->assertSee('Person auswählen')
        ->click('Person auswählen...')
        ->click('Jane Smith')
        ->click('[data-test="confirm-add"]')
        ->assertDontSee('Person auswählen')
        ->assertSee('Smith')
        ->assertNoJavaScriptErrors();

    expect($this->group->fresh()->users()->where('users.id', $candidate->id)->exists())
        ->toBeTrue();
});
