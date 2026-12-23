<?php

use App\Enums\FieldType;
use App\Models\Group;
use App\Models\MapEmbed;
use App\Models\MapPoint;
use App\Models\MapPointCategory;
use App\Models\MapPointCharacteristic;
use App\Models\MapPointStatus;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->group = Group::factory()->create();
});

test('public map page does not overflow the viewport height', function (): void {
    $category = MapPointCategory::factory()->for($this->group)->withoutImage()->create();
    MapPoint::factory()->for($this->group)->create(['published' => true, 'category_id' => $category->id]);

    $mapEmbed = MapEmbed::factory()->for($this->group)->create();
    $mapEmbed->mapPointCategories()->sync([$category->id]);

    $page = visit(route('map.public', $mapEmbed))
        ->assertNoJavaScriptErrors();

    $heights = $page->script(
        '({scrollHeight: document.documentElement.scrollHeight, innerHeight: window.innerHeight})'
    );

    expect($heights['scrollHeight'])
        ->toBeLessThanOrEqual($heights['innerHeight']);
});

test('toggling a category checkbox on the public map causes no javascript errors', function (): void {
    $categoryA = MapPointCategory::factory()->for($this->group)->withoutImage()->create(['name' => 'Ladesäulen']);
    $categoryB = MapPointCategory::factory()->for($this->group)->withoutImage()->create(['name' => 'Beratungsstellen']);
    MapPoint::factory()->for($this->group)->create(['published' => true, 'category_id' => $categoryA->id]);
    MapPoint::factory()->for($this->group)->create(['published' => true, 'category_id' => $categoryB->id]);

    $mapEmbed = MapEmbed::factory()->for($this->group)->create();
    $mapEmbed->mapPointCategories()->sync([$categoryA->id, $categoryB->id]);

    visit(route('map.public', $mapEmbed))
        ->assertNoJavaScriptErrors()
        ->click('Ladesäulen')
        ->assertNoJavaScriptErrors()
        ->click('Ladesäulen')
        ->assertNoJavaScriptErrors();
});

test('switching to the table tab and searching causes no javascript errors', function (): void {
    $category = MapPointCategory::factory()->for($this->group)->withoutImage()->create(['name' => 'Ladesäulen']);
    MapPoint::factory()->for($this->group)->create([
        'published' => true,
        'category_id' => $category->id,
        'title' => 'Solaranlage Nord',
        'location' => 'Musterstraße 1, 64283 Darmstadt',
    ]);

    $mapEmbed = MapEmbed::factory()->for($this->group)->create();
    $mapEmbed->mapPointCategories()->sync([$category->id]);

    visit(route('map.public', $mapEmbed))
        ->assertNoJavaScriptErrors()
        ->click('Tabelle')
        ->assertNoJavaScriptErrors()
        ->assertSee('Solaranlage Nord')
        ->assertSee('Musterstraße 1, 64283 Darmstadt')
        ->fill('input[placeholder="Suchen..."]', 'Solaranlage')
        ->assertNoJavaScriptErrors()
        ->assertSee('Solaranlage Nord');
});

test('the map uses the custom shadcn zoom control instead of the default leaflet one', function (): void {
    $category = MapPointCategory::factory()->for($this->group)->withoutImage()->create();
    MapPoint::factory()->for($this->group)->create(['published' => true, 'category_id' => $category->id]);

    $mapEmbed = MapEmbed::factory()->for($this->group)->create(['zoom' => 10]);
    $mapEmbed->mapPointCategories()->sync([$category->id]);

    visit(route('map.public', $mapEmbed))
        ->assertNoJavaScriptErrors()
        ->assertNotPresent('.leaflet-control-zoom')
        ->assertPresent('.leaflet-control')
        ->click('.leaflet-control button:first-child')
        ->assertNoJavaScriptErrors();
});

test('the table tab is hidden when disabled for the embed', function (): void {
    $category = MapPointCategory::factory()->for($this->group)->withoutImage()->create();
    MapPoint::factory()->for($this->group)->create(['published' => true, 'category_id' => $category->id]);

    $mapEmbed = MapEmbed::factory()->for($this->group)->create(['show_table' => false]);
    $mapEmbed->mapPointCategories()->sync([$category->id]);

    visit(route('map.public', $mapEmbed))
        ->assertNoJavaScriptErrors()
        ->assertDontSee('Tabelle');
});

