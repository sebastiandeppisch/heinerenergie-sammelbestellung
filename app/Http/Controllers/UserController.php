<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\UserData;
use App\Enums\GroupRole;
use App\Http\Context\SessionGroupContextFactory;
use App\Http\Requests\ChangePasswordRequest;
use App\Http\Requests\StoreUserRequest;
use App\Http\Requests\UpdateUserRequest;
use App\Jobs\CacheUsersAdvicePolicies;
use App\Models\Group;
use App\Models\User;
use App\Notifications\PasswordChangedByAdmin;
use App\Services\SessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(
        private readonly SessionService $sessionService
    ) {}

    public function user(): User
    {
        return Auth::user();
    }

    public function index(Request $request): Response
    {
        $canPromoteUsersToSystemAdmin = $this->sessionService->actsAsSystemAdmin();
        $showInactive = $request->boolean('show_inactive');

        $query = User::query()->with('groups');
        if (! $showInactive) {
            $query->where('is_active', true);
        }

        $users = $query
            ->get()
            ->filter(fn (User $user) => Auth::user()->can('view', $user))
            ->map(fn (User $user): UserData => UserData::fromModel($user, false, true))
            ->values()
            ->all();

        return Inertia::render('Users', [
            'canPromoteUsersToSystemAdmin' => $canPromoteUsersToSystemAdmin,
            'showInactive' => $showInactive,
            'users' => $users,
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        $user = new User($request->validated());
        $user->password = '';

        if ($this->sessionService->actsAsSystemAdmin() && $request->has('is_admin')) {
            $user->is_admin = $request->boolean('is_admin');
        }

        $user->save();

        $group = $this->sessionService->getCurrentGroup();
        if ($group !== null) {
            $group->addMember($user, GroupRole::ADVISOR);
        }

        return redirect()->route('users.index')->with('success', 'Berater*in wurde erfolgreich erstellt');
    }

    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $user->fill($request->validated());

        if ($this->sessionService->actsAsSystemAdmin() && $request->has('is_admin')) {
            $user->is_admin = $request->boolean('is_admin');
        }

        $user->save();

        return redirect()->back()->with('success', 'Berater*in wurde erfolgreich aktualisiert');
    }

    public function actAsGroup(Request $request, Group $group): RedirectResponse
    {
        $user = $this->user();

        $asAdmin = $request->boolean('asAdmin');

        if (! $user->can('actAsGroup', $group)) {
            Log::error('User is not in group', ['user' => $user->id, 'group' => $group->id]);
            $this->sessionService->clear();

            return redirect()->back()->withErrors('error', 'Du bist nicht in dieser Gruppe');
        }

        if ($asAdmin) {
            if (! $user->can('actAsGroupAdmin', $group)) {
                Log::error('User is not a group admin', ['user' => $user->id, 'group' => $group->id]);
                $this->sessionService->clear();

                return redirect()->back()->withErrors('error', 'Du bist kein Gruppenadministrator');
            }
        }

        $this->sessionService->actAsGroup($group, $asAdmin);

        $groupContext = app(SessionGroupContextFactory::class)->createFromSession();
        CacheUsersAdvicePolicies::dispatchAfterResponse($user, $groupContext);

        if ($redirectTo = $this->sessionService->getRedirectAfterSelectionAndForget()) {
            return redirect()->to($redirectTo);
        }

        Log::info('User is acting as group', ['user' => $user->id, 'group' => $group->id]);

        return redirect()->back()->with('success', 'Du agierst jetzt als Gruppe '.$group->name);
    }

    public function actAsSystemAdmin(): RedirectResponse
    {
        $user = $this->user();

        if (! $user->isGlobalAdmin()) {
            Log::error('User is not a system admin', ['user' => $user->id]);
            $this->sessionService->clear();

            return redirect()->back()->withErrors(['error' => 'Du bist kein Systemadministrator']);
        }

        $this->sessionService->actAsSystemAdmin();

        $groupContext = app(SessionGroupContextFactory::class)->createFromSession();
        CacheUsersAdvicePolicies::dispatchAfterResponse($user, $groupContext);

        if ($redirectTo = $this->sessionService->getRedirectAfterSelectionAndForget()) {
            return redirect()->to($redirectTo);
        }

        return redirect()->back()->with('success', 'Du agierst jetzt als Systemadministrator');
    }

    public function changePassword(ChangePasswordRequest $request, User $user): RedirectResponse
    {
        $user->password = $request->input('password');
        $user->save();

        $user->notify(new PasswordChangedByAdmin);

        // Invalidate the encryption key for the affected user when they change their own password
        if ($user->is(Auth::user())) {
            $request->session()->forget(['enc_salt', 'mail_credentials']);
            Cookie::queue(Cookie::forget('enc_key'));
        }

        return redirect()->back()->with('success', 'Passwort erfolgreich geändert');
    }
}
