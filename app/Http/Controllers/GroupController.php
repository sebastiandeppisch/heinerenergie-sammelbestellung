<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\GroupData;
use App\Data\GroupTreeItem;
use App\Data\GroupUserData;
use App\Enums\GroupRole;
use App\Http\Requests\Group\StoreGroupRequest;
use App\Http\Requests\Group\UpdateGroupRequest;
use App\Http\Requests\UpdateGroupConsultingAreaRequest;
use App\Http\Requests\UpdateGroupDashboardInfoRequest;
use App\Http\Requests\UpdateGroupNewAdviceMailRequest;
use App\Models\Group;
use App\Models\GroupUserRole;
use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;

class GroupController extends Controller
{
    public function __construct()
    {
        // there is no authorization here, as its done in the methods themself or in the Request classes
    }

    /**
     * @param  Collection<int, GroupRole>  $roles
     */
    private function userToDTO(User $user, Collection $roles): GroupUserData
    {
        return new GroupUserData(
            id: $user->uuid,
            name: $user->name,
            email: $user->email,
            roles: $roles,
            is_active: $user->is_active,
        );
    }

    /**
     * @param  Collection<int, GroupTreeItem>  $groupTreeItems
     * @param  Collection<int, GroupData>  $groups
     * @param  Collection<int, GroupUserData>|null  $groupUsers
     * @param  Collection<int, array{id: string, name: string, email: string}>  $allUsers
     */
    private function showPage(Collection $groupTreeItems, Collection $groups, bool $canCreateRootGroup, ?Group $selectedGroup, ?Collection $groupUsers = null, Collection $allUsers = new Collection): Response
    {
        $polygon = $selectedGroup?->consulting_area;
        $postalCodes = $selectedGroup?->consulting_area_postal_codes;

        $user = request()->user();

        $canEditGroup = $selectedGroup ? $user->can('update', $selectedGroup) : false;

        $selectedGroup = $selectedGroup ? GroupData::fromModel($selectedGroup) : null;

        return Inertia::render('Groups/Index', [
            'groupTreeItems' => $groupTreeItems->values(),
            'groups' => GroupData::collect($groups)->values(),
            'canCreateRootGroup' => $canCreateRootGroup,
            'selectedGroup' => $selectedGroup,
            'polygon' => $polygon,
            'consultingAreaPostalCodes' => $postalCodes ?? [],
            'canEditGroup' => $canEditGroup,
            'canCreateGroups' => $user->can('createAny', Group::class),
            'groupUsers' => $groupUsers,
            'allUsers' => $allUsers,
        ]);
    }

