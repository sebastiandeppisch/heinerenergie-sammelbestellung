<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\ReorderMapPointStatusesRequest;
use App\Http\Requests\UpsertMapPointStatusRequest;
use App\Models\MapPointCategory;
use App\Models\MapPointStatus;
use App\Rules\SelectableMapPointStatus;
use App\Services\MapPointStatusService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Statuses are managed on the page of their category.
 */
class MapPointStatusController extends Controller
{
    /**
     * The first own status replaces the inherited ones, so the points of the category lose their inherited status.
     */
    public function store(UpsertMapPointStatusRequest $request, MapPointCategory $mappointCategory, MapPointStatusService $statusService): RedirectResponse
    {
        DB::transaction(function () use ($request, $mappointCategory, $statusService): void {
            $treeBefore = MapPointCategory::tree();

            $mappointCategory->statuses()->create([
                ...$request->getData(),
                'sort_order' => (int) $mappointCategory->statuses()->max('sort_order') + 1,
            ]);

            $statusService->resetWhereStatusesChanged($treeBefore, $treeBefore->subtreeIds([$mappointCategory->id]));
        });

        return redirect()->back()->with('success', 'Der Status wurde angelegt');
    }

    public function update(UpsertMapPointStatusRequest $request, MapPointStatus $mapPointStatus): RedirectResponse
    {
        $mapPointStatus->update($request->getData());

        return redirect()->back()->with('success', 'Der Status wurde gespeichert');
    }

    public function reorder(ReorderMapPointStatusesRequest $request, MapPointCategory $mappointCategory): RedirectResponse
    {
        DB::transaction(function () use ($request, $mappointCategory): void {
            foreach ($request->ids() as $sortOrder => $uuid) {
                $mappointCategory->statuses()->where('uuid', $uuid)->update(['sort_order' => $sortOrder]);
            }
        });

        return redirect()->back();
    }

    /**
     * The default for new points. A category with inherited statuses can choose another one of them than its parent.
     */
    public function updateDefault(Request $request, MapPointCategory $mappointCategory): RedirectResponse
    {
        $this->authorize('update', $mappointCategory);

        $validated = $request->validate([
            'status_id' => ['present', 'nullable', new SelectableMapPointStatus([$mappointCategory->id], MapPointCategory::tree())],
        ]);

        $status = $validated['status_id'] === null ? null : MapPointStatus::where('uuid', $validated['status_id'])->firstOrFail();
        $mappointCategory->defaultStatus()->associate($status)->save();

        return redirect()->back()->with('success', 'Der Standard-Status wurde gespeichert');
    }

    public function destroy(MapPointStatus $mapPointStatus): RedirectResponse
    {
        $this->authorize('update', $mapPointStatus->category);
        $name = $mapPointStatus->name;

        $mapPointStatus->delete();

        return redirect()->back()->with('info', 'Der Status '.e($name).' wurde gelöscht');
    }
}
