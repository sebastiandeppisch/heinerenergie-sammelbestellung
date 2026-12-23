<?php

use App\Enums\GroupRole;
use App\HexNet\Models\HexNet;
use App\Models\Advice;
use App\Models\FormDefinition;
use App\Models\FormDefinitionToAdvice;
use App\Models\FormDefinitionToMapPoint;
use App\Models\FormSubmission;
use App\Models\Group;
use App\Models\MapEmbed;
use App\Models\MapPoint;
use App\Models\MapPointCategory;
use App\Models\User;
use App\Services\SessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Config::set('app.group_context', 'group');
    $this->parent = Group::factory()->create();
    $this->group = Group::factory()->create(['parent_id' => $this->parent->id]);
    $this->child = Group::factory()->create(['parent_id' => $this->group->id]);
});

function actingWithRoles(Group $group, GroupRole ...$roles): User
{
    $user = User::factory()->create(['is_admin' => false]);
    $group->addMember($user, ...$roles);
    test()->actingAs($user);
    app(SessionService::class)->actAsGroup($group, in_array(GroupRole::ADMIN, $roles, true));

    return $user;
}

function actingAsSystemAdmin(): User
{
    $user = User::factory()->admin()->create();
    test()->actingAs($user);
    app(SessionService::class)->actAsSystemAdmin();

    return $user;
}

/**
 * @return array{advice: FormDefinition, mapPoint: FormDefinition, both: FormDefinition, none: FormDefinition}
 */