    public function index(Request $request, #[CurrentUser] User $user): RedirectResponse|Response
    {
        if (! $request->user()->can('viewAny', Group::class)) {
            return redirect()->route('groups.index');
        }

        $groups = $this->listGroups($user)
            ->map(fn (Group $group): GroupData => GroupData::fromModel($group))->values();

        $groupTreeItems = $groups->map(fn (GroupData $groupData): GroupTreeItem => new GroupTreeItem(
            id: $groupData->id,
            name: $groupData->name,
            selected: false,
            expanded: false,
            parent_id: $groupData->parent_id,
            logo_path: $groupData->logo_path,
        ))->values();

        return $this->showPage(
            $groupTreeItems,
            $groups,
            $request->user()->can('create', Group::class),
            null
        );
    }

    /**
     * @return Collection<int, Group>
     */
    private function listGroups(User $user): Collection
    {
        return Group::with(['parent', 'children', 'users'])
            ->withCount(['users', 'advices'])
            ->get()
            ->filter(fn (Group $group) => $user->can('view', $group));
    }

    public function show(Group $group, Request $request): RedirectResponse|Response
    {
        if (! $request->user()->can('view', $group)) {
            return redirect()->route('groups.index');
        }

        $expandGroups = collect();
        $currentGroup = $group;

        while ($currentGroup->parent_id) {
            $expandGroups->push($currentGroup->parent->uuid);
            $currentGroup = $currentGroup->parent;
        }

        $groups = $this->listGroups($request->user())
            ->map(fn (Group $group): GroupData => GroupData::fromModel($group));

        $groupTreeItems = $groups->map(fn (GroupData $groupData): GroupTreeItem => new GroupTreeItem(
            id: $groupData->id,
            name: $groupData->name,
            selected: $groupData->id === $group->uuid,
            expanded: $expandGroups->contains($groupData->id),
            parent_id: $groupData->parent_id,
            logo_path: $groupData->logo_path,
        ));

        $this->authorize('manageUsers', $group);

        $rolesByUser = $group->userRoles()->get()->toBase()->groupBy('user_id');

        $groupUsers = $group->users()
            ->where('users.is_active', true)
            ->get()
            ->map(fn (User $user): GroupUserData => $this->userToDTO($user, $rolesByUser->get($user->id, new Collection)->map(fn (GroupUserRole $userRole): GroupRole => $userRole->role)->values()));

        $allUsers = User::where('is_active', true)->get()->map(fn (User $user): array => [
            'id' => $user->uuid,
            'name' => $user->name,
            'email' => $user->email,
        ]);

        return $this->showPage(
            $groupTreeItems,
            $groups,
            $request->user()->can('create', Group::class),
            $group,
            $groupUsers,
            $allUsers
        );
    }

    public function store(StoreGroupRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        $validated['parent_id'] = $request->parentId();

        $group = Group::create($validated);

        $group->createDefaultStatuses();

        return redirect()->route('groups.show', $group)->with('success', 'Initiative erfolgreich erstellt.');
    }

    public function update(UpdateGroupRequest $request, Group $group): RedirectResponse
    {
        $validated = $request->safe()->except(['logo', 'remove_logo', 'marker', 'remove_marker']);

        if ($request->hasFile('logo')) {
            if ($group->logo_path) {
                Storage::disk('public')->delete($group->logo_path);
            }
            $validated['logo_path'] = $request->file('logo')->store('group-logos', 'public');
        }

        if ($request->remove_logo) {
            if ($group->logo_path) {
                Storage::disk('public')->delete($group->logo_path);
            }
            $validated['logo_path'] = null;
        }

        if ($request->hasFile('marker')) {
            if ($group->marker_path) {
                Storage::disk('public')->delete($group->marker_path);
            }
            $validated['marker_path'] = $request->file('marker')->store('group-markers', 'public');
        }

        if ($request->remove_marker) {
            if ($group->marker_path) {
                Storage::disk('public')->delete($group->marker_path);
            }
            $validated['marker_path'] = null;
        }

        $group->update($validated);

        return redirect()->back()->with('success', 'Initiative erfolgreich aktualisiert.');
    }

    public function destroy(Group $group): RedirectResponse
    {
        $this->authorize('delete', $group);
        $parent = $group->parent;

        $group->delete();

        if ($parent) {
            $route = redirect()->route('groups.show', $parent);
        } else {
            $route = redirect()->route('groups.index');
        }

        return $route->with('success', 'Initiative erfolgreich gelöscht.');
    }

    public function updateConsultingArea(UpdateGroupConsultingAreaRequest $request, Group $group): RedirectResponse
    {

        /** @var array<int, string> $postalCodes */
        $postalCodes = $request->validated('postal_codes', []);

        $group->consulting_area = $request->validated('polygon.coordinates');
        $group->consulting_area_postal_codes = $postalCodes === [] ? null : array_values($postalCodes);
        $group->save();

        return redirect()->back()->with('success', 'Beratungsgebiet wurde erfolgreich gespeichert.');
    }

    public function deleteConsultingArea(Group $group): RedirectResponse
    {
        $this->authorize('manageArea', $group);

        $group->consulting_area = null;
        $group->consulting_area_postal_codes = null;
        $group->save();

        return redirect()->back()->with('warning', 'Beratungsgebiet wurde erfolgreich gelöscht.');
    }

    public function updateDashboardInfo(UpdateGroupDashboardInfoRequest $request, Group $group): RedirectResponse
    {
        $group->dashboard_info = $request->validated('dashboard_info');
        $group->save();

        return redirect()->back()->with('success', 'Dashboard-Info wurde erfolgreich aktualisiert.');
    }

    public function updateNewAdviceMail(UpdateGroupNewAdviceMailRequest $request, Group $group): RedirectResponse
    {
        $group->new_advice_mail = $request->validated('new_advice_mail');
        $group->save();

        return redirect()->back()->with('success', 'E-Mail-Vorlage wurde erfolgreich aktualisiert.');
    }
}
