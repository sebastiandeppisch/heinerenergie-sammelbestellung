<?php

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\MapEmbed;
use App\Models\MapPoint;
use App\Models\MapPointCategory;
use App\Models\User;
use App\Services\SessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->group = Group::factory()->create(['name' => 'Test Initiative']);
    $this->group->addMember($this->user, GroupRole::ADMIN);
    app(SessionService::class)->actAsGroup($this->group, true);
    $this->actingAs($this->user);
});

test('the create form preview map renders without javascript errors', function (): void {
    $category = MapPointCategory::factory()->for($this->group)->withoutImage()->create(['name' => 'Ladesäulen']);
    MapPoint::factory()->for($this->group)->create(['published' => true, 'category_id' => $category->id]);

    visit(route('map-embeds.create'))
        ->assertNoJavaScriptErrors()
        ->assertSee('Vorschau')
        ->click('Ladesäulen')
        ->assertNoJavaScriptErrors();
});

test('the edit form preview map renders without javascript errors', function (): void {
    $category = MapPointCategory::factory()->for($this->group)->withoutImage()->create(['name' => 'Ladesäulen']);
    MapPoint::factory()->for($this->group)->create(['published' => true, 'category_id' => $category->id]);

    $mapEmbed = MapEmbed::factory()->for($this->group)->create();
    $mapEmbed->mapPointCategories()->sync([$category->id]);

    visit(route('map-embeds.edit', $mapEmbed))
        ->assertNoJavaScriptErrors()
        ->assertSee('Vorschau')
        ->click('Ladesäulen')
        ->assertNoJavaScriptErrors();
});