test('the location text in the table links to the map and shows a map preview on hover', function (): void {
    $category = MapPointCategory::factory()->for($this->group)->withoutImage()->create();
    MapPoint::factory()->for($this->group)->create([
        'published' => true,
        'category_id' => $category->id,
        'title' => 'Punkt mit Ort',
        'location' => 'Musterstraße 1, 64283 Darmstadt',
        'lat' => 49.87285,
        'lng' => 8.65102,
    ]);

    $mapEmbed = MapEmbed::factory()->for($this->group)->create();
    $mapEmbed->mapPointCategories()->sync([$category->id]);

    visit(route('map.public', $mapEmbed))
        ->click('Tabelle')
        ->assertSee('Musterstraße 1, 64283 Darmstadt')
        ->assertAttribute('table a[href*="openstreetmap.org"]', 'href', 'https://www.openstreetmap.org/?mlat=49.87285&mlon=8.65102#map=15/49.87285/8.65102')
        ->hover('table a[href*="openstreetmap.org"]')
        ->assertPresent('iframe[src*="openstreetmap.org/export/embed.html"]')
        ->assertNoJavaScriptErrors();
});

test('the table shows the coordinates instead of a dash when a point has no location', function (): void {
    $category = MapPointCategory::factory()->for($this->group)->withoutImage()->create();
    MapPoint::factory()->for($this->group)->create([
        'published' => true,
        'category_id' => $category->id,
        'title' => 'Punkt ohne Ort',
        'location' => null,
        'lat' => 49.87285,
        'lng' => 8.65102,
    ]);

    $mapEmbed = MapEmbed::factory()->for($this->group)->create();
    $mapEmbed->mapPointCategories()->sync([$category->id]);

    visit(route('map.public', $mapEmbed))
        ->assertNoJavaScriptErrors()
        ->click('Tabelle')
        ->assertNoJavaScriptErrors()
        ->assertSee('Punkt ohne Ort')
        ->assertSee('49.87285, 8.65102')
        ->assertDontSee('–');
});

test('column filter on the public map table filters rows', function (): void {
    $category = MapPointCategory::factory()->for($this->group)->withoutImage()->create();
    MapPoint::factory()->for($this->group)->create(['published' => true, 'category_id' => $category->id, 'title' => 'Solaranlage Nord']);
    MapPoint::factory()->for($this->group)->create(['published' => true, 'category_id' => $category->id, 'title' => 'Windrad Süd']);

    $mapEmbed = MapEmbed::factory()->for($this->group)->create();
    $mapEmbed->mapPointCategories()->sync([$category->id]);

    visit(route('map.public', $mapEmbed))
        ->click('Tabelle')
        ->assertSee('Solaranlage Nord')
        ->assertSee('Windrad Süd')
        ->click('Suche pro Spalte')
        ->fill('[data-test="filter-title"]', 'Solar')
        ->assertSee('Solaranlage Nord')
        ->assertDontSee('Windrad Süd')
        ->assertNoJavaScriptErrors();
});

test('points of a category without an image are shown with the default marker', function (): void {
    $category = MapPointCategory::factory()->for($this->group)->withoutImage()->create();
    $mapEmbed = MapEmbed::factory()->for($this->group)->create(['zoom' => 12]);
    MapPoint::factory()->for($this->group)->create([
        'published' => true,
        'category_id' => $category->id,
        'lat' => $mapEmbed->lat,
        'lng' => $mapEmbed->lng,
    ]);
    $mapEmbed->mapPointCategories()->sync([$category->id]);

    visit(route('map.public', $mapEmbed))
        ->assertNoJavaScriptErrors()
        ->assertPresent('img.leaflet-marker-icon');
});

test('the popup and the detail row of the table show the public field values', function (): void {
    $category = MapPointCategory::factory()->for($this->group)->withoutImage()->create();
    $formDefinition = $category->findOrCreateFormDefinition();
    $power = $formDefinition->fields()->create(['type' => FieldType::NUMBER, 'label' => 'PV-Leistung (kWp)', 'sort_order' => 0]);
    $phone = $formDefinition->fields()->create(['type' => FieldType::PHONE, 'label' => 'Telefon', 'sort_order' => 1]);
    $category->syncPublicFields([$power->id]);
    // The marker must be inside the visible map to be clicked, so point and map center share one position.
    $position = ['lat' => 49.8728475, 'lng' => 8.6510204];
    $mapPoint = MapPoint::factory()->for($this->group)->create([...$position, 'published' => true, 'category_id' => $category->id, 'title' => 'Solaranlage Nord']);
    $power->createMapPointField($mapPoint, 9.9);
    $phone->createMapPointField($mapPoint, '06151 123456');

    $mapEmbed = MapEmbed::factory()->for($this->group)->create([...$position, 'zoom' => 13]);
    $mapEmbed->mapPointCategories()->sync([$category->id]);

    visit(route('map.public', $mapEmbed))
        ->click('.leaflet-marker-icon')
        ->assertSeeIn('.leaflet-popup-content', 'PV-Leistung (kWp)')
        ->assertSeeIn('.leaflet-popup-content', '9,9')
        ->click('Tabelle')
        ->assertDontSee('PV-Leistung (kWp)')
        ->click('[data-test=toggle-point-details]')
        ->assertSee('PV-Leistung (kWp)')
        ->assertDontSee('06151 123456')
        ->assertNoJavaScriptErrors();
});

