<?php

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\User;
use App\Services\SessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->admin()->create();
    $this->group = Group::factory()->create(['name' => 'Test Initiative']);
    $this->group->addMember($this->user, GroupRole::ADMIN);
    app(SessionService::class)->actAsGroup($this->group, true);
    $this->actingAs($this->user);
});

test('dashboard editor renders without errors', function (): void {
    visit(route('dashboard'))
        ->assertNoSmoke()
        ->assertNoJavaScriptErrors();
});

test('admin can open and use the dashboard rich text editor', function (): void {
    visit(route('dashboard'))
        ->assertNoSmoke()
        ->assertNoJavaScriptErrors()
        ->click('[data-test="edit-dashboard-text"]')
        ->waitForText('Abbrechen')
        ->assertSee('Abbrechen')
        ->assertSee('Speichern');
});

test('admin can edit and save dashboard info', function (): void {
    visit(route('dashboard'))
        ->assertNoSmoke()
        ->click('[data-test="edit-dashboard-text"]')
        ->waitForText('Abbrechen')
        ->click('.ProseMirror')
        ->type('.ProseMirror', 'Willkommen beim Dashboard')
        ->click('Speichern')
        // Edit mode is only left after the request succeeded; asserting on the
        // text alone would pass while it is still sitting in the open editor.
        ->assertDontSee('Abbrechen')
        ->assertSee('Willkommen beim Dashboard')
        ->assertNoJavaScriptErrors();

    expect($this->group->fresh()->dashboard_info)->toContain('Willkommen beim Dashboard');
});

test('group email template editor renders without errors', function (): void {
    visit(route('groups.show', $this->group))
        ->assertNoSmoke()
        ->assertNoJavaScriptErrors();
});

test('group admin can open email tab and see rich text editor', function (): void {
    visit(route('groups.show', $this->group))
        ->assertNoSmoke()
        ->click('E-Mail')
        ->waitForText('E-Mail-Vorlage')
        ->assertSee('E-Mail-Vorlage für neue Beratungen')
        ->assertNoJavaScriptErrors();
});

test('group admin can save email template', function (): void {
    visit(route('groups.show', $this->group))
        ->assertNoSmoke()
        ->click('E-Mail')
        ->waitForText('E-Mail-Vorlage')
        ->click('.ProseMirror')
        ->type('.ProseMirror', 'Neue Beratung wurde erstellt')
        ->waitForText('Speichern')
        ->click('Speichern')
        // The button label is dropped once the form is no longer dirty, i.e.
        // once the save request has come back successfully.
        ->assertDontSee('Speichern')
        ->assertNoJavaScriptErrors();

    expect($this->group->fresh()->new_advice_mail)->toContain('Neue Beratung wurde erstellt');
});
