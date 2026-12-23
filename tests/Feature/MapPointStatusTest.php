<?php

use App\Models\Group;
use App\Models\MapEmbed;
use App\Models\MapPoint;
use App\Models\MapPointCategory;
use App\Models\MapPointStatus;
use App\Models\User;
use App\Services\MapPointEditLinkService;
use App\Services\SessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Config::set('app.group_context', 'group');

    $this->group = Group::factory()->create();
    $this->solar = MapPointCategory::factory()->for($this->group)->create(['name' => 'Solar']);
    $this->balcony = MapPointCategory::factory()->childOf($this->solar)->create(['name' => 'Balkonkraftwerk']);
    $this->garden = MapPointCategory::factory()->for($this->group)->create(['name' => 'Garten']);
    $this->planned = MapPointStatus::factory()->for($this->solar, 'category')->asDefault()->create(['name' => 'Geplant', 'sort_order' => 0]);
    $this->running = MapPointStatus::factory()->for($this->solar, 'category')->create(['name' => 'In Betrieb', 'sort_order' => 1]);
});

function statusGroupAdmin(Group $group): User
{
    $admin = User::factory()->create(['is_admin' => false]);
    $group->users()->attach($admin, ['is_admin' => true]);
    app(SessionService::class)->actAsGroup($group, true);

    return $admin;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function statusPointPayload(Group $group, ?MapPointCategory $category, array $overrides = []): array
{
    return [
        'title' => 'Anlage am Bach',
        'coordinate' => ['lat' => 49.8728, 'lng' => 8.6512],
        'published' => true,
        'group_id' => $group->uuid,
        'category_id' => $category?->uuid,
        ...$overrides,
    ];
}

function statusPoint(MapPointCategory $category, ?MapPointStatus $status = null): MapPoint
{
    return MapPoint::factory()->for($category->group)->create([
        'category_id' => $category->id,
        'published' => true,
        ...($status === null ? [] : ['map_point_status_id' => $status->id]),
    ]);
}

test('a category has the statuses of its nearest ancestor with statuses, own ones replace them', function (): void {
    $storage = MapPointCategory::factory()->childOf($this->balcony)->create();

    expect(MapPointStatus::selectableFor($storage->id)->pluck('name')->all())->toBe(['Geplant', 'In Betrieb'])
        ->and(MapPointCategory::tree()->defaultStatusId($storage->id))->toBe($this->planned->id);

    $ordered = MapPointStatus::factory()->for($this->balcony, 'category')->create(['name' => 'Bestellt']);

    expect(MapPointStatus::selectableFor($storage->id)->pluck('name')->all())->toBe(['Bestellt'])
        ->and(MapPointCategory::tree()->defaultStatusId($storage->id))->toBeNull()
        ->and(MapPointStatus::selectableFor($this->solar->id)->count())->toBe(2)
        ->and(MapPointStatus::selectableFor($this->garden->id)->count())->toBe(0);

    $this->balcony->update(['default_status_id' => $ordered->id]);
    expect(MapPointCategory::tree()->defaultStatusId($storage->id))->toBe($ordered->id);
});

test('a sub category can choose another default among the inherited statuses', function (): void {
    $this->balcony->update(['default_status_id' => $this->running->id]);

    expect(statusPoint($this->balcony)->map_point_status_id)->toBe($this->running->id)
        ->and(statusPoint($this->solar)->map_point_status_id)->toBe($this->planned->id);
});

test('new points get the default status of their category', function (): void {
    expect(statusPoint($this->solar)->map_point_status_id)->toBe($this->planned->id)
        ->and(statusPoint($this->balcony)->map_point_status_id)->toBe($this->planned->id)
        ->and(statusPoint($this->garden)->map_point_status_id)->toBeNull()
        ->and(MapPoint::factory()->create(['category_id' => null])->map_point_status_id)->toBeNull();
});

test('admins choose the status of a point, without a choice it gets the default', function (): void {
    $admin = statusGroupAdmin($this->group);
    $create = fn (array $overrides) => $this->actingAs($admin)
        ->post(route('mappoints.store'), statusPointPayload($this->group, $this->balcony, $overrides))
        ->assertSessionHasNoErrors();

    $create(['title' => 'gewählt', 'status_id' => $this->running->uuid]);
    $create(['title' => 'ohne', 'status_id' => null]);
    $create(['title' => 'Standard']);

    expect(MapPoint::with('status')->get()->mapWithKeys(fn (MapPoint $point): array => [$point->title => $point->status?->name])->all())
        ->toBe(['gewählt' => 'In Betrieb', 'ohne' => null, 'Standard' => 'Geplant']);
});

test('a status that does not fit the category is rejected', function (): void {
    $admin = statusGroupAdmin($this->group);
    $mapPoint = statusPoint($this->solar);
    $message = ['status_id' => 'Dieser Status ist für die gewählte Kategorie nicht verfügbar.'];

    $this->actingAs($admin)
        ->post(route('mappoints.store'), statusPointPayload($this->group, $this->garden, ['status_id' => $this->running->uuid]))
        ->assertSessionHasErrors($message);
    $this->actingAs($admin)
        ->put(route('mappoints.update', $mapPoint), statusPointPayload($this->group, $this->garden, ['status_id' => $this->running->uuid]))
        ->assertSessionHasErrors($message);

    expect(MapPoint::sole()->only(['category_id', 'map_point_status_id']))
        ->toBe(['category_id' => $this->solar->id, 'map_point_status_id' => $this->planned->id]);
});

test('changing the category replaces a status that no longer fits by the default of the new category', function (): void {
    $wild = MapPointStatus::factory()->for($this->garden, 'category')->asDefault()->create(['name' => 'Wild']);
    $admin = statusGroupAdmin($this->group);
    $mapPoint = statusPoint($this->solar, $this->running);
    $moveTo = function (?MapPointCategory $category) use ($admin, $mapPoint): ?int {
        $this->actingAs($admin)->put(route('mappoints.update', $mapPoint), statusPointPayload($this->group, $category))->assertSessionHasNoErrors();

        return $mapPoint->fresh()->map_point_status_id;
    };

    expect($moveTo($this->balcony))->toBe($this->running->id)
        ->and($moveTo($this->garden))->toBe($wild->id)
        ->and($moveTo(null))->toBeNull()
        ->and($moveTo($this->solar))->toBe($this->planned->id);
});

test('moving points into another category at once replaces statuses that do not fit', function (): void {
    $mapPoints = collect([statusPoint($this->solar, $this->running), statusPoint($this->garden)]);
    $move = fn (?MapPointCategory $category) => $this->actingAs(statusGroupAdmin($this->group))
        ->patch(route('mappoints.update-category-of-many'), ['ids' => $mapPoints->pluck('uuid')->all(), 'category_id' => $category?->uuid])
        ->assertSessionHasNoErrors();
    $statusIds = fn (): array => $mapPoints->map(fn (MapPoint $point): ?int => $point->fresh()->map_point_status_id)->all();

    $move($this->balcony);
    expect($statusIds())->toBe([$this->running->id, $this->planned->id]);

    $move($this->garden);
    expect($statusIds())->toBe([null, null]);
});

test('deleting a category gives its points the default of the parent category, unless their status still fits', function (): void {
    $inherited = statusPoint($this->balcony, $this->running);
    $this->balcony->delete();
    expect($inherited->fresh()->only(['category_id', 'map_point_status_id']))
        ->toBe(['category_id' => $this->solar->id, 'map_point_status_id' => $this->running->id]);

    $storage = MapPointCategory::factory()->childOf($this->solar)->create();
    $empty = MapPointStatus::factory()->for($storage, 'category')->asDefault()->create();
    $battery = MapPointCategory::factory()->childOf($storage)->create();
    $own = statusPoint($storage);
    $ofChild = statusPoint($battery);
    expect([$own->map_point_status_id, $ofChild->map_point_status_id])->toBe([$empty->id, $empty->id]);

    $storage->delete();

    expect($own->fresh()->map_point_status_id)->toBe($this->planned->id)
        ->and($ofChild->fresh()->only(['category_id', 'map_point_status_id']))
        ->toBe(['category_id' => $battery->id, 'map_point_status_id' => $this->planned->id])
        ->and(MapPointStatus::find($empty->id))->toBeNull();
});

test('deleting a main category leaves its points without status', function (): void {
    $own = statusPoint($this->solar, $this->running);
    $ofChild = statusPoint($this->balcony, $this->running);

    $this->actingAs(statusGroupAdmin($this->group))->delete(route('mappoint-categories.destroy', $this->solar))->assertSessionHasNoErrors();

    expect($own->fresh()->only(['category_id', 'map_point_status_id']))->toBe(['category_id' => null, 'map_point_status_id' => null])
        ->and($ofChild->fresh()->only(['category_id', 'map_point_status_id']))->toBe(['category_id' => $this->balcony->id, 'map_point_status_id' => null])
        ->and(MapPointStatus::count())->toBe(0);
});

test('moving a category in the tree gives its points the default of its new parent', function (): void {
    $wild = MapPointStatus::factory()->for($this->garden, 'category')->asDefault()->create();
    $mapPoint = statusPoint($this->balcony, $this->running);

    $this->actingAs(statusGroupAdmin($this->group))
        ->put(route('mappoint-categories.update', $this->balcony), ['name' => 'Balkonkraftwerk', 'parent_id' => $this->garden->uuid])
        ->assertSessionHasNoErrors();

    expect($mapPoint->fresh()->map_point_status_id)->toBe($wild->id);
});

test('admins manage the statuses of a category', function (): void {
    $this->actingAs(statusGroupAdmin($this->group));

    $this->post(route('mappoint-categories.statuses.store', $this->solar), ['name' => 'Stillgelegt', 'color' => '#888888', 'is_closed' => true])
        ->assertSessionHasNoErrors();
    $closed = MapPointStatus::where('name', 'Stillgelegt')->sole();
    expect($closed->only(['map_point_category_id', 'color', 'is_closed', 'sort_order']))
        ->toBe(['map_point_category_id' => $this->solar->id, 'color' => '#888888', 'is_closed' => true, 'sort_order' => 2]);

    $this->put(route('mappoint-statuses.update', $closed), ['name' => 'Abgebaut', 'color' => null, 'is_closed' => false])->assertSessionHasNoErrors();
    expect($closed->fresh()->only(['name', 'color', 'is_closed']))->toBe(['name' => 'Abgebaut', 'color' => null, 'is_closed' => false]);

    $this->put(route('mappoint-categories.statuses.reorder', $this->solar), ['ids' => [$closed->uuid, $this->running->uuid, $this->planned->uuid]])
        ->assertSessionHasNoErrors();
    expect($this->solar->statuses()->pluck('name')->all())->toBe(['Abgebaut', 'In Betrieb', 'Geplant']);

    $this->put(route('mappoint-categories.default-status.update', $this->solar), ['status_id' => $this->running->uuid])->assertSessionHasNoErrors();
    expect($this->solar->fresh()->default_status_id)->toBe($this->running->id);
});

test('status names are unique within their category and the default must be one of its statuses', function (): void {
    $foreign = MapPointStatus::factory()->for($this->garden, 'category')->create(['name' => 'Geplant']);
    $this->actingAs(statusGroupAdmin($this->group));

    $this->post(route('mappoint-categories.statuses.store', $this->solar), ['name' => 'Geplant', 'color' => null, 'is_closed' => false])
        ->assertSessionHasErrors('name');
    $this->put(route('mappoint-categories.default-status.update', $this->solar), ['status_id' => $foreign->uuid])
        ->assertSessionHasErrors('status_id');
});

test('admins of another initiative cannot change the statuses of a category', function (): void {
    $this->actingAs(statusGroupAdmin(Group::factory()->create(['parent_id' => $this->group->id])));

    $this->post(route('mappoint-categories.statuses.store', $this->solar), ['name' => 'Neu', 'color' => null, 'is_closed' => false])->assertForbidden();
    $this->put(route('mappoint-statuses.update', $this->planned), ['name' => 'Neu', 'color' => null, 'is_closed' => false])->assertForbidden();
    $this->put(route('mappoint-categories.statuses.reorder', $this->solar), ['ids' => [$this->running->uuid, $this->planned->uuid]])->assertForbidden();
    $this->put(route('mappoint-categories.default-status.update', $this->solar), ['status_id' => $this->running->uuid])->assertForbidden();
    $this->delete(route('mappoint-statuses.destroy', $this->planned))->assertForbidden();

    expect($this->solar->statuses()->pluck('name')->all())->toBe(['Geplant', 'In Betrieb']);
});

test('the first own status replaces the inherited ones of the points, deleting it brings them back', function (): void {
    $mapPoint = statusPoint($this->balcony, $this->running);
    $untouched = statusPoint($this->solar, $this->running);
    $this->actingAs(statusGroupAdmin($this->group));

    $this->post(route('mappoint-categories.statuses.store', $this->balcony), ['name' => 'Bestellt', 'color' => null, 'is_closed' => false]);
    expect($mapPoint->fresh()->map_point_status_id)->toBeNull();

    $this->delete(route('mappoint-statuses.destroy', $this->balcony->statuses()->sole()))->assertSessionHasNoErrors();
    expect($mapPoint->fresh()->map_point_status_id)->toBe($this->planned->id)
        ->and($untouched->fresh()->map_point_status_id)->toBe($this->running->id);
});

test('deleting a status gives its points the default, and none when it was the default', function (): void {
    $mapPoint = statusPoint($this->balcony, $this->running);

    $this->running->delete();
    expect($mapPoint->fresh()->map_point_status_id)->toBe($this->planned->id);

    MapPointStatus::factory()->for($this->solar, 'category')->create();
    $this->planned->delete();
    expect($mapPoint->fresh()->map_point_status_id)->toBeNull()
        ->and($this->solar->fresh()->default_status_id)->toBeNull();
});

test('the category page shows inherited statuses with the default of the parent category', function (): void {
    $this->actingAs(statusGroupAdmin($this->group))
        ->get(route('mappoint-categories.edit', $this->balcony))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('statuses.0.name', 'Geplant')
            ->where('statuses.0.category_id', $this->solar->uuid)
            ->where('defaultStatusId', null)
            ->where('inheritedDefaultStatusId', $this->planned->uuid));
});