test('the popup shows each characteristic of the point once, with its public fields below', function (): void {
    $category = MapPointCategory::factory()->for($this->group)->withoutImage()->create();
    $hedgehogGate = MapPointCharacteristic::factory()->for($category, 'category')->create(['name' => 'Igeltor', 'color' => '#2e7d32']);
    $width = $hedgehogGate->findOrCreateFormDefinition()->fields()->create(['type' => FieldType::NUMBER, 'label' => 'Breite (cm)', 'sort_order' => 0]);
    $hedgehogGate->syncPublicFields([$width->id]);
    $position = ['lat' => 49.8728475, 'lng' => 8.6510204];
    $mapPoint = MapPoint::factory()->for($this->group)->create([...$position, 'published' => true, 'category_id' => $category->id]);
    $deadwood = MapPointCharacteristic::factory()->for($category, 'category')->create(['name' => 'Totholz', 'sort_order' => 1]);
    $mapPoint->characteristics()->attach([$hedgehogGate->id, $deadwood->id]);
    $width->createMapPointField($mapPoint, 13);

    $mapEmbed = MapEmbed::factory()->for($this->group)->create([...$position, 'zoom' => 13]);
    $mapEmbed->mapPointCategories()->sync([$category->id]);

    $page = visit(route('map.public', $mapEmbed))
        ->click('.leaflet-marker-icon')
        ->assertSeeIn('.leaflet-popup-content [data-test=map-point-fields-characteristic] [data-test=characteristic-badge]', 'Igeltor')
        ->assertSeeIn('.leaflet-popup-content', 'Breite (cm)')
        ->assertSeeIn('.leaflet-popup-content', 'Totholz')
        ->assertNoJavaScriptErrors();

    expect($page->script("document.querySelectorAll('.leaflet-popup-content [data-test=characteristic-badge]').length"))->toBe(2);
});

test('the filters hide closed points and points without a checked characteristic', function (): void {
    $solar = MapPointCategory::factory()->for($this->group)->withoutImage()->create(['name' => 'Solar']);
    $garden = MapPointCategory::factory()->for($this->group)->withoutImage()->create(['name' => 'Garten']);
    $running = MapPointStatus::factory()->for($solar, 'category')->create(['name' => 'In Betrieb']);
    $closed = MapPointStatus::factory()->for($solar, 'category')->closed()->create(['name' => 'Stillgelegt']);
    $battery = MapPointCharacteristic::factory()->for($solar, 'category')->create(['name' => 'Speicher']);
    $hedgehogGate = MapPointCharacteristic::factory()->for($garden, 'category')->create(['name' => 'Igeltor']);
    $mapEmbed = MapEmbed::factory()->for($this->group)->create(['lat' => 49.8728475, 'lng' => 8.6510204, 'zoom' => 13]);
    $mapEmbed->mapPointCategories()->sync([$solar->id, $garden->id]);
    $point = fn (MapPointCategory $category, array $attributes = []): MapPoint => MapPoint::factory()->for($this->group)
        ->create(['lat' => 49.8728475, 'lng' => 8.6510204, 'published' => true, 'category_id' => $category->id, ...$attributes]);
    $point($solar, ['map_point_status_id' => $running->id]);
    $point($solar, ['map_point_status_id' => $closed->id])->characteristics()->attach($battery);
    $point($garden)->characteristics()->attach($hedgehogGate);

    $page = visit(route('map.public', $mapEmbed));
    $markers = fn (string $selector = ''): int => $page->script("document.querySelectorAll('img.leaflet-marker-icon{$selector}').length");

    $page->assertPresent('img.leaflet-marker-icon');
    expect([$markers(), $markers('.grayscale')])->toBe([3, 1]);

    $page->click('#map-only-current');
    expect([$markers(), $markers('.grayscale')])->toBe([2, 0]);

    $page->click("#map-characteristic-{$hedgehogGate->uuid}");
    expect($markers())->toBe(1);

    $page->click("#map-characteristic-{$battery->uuid}");
    expect($markers())->toBe(1);

    $page->click('#map-only-current');
    expect($markers())->toBe(2);

    $page->click("#map-characteristic-{$battery->uuid}")->click("#map-characteristic-{$hedgehogGate->uuid}");
    expect($markers())->toBe(3);

    $page->assertNoJavaScriptErrors();
});