function formsPerTarget(Group $group): array
{
    $forms = [];

    foreach (['advice', 'mapPoint', 'both', 'none'] as $target) {
        $forms[$target] = FormDefinition::factory()->create(['group_id' => $group->id, 'name' => $target]);
        FormSubmission::factory()->create(['group_id' => $group->id, 'form_definition_id' => $forms[$target]->id, 'form_name' => $target]);
    }

    FormDefinitionToAdvice::factory()->create(['form_definition_id' => $forms['advice']->id]);
    FormDefinitionToAdvice::factory()->create(['form_definition_id' => $forms['both']->id]);
    FormDefinitionToMapPoint::factory()->create(['form_definition_id' => $forms['mapPoint']->id]);
    FormDefinitionToMapPoint::factory()->create(['form_definition_id' => $forms['both']->id]);

    return $forms;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function formPayload(FormDefinition $form, array $overrides = []): array
{
    return ['name' => 'Neu', 'group_id' => $form->group->uuid, 'is_active' => true, 'type' => $form->type->value, 'fields' => [], ...$overrides];
}

test('mappers maintain the map but see no advices', function (): void {
    actingWithRoles($this->group, GroupRole::MAPPER);
    $advice = Advice::factory()->create(['group_id' => $this->group->id, 'advisor_id' => null]);
    $hexNet = HexNet::factory()->withPlayArea()->create(['group_id' => $this->group->id]);

    $this->get(route('mappoints.index'))->assertOk();
    $this->get(route('mappoints.edit', MapPoint::factory()->create(['group_id' => $this->group->id])))->assertOk();
    $this->get(route('mappoint-categories.index'))->assertOk();
    $this->get(route('map-embeds.index'))->assertOk();
    $this->get(route('hexnets.index'))->assertOk();
    $this->get(route('hexnets.edit', $hexNet))->assertOk();

    $this->get(route('advices'))->assertForbidden();
    $this->get(route('advices.map'))->assertForbidden();
    $this->get(route('advices.show', $advice))->assertRedirect('/advices');
    $this->getJson(route('api.advices.show', $advice))->assertForbidden();
    $this->getJson("/api/advices/{$advice->uuid}/advisors")->assertForbidden();
    $this->getJson(route('api.kpi.monthly-count'))->assertForbidden();
});

test('mappers see no advice even when it was assigned to them', function (): void {
    $mapper = actingWithRoles($this->group, GroupRole::MAPPER);
    $advice = Advice::factory()->create(['group_id' => $this->group->id, 'advisor_id' => $mapper->id]);

    $this->get(route('advices.show', $advice))->assertRedirect('/advices');
});

test('advisors see advices but do not maintain the map', function (): void {
    $advisor = actingWithRoles($this->group, GroupRole::ADVISOR);
    $advice = Advice::factory()->create(['group_id' => $this->group->id, 'advisor_id' => $advisor->id]);
    $mapPoint = MapPoint::factory()->create(['group_id' => $this->group->id]);

    $this->get(route('advices'))->assertOk();
    $this->get(route('advices.show', $advice))->assertOk();

    $this->get(route('mappoints.index'))->assertForbidden();
    $this->get(route('mappoints.edit', $mapPoint))->assertForbidden();
    $this->delete(route('mappoints.destroy', $mapPoint))->assertForbidden();
    $this->get(route('mappoint-categories.index'))->assertForbidden();
    $this->get(route('map-embeds.index'))->assertForbidden();
    $this->get(route('hexnets.index'))->assertForbidden();
    expect(MapPoint::find($mapPoint->id))->not->toBeNull();
});

test('group admins and system admins may do everything', function (string $kind): void {
    $user = $kind === 'system admin' ? actingAsSystemAdmin() : actingWithRoles($this->group, GroupRole::ADMIN);
    $hexNet = HexNet::factory()->withPlayArea()->create(['group_id' => $this->group->id]);

    // Runs the request pipeline, so the policies below are asked in the context of this session.
    $this->get(route('advices'))->assertOk();

    expect($user->can('view', Advice::factory()->create(['group_id' => $this->group->id])))->toBeTrue()
        ->and($user->can('update', MapPoint::factory()->create(['group_id' => $this->group->id])))->toBeTrue()
        ->and($user->can('update', MapPointCategory::factory()->create(['group_id' => $this->group->id])))->toBeTrue()
        ->and($user->can('update', MapEmbed::factory()->create(['group_id' => $this->group->id])))->toBeTrue()
        ->and($user->can('update', $hexNet))->toBeTrue()
        ->and($user->can('delete', $hexNet))->toBeTrue();

    foreach (formsPerTarget($this->group) as $form) {
        expect($user->can('update', $form))->toBeTrue();
    }
})->with(['group admin', 'system admin']);

test('a role applies in subgroups but not in the parent group', function (): void {
    $user = actingWithRoles($this->group, GroupRole::MAPPER);
    $this->get(route('mappoints.index'))->assertOk();

    expect($user->can('update', MapPoint::factory()->create(['group_id' => $this->child->id])))->toBeTrue()
        ->and($user->can('update', MapPoint::factory()->create(['group_id' => $this->parent->id])))->toBeFalse();

    $user = actingWithRoles($this->group, GroupRole::ADVISOR);
    $this->get(route('advices'))->assertOk();

    expect($user->can('viewDataProtected', Advice::factory()->create(['group_id' => $this->child->id, 'advisor_id' => null])))->toBeTrue()
        ->and($user->can('viewDataProtected', Advice::factory()->create(['group_id' => $this->parent->id, 'advisor_id' => null])))->toBeFalse();
});

test('form rights and submissions follow the targets of the form', function (array $roles, array $allowed): void {
    $forms = formsPerTarget($this->group);
    actingWithRoles($this->group, ...$roles);

    foreach ($forms as $target => $form) {
        $response = $this->get(route('form-definitions.edit', $form));
        in_array($target, $allowed, true) ? $response->assertOk() : $response->assertForbidden();
    }

    $hasExactlyAllowed = fn (string $nameKey): Closure => function (Collection $items) use ($allowed, $nameKey): bool {
        $names = $items->pluck($nameKey)->all();

        return count($names) === count($allowed) && array_diff($allowed, $names) === [];
    };

    $this->get(route('form-submissions.index'))->assertInertia(fn (Assert $page): Assert => $page->where('formSubmissions', $hasExactlyAllowed('form_name')));
    $this->get(route('form-definitions.index'))->assertInertia(fn (Assert $page): Assert => $page->where('formDefinitions', $hasExactlyAllowed('name')));
})->with([
    'advisor' => [[GroupRole::ADVISOR], ['advice']],
    'mapper' => [[GroupRole::MAPPER], ['mapPoint']],
    'advisor and mapper' => [[GroupRole::ADVISOR, GroupRole::MAPPER], ['advice', 'mapPoint', 'both']],
    'admin' => [[GroupRole::ADMIN], ['advice', 'mapPoint', 'both', 'none']],
]);

test('nobody adds or removes a target of an area they are not responsible for', function (): void {
    $forms = formsPerTarget($this->group);
    actingWithRoles($this->group, GroupRole::MAPPER);

    $this->put(route('form-definitions.update', $forms['advice']), formPayload($forms['advice'], ['map_point_mapping' => ['enabled' => true]]))->assertForbidden();
    $this->put(route('form-definitions.update', $forms['mapPoint']), formPayload($forms['mapPoint'], ['advice_mapping' => ['enabled' => true], 'map_point_mapping' => ['enabled' => true]]))->assertForbidden();
    $this->delete(route('form-definitions.destroy', $forms['both']))->assertForbidden();

    expect($forms['advice']->fresh()->name)->toBe('advice')
        ->and($forms['mapPoint']->fresh()->name)->toBe('mapPoint')
        ->and($forms['both']->fresh())->not->toBeNull();
});

test('signed-in users without a group do not get into the internal area', function (): void {
    $this->actingAs(User::factory()->create(['is_admin' => false]));

    foreach (['dashboard', 'profile', 'initiatives.select', 'advices', 'mappoints.index', 'form-definitions.index', 'hexnets.index', 'mail.account.show'] as $route) {
        $this->get(route($route))->assertForbidden()->assertInertia(fn (Assert $page): Assert => $page->component('Error'));
    }

    $this->getJson(route('api.users.index'))->assertForbidden();
    $this->post(route('logout'))->assertRedirect();
    $this->assertGuest();
});

test('every signed-in route requires an internal user, except the logout and the log viewer of the system admins', function (): void {
    $unprotected = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route): bool => in_array('auth', $route->gatherMiddleware(), true) && ! in_array('internal', $route->gatherMiddleware(), true))
        ->map(fn ($route): string => (string) $route->getName())
        ->reject(fn (string $name): bool => str_starts_with($name, 'log-viewer.'))
        ->values()
        ->all();

    expect($unprotected)->toBe(['logout']);
});