test('the status of many points is set at once when all their categories offer it', function (): void {
    $solarPoint = statusPoint($this->solar);
    $balconyPoint = statusPoint($this->balcony);
    $gardenPoint = statusPoint($this->garden);
    $this->actingAs(statusGroupAdmin($this->group));
    $update = fn (array $points, ?string $statusId) => $this->patch(route('mappoints.update-status-of-many'), [
        'ids' => collect($points)->pluck('uuid')->all(),
        'status_id' => $statusId,
    ]);

    $update([$solarPoint, $balconyPoint], $this->running->uuid)->assertSessionHasNoErrors();
    expect(MapPoint::where('map_point_status_id', $this->running->id)->count())->toBe(2);

    $update([$solarPoint, $gardenPoint], $this->planned->uuid)->assertSessionHasErrors('status_id');
    expect($solarPoint->fresh()->map_point_status_id)->toBe($this->running->id);

    $update([$solarPoint, $gardenPoint], null)->assertSessionHasNoErrors();
    expect($solarPoint->fresh()->map_point_status_id)->toBeNull();
});

test('the status of points of other initiatives cannot be set at once', function (): void {
    $mapPoint = statusPoint($this->solar);

    $this->actingAs(statusGroupAdmin(Group::factory()->create()))
        ->patch(route('mappoints.update-status-of-many'), ['ids' => [$mapPoint->uuid], 'status_id' => $this->running->uuid]);

    expect($mapPoint->fresh()->map_point_status_id)->toBe($this->planned->id);
});

