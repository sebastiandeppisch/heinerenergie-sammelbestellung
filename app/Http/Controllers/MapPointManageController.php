<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Data\ConsentChoiceData;
use App\Data\MapPointManageData;
use App\Models\MapPoint;
use App\Models\MapPointCategory;
use App\Models\MapPointStatus;
use App\Rules\SelectableMapPointStatus;
use App\Services\CurrentGroupService;
use App\Services\MapPointConsentManager;
use App\Services\MapPointContactService;
use App\Services\MapPointEditLinkService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Lets the person behind a point manage its status, consent and contact requests without an account. Links are requested
 * by mail, the answer is the same whether a point or address is known or not.
 */
class MapPointManageController extends Controller
{
    public function __construct(
        private readonly MapPointEditLinkService $editLinks,
        private readonly MapPointConsentManager $consents,
        private readonly MapPointContactService $contact,
    ) {}

    public function request(): Response
    {
        return Inertia::render('MapPointManage/Request', ['mapPointId' => null]);
    }

    public function sendForAddress(Request $request): Response
    {
        $validated = $request->validate(['email' => ['required', 'email', 'max:255']]);

        $this->editLinks->requestForAddress($validated['email'], (string) $request->ip());

        return $this->message('sent');
    }

    public function requestForPoint(MapPoint $mapPoint): Response
    {
        app(CurrentGroupService::class)->setGroup($mapPoint->group);

        return Inertia::render('MapPointManage/Request', ['mapPointId' => $mapPoint->uuid]);
    }

    public function sendForPoint(Request $request, MapPoint $mapPoint): Response
    {
        app(CurrentGroupService::class)->setGroup($mapPoint->group);

        $this->editLinks->requestForPoint($mapPoint, (string) $request->ip());

        return $this->message('sent');
    }

    public function show(Request $request, string $token): Response
    {
        $mapPoint = $this->editLinks->findByToken($token);

        if ($mapPoint === null) {
            return $this->message('invalid');
        }

        app(CurrentGroupService::class)->setGroup($mapPoint->group);
        $proof = $this->mailProof($request, $token);

        return Inertia::render('MapPointManage/Manage', [
            'token' => $token,
            'mapPoint' => MapPointManageData::fromModel($mapPoint),
            'proof' => $proof,
        ]);
    }

    public function updateConsent(Request $request, string $token): RedirectResponse|Response
    {
        $mapPoint = $this->editLinks->findByToken($token);

        if ($mapPoint === null) {
            return $this->message('invalid');
        }

        $validated = $request->validate(['show' => ['required', 'boolean'], 'details' => ['required', 'boolean']]);

        $this->consents->change($mapPoint, new ConsentChoiceData(show: $validated['show'], details: $validated['show'] && $validated['details']));
        $proof = $this->confirmAddress($request, $mapPoint, $token);

        return redirect()->route('map-point.manage.show', ['token' => $token, 'nachweis' => $proof])->with('success', 'Deine Auswahl ist gespeichert.');
    }

    public function revoke(Request $request, string $token): RedirectResponse|Response
    {
        $mapPoint = $this->editLinks->findByToken($token);

        if ($mapPoint === null) {
            return $this->message('invalid');
        }

        $this->consents->refuse($mapPoint);
        $proof = $this->confirmAddress($request, $mapPoint, $token);

        return redirect()->route('map-point.manage.show', ['token' => $token, 'nachweis' => $proof])->with('success', 'Deine Einwilligung ist widerrufen. Der Eintrag wird nicht mehr öffentlich angezeigt.');
    }

    public function updateContact(Request $request, string $token): RedirectResponse|Response
    {
        $mapPoint = $this->editLinks->findByToken($token);

        if ($mapPoint === null || $mapPoint->contact_email === null) {
            return $this->message('invalid');
        }

        $enabled = $request->validate(['enabled' => ['required', 'boolean']])['enabled'];

        $mapPoint->forceFill(['contact_enabled' => $enabled])->save();
        $proof = $this->confirmAddress($request, $mapPoint, $token);

        return redirect()->route('map-point.manage.show', ['token' => $token, 'nachweis' => $proof])->with('success', match (true) {
            ! $enabled => 'Kontaktanfragen sind ausgeschaltet.',
            $mapPoint->contact_email_verified_at === null => 'Kontaktanfragen sind eingeschaltet. Freigeschaltet werden sie, sobald du den Link aus unserer E-Mail öffnest.',
            default => 'Kontaktanfragen sind eingeschaltet. Wir leiten sie an deine E-Mail-Adresse weiter.',
        });
    }

    /**
     * The new status is shown at once, it needs no approval.
     */
    public function updateStatus(Request $request, string $token): RedirectResponse|Response
    {
        $mapPoint = $this->editLinks->findByToken($token);

        if ($mapPoint === null) {
            return $this->message('invalid');
        }

        $validated = $request->validate(['status_id' => ['required', new SelectableMapPointStatus(
            [$mapPoint->category_id],
            MapPointCategory::tree(),
            'Dieser Status passt nicht zu deinem Eintrag.',
        )]]);

        $mapPoint->status()->associate(MapPointStatus::where('uuid', $validated['status_id'])->firstOrFail())->save();
        $proof = $this->confirmAddress($request, $mapPoint, $token);

        return redirect()->route('map-point.manage.show', ['token' => $token, 'nachweis' => $proof])->with('success', 'Der Status ist gespeichert.');
    }

    public function destroy(string $token): Response
    {
        $mapPoint = $this->editLinks->findByToken($token);

        if ($mapPoint === null) {
            return $this->message('invalid');
        }

        app(CurrentGroupService::class)->setGroup($mapPoint->group);

        $this->consents->delete($mapPoint);

        return $this->message('deleted');
    }

    /**
     * The page after submitting a form carries the token too, so only the proof of a link from a mail confirms the
     * address. Returns the proof to keep it on the page.
     */
    private function confirmAddress(Request $request, MapPoint $mapPoint, string $token): ?string
    {
        $proof = $this->mailProof($request, $token);

        if ($proof !== null) {
            $this->contact->confirmAddress($mapPoint);
        }

        return $proof;
    }

    private function mailProof(Request $request, string $token): ?string
    {
        $proof = $request->query('nachweis');

        return $this->editLinks->hasMailProof($token, $proof) ? (string) $proof : null;
    }

    private function message(string $status): Response
    {
        return Inertia::render('MapPointManage/Message', ['status' => $status]);
    }
}