test('mappers edit the texts of a HexaNetz, its settings stay with admins', function (): void {
    $hexNet = HexNet::factory()->withPlayArea()->create(['group_id' => $this->group->id]);
    actingWithRoles($this->group, GroupRole::MAPPER);

    $this->get(route('hexnets.create'))->assertForbidden();
    $this->put(route('hexnets.update-step', [$hexNet, 'texts']), [])->assertSessionHasErrors();
    $this->put(route('hexnets.update-step', [$hexNet, 'basics']), [])->assertForbidden();
    $this->delete(route('hexnets.destroy', $hexNet))->assertForbidden();
    expect($hexNet->fresh())->not->toBeNull();
});

test('admins of a parent group assign roles in the subgroup', function (): void {
    $member = User::factory()->create();
    $this->group->addMember($member, GroupRole::ADVISOR);
    actingWithRoles($this->parent, GroupRole::ADMIN);

    $this->put(route('groups.users.update', [$this->group, $member]), ['roles' => ['advisor', 'mapper']])->assertSessionHasNoErrors()->assertRedirect();

    expect($member->hasRoleIn($this->group, GroupRole::MAPPER))->toBeTrue()
        ->and($member->hasRoleIn($this->group, GroupRole::ADVISOR))->toBeTrue()
        ->and($member->hasRoleIn($this->group, GroupRole::ADMIN))->toBeFalse();
});

test('members cannot assign roles, not even to themselves', function (): void {
    $user = actingWithRoles($this->group, GroupRole::ADVISOR, GroupRole::MAPPER);

    $this->put(route('groups.users.update', [$this->group, $user]), ['roles' => ['admin']])->assertForbidden();
    $this->put(route('groups.users.update', [$this->child, $user]), ['roles' => ['admin']])->assertForbidden();

    expect($user->hasRoleIn($this->group, GroupRole::ADMIN))->toBeFalse();
});

test('admin is stored alone and unknown roles are rejected', function (): void {
    $member = User::factory()->create();
    $this->group->addMember($member, GroupRole::ADVISOR);
    actingWithRoles($this->group, GroupRole::ADMIN);

    $this->put(route('groups.users.update', [$this->group, $member]), ['roles' => ['owner']])->assertSessionHasErrors('roles.0');
    $this->put(route('groups.users.update', [$this->group, $member]), ['roles' => ['admin', 'advisor']])->assertSessionHasNoErrors();

    expect($this->group->userRoles()->where('user_id', $member->id)->pluck('role')->all())->toBe([GroupRole::ADMIN]);
});

test('removing a member removes the roles', function (): void {
    $user = User::factory()->create();
    $this->group->addMember($user, GroupRole::ADVISOR, GroupRole::MAPPER);

    $this->group->users()->detach($user);

    $this->assertDatabaseMissing('group_user_roles', ['user_id' => $user->id]);
});