test('the person behind a point sets its status with the manage link, without approval', function (): void {
    Mail::fake();
    $foreign = MapPointStatus::factory()->for($this->garden, 'category')->create();
    $mapPoint = statusPoint($this->balcony);
    $mapPoint->update(['contact_email' => 'owner@example.org']);
    $token = app(MapPointEditLinkService::class)->issue($mapPoint);

    $this->get(route('map-point.manage.show', $token))
        ->assertInertia(fn (Assert $page): Assert => $page->where('mapPoint.status_id', $this->planned->uuid)->has('mapPoint.statuses', 2));

    $this->put(route('map-point.manage.status', $token), ['status_id' => $this->running->uuid])->assertRedirect(route('map-point.manage.show', $token));
    expect($mapPoint->fresh()->only(['map_point_status_id', 'published']))->toBe(['map_point_status_id' => $this->running->id, 'published' => true]);

    $this->put(route('map-point.manage.status', $token), ['status_id' => $foreign->uuid])
        ->assertSessionHasErrors(['status_id' => 'Dieser Status passt nicht zu deinem Eintrag.']);
    $this->put(route('map-point.manage.status', $token), ['status_id' => null])->assertSessionHasErrors('status_id');
    $this->put(route('map-point.manage.status', 'wrong-token'), ['status_id' => $this->planned->uuid])
        ->assertInertia(fn (Assert $page): Assert => $page->component('MapPointManage/Message')->where('status', 'invalid'));

    expect($mapPoint->fresh()->map_point_status_id)->toBe($this->running->id);
});

test('the public map shows the status of the points', function (): void {
    $closed = MapPointStatus::factory()->for($this->solar, 'category')->closed()->create(['name' => 'Stillgelegt', 'color' => '#888888', 'sort_order' => 2]);
    statusPoint($this->solar, $closed);
    statusPoint($this->garden);
    $mapEmbed = MapEmbed::factory()->for($this->group)->create();
    $mapEmbed->mapPointCategories()->sync([$this->solar->id, $this->garden->id]);

    $this->get(route('map.public', $mapEmbed))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where("pointsByCategory.{$this->solar->uuid}.0.status.name", 'Stillgelegt')
            ->where("pointsByCategory.{$this->solar->uuid}.0.status.is_closed", true)
            ->where("pointsByCategory.{$this->garden->uuid}.0.status", null));
});
