<?php

declare(strict_types=1);

namespace Tests\Feature\ConsultingArea;

use App\Enums\GroupRole;
use App\Models\Group;
use App\Models\User;
use App\Services\SessionService;
use App\ValueObjects\Coordinate;
use App\ValueObjects\Polygon;
use Config;
use Illuminate\Foundation\Testing\RefreshDatabase;

use function Pest\Laravel\actingAs;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->group = Group::factory()->create();
    $this->admin = User::factory()->create();
    $this->group->addMember($this->admin, GroupRole::ADMIN);

    app(SessionService::class)->actWithoutSelectingGroup();
    Config::set('app.group_context', 'global');
});

test('unauthorized users cannot update consulting area', function (): void {
    $user = User::factory()->create();
    $group = Group::factory()->create();

    actingAs($user)
        ->post(route('groups.consulting-area.update', $group), [
            'polygon' => [[49.8807, 8.6572], [49.8787, 8.6661]],
        ])
        ->assertForbidden();

    expect($group->fresh()->consulting_area)->toBeNull();
});

test('group admin can update consulting area', function (): void {
    $coordinates = [
        ['lat' => 49.8807, 'lng' => 8.6572],
        ['lat' => 49.8787, 'lng' => 8.6661],
        ['lat' => 49.8746, 'lng' => 8.6630],
        ['lat' => 49.8731, 'lng' => 8.6578],
        ['lat' => 49.8754, 'lng' => 8.6525],
        ['lat' => 49.8782, 'lng' => 8.6497],
        ['lat' => 49.8803, 'lng' => 8.6509],
    ];

    actingAs($this->admin)
        ->post(route('groups.consulting-area.update', $this->group), [
            'polygon' => [
                'coordinates' => $coordinates,
            ],
        ])
        ->assertRedirect()
        ->assertSessionHas('success', 'Beratungsgebiet wurde erfolgreich gespeichert.');

    $polygon = Group::query()->where('id', $this->group->id)->firstOrFail()->consulting_area;

    expect($polygon)->toBeInstanceOf(Polygon::class);

    expect(collect($polygon?->getCoordinates() ?? [])->map(fn (Coordinate $coordinate): array => [
        'lat' => $coordinate->lat,
        'lng' => $coordinate->lng,
    ]))->toMatchArray($coordinates);
});

test('it validates polygon format', function (): void {
    // Test invalid coordinate format
    actingAs($this->admin)
        ->post(route('groups.consulting-area.update', $this->group), [
            'polygon' => [[1]], // Invalid coordinate pair
        ])
        ->assertSessionHasErrors('polygon.coordinates');

    // Test invalid coordinate values
    actingAs($this->admin)
        ->post(route('groups.consulting-area.update', $this->group), [
            'polygon' => ['coordinates' => [
                'lat' => 181,
                'long' => 200,
            ],
            ]], // Invalid lat/long values
        )
        ->assertSessionHasErrors('polygon.coordinates.*');
});

test('the postal codes an area was built from are stored with it', function (): void {
    actingAs($this->admin)
        ->post(route('groups.consulting-area.update', $this->group), [
            'polygon' => ['coordinates' => [
                ['lat' => 49.8807, 'lng' => 8.6572],
                ['lat' => 49.8787, 'lng' => 8.6661],
                ['lat' => 49.8746, 'lng' => 8.6630],
            ]],
            'postal_codes' => ['64283', '64285'],
        ])
        ->assertRedirect();

    expect($this->group->fresh()->consulting_area_postal_codes)->toBe(['64283', '64285']);
});

test('an area saved without postal codes stores none', function (): void {
    $this->group->consulting_area_postal_codes = ['64283'];
    $this->group->save();

    actingAs($this->admin)
        ->post(route('groups.consulting-area.update', $this->group), [
            'polygon' => ['coordinates' => [
                ['lat' => 49.8807, 'lng' => 8.6572],
                ['lat' => 49.8787, 'lng' => 8.6661],
                ['lat' => 49.8746, 'lng' => 8.6630],
            ]],
            'postal_codes' => [],
        ])
        ->assertRedirect();

    expect($this->group->fresh()->consulting_area_postal_codes)->toBeNull();
});

test('it validates the postal codes stored with the area', function (): void {
    actingAs($this->admin)
        ->post(route('groups.consulting-area.update', $this->group), [
            'polygon' => ['coordinates' => [['lat' => 49.8807, 'lng' => 8.6572]]],
            'postal_codes' => ['Darmstadt'],
        ])
        ->assertSessionHasErrors('postal_codes.0');
});

test('deleting the consulting area also removes its postal codes', function (): void {
    $this->group->consulting_area = new Polygon([
        ['lat' => 49.8807, 'lng' => 8.6572],
        ['lat' => 49.8787, 'lng' => 8.6661],
    ]);
    $this->group->consulting_area_postal_codes = ['64283'];
    $this->group->save();

    actingAs($this->admin)
        ->delete(route('groups.consulting-area.delete', $this->group))
        ->assertRedirect();

    expect($this->group->fresh()->consulting_area_postal_codes)->toBeNull();
});

test('consulting area can be cleared', function (): void {
    // First set a polygon
    $this->group->consulting_area = new Polygon([
        ['lat' => 49.8807, 'lng' => 8.6572],
        ['lat' => 49.8787, 'lng' => 8.6661],
    ]);
    $this->group->save();

    actingAs($this->admin)
        ->delete(route('groups.consulting-area.delete', $this->group))
        ->assertRedirect();

    $this->group->refresh();
    expect($this->group->consulting_area)->toBeNull();
});
