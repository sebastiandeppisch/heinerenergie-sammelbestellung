<script setup lang="ts">
import { Button } from '@/shadcn/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/shadcn/components/ui/card';
import { Label } from '@/shadcn/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/shadcn/components/ui/select';
import { router } from '@inertiajs/vue3';
import { GripVertical, Pencil, Plus, Trash2 } from '@lucide/vue';
import { moveArrayElement, useSortable } from '@vueuse/integrations/useSortable';
import type { SortableEvent } from 'sortablejs';
import { computed, nextTick, ref, useTemplateRef, watch } from 'vue';
import { route } from 'ziggy-js';
import MapPointStatusBadge from './MapPointStatusBadge.vue';
import MapPointStatusDialog from './MapPointStatusDialog.vue';

const props = defineProps<{
    categoryId: string;
    /** The own statuses, or those of the nearest parent category with statuses. */
    statuses: Array<App.Data.MapPointStatusData>;
    /** The default chosen for this category. */
    defaultStatusId: string | null;
    /** The default of the parent category, which applies while this category has none. */
    inheritedDefaultStatusId: string | null;
}>();

const isInherited = computed(() => props.statuses.some((status) => status.category_id !== props.categoryId));

const sortedOwnStatuses = ref<Array<App.Data.MapPointStatusData>>([]);

watch(
    () => props.statuses,
    (statuses) => {
        sortedOwnStatuses.value = isInherited.value ? [] : [...statuses];
    },
    { immediate: true },
);

const list = useTemplateRef<HTMLElement>('list');

useSortable(list, sortedOwnStatuses, {
    animation: 150,
    handle: '.status-drag-handle',
    onUpdate: (event: SortableEvent) => {
        moveArrayElement(sortedOwnStatuses, event.oldIndex ?? 0, event.newIndex ?? 0, event);

        // moveArrayElement() updates the list on the next tick.
        nextTick(() =>
            router.put(
                route('mappoint-categories.statuses.reorder', props.categoryId),
                { ids: sortedOwnStatuses.value.map((status) => status.id) },
                { preserveScroll: true },
            ),
        );
    },
});

/** Reka's select cannot hold null, so „no own default“ gets its own value. */
const NO_DEFAULT = 'none';

const noDefaultLabel = computed(() => {
    const inheritedDefault = props.statuses.find((status) => status.id === props.inheritedDefaultStatusId);

    return inheritedDefault ? `Wie Oberkategorie (${inheritedDefault.name})` : 'Ohne Status';
});

function setDefault(statusId: string) {
    router.put(
        route('mappoint-categories.default-status.update', props.categoryId),
        { status_id: statusId === NO_DEFAULT ? null : statusId },
        { preserveScroll: true },
    );
}

const showDialog = ref(false);
const editedStatus = ref<App.Data.MapPointStatusData | null>(null);

function openDialog(status: App.Data.MapPointStatusData | null) {
    editedStatus.value = status;
    showDialog.value = true;
}

function deleteStatus(status: App.Data.MapPointStatusData) {
    const count = status.map_points_count ?? 0;
    const consequence =
        count === 0
            ? 'Kein Punkt hat ihn.'
            : `${count === 1 ? 'Ein Punkt bekommt' : `${count} Punkte bekommen`} dann den Standard-Status der Kategorie, oder keinen, wenn es keinen gibt.`;

    if (confirm(`Möchtest du den Status „${status.name}“ löschen? ${consequence}`)) {
        router.delete(route('mappoint-statuses.destroy', status.id), { preserveScroll: true });
    }
}
</script>

<template>
    <Card data-test="category-statuses">
        <CardHeader class="flex flex-row items-start justify-between gap-2">
            <div class="space-y-1.5">
                <CardTitle>Status</CardTitle>
                <CardDescription>
                    Der Lebenslauf der Punkte, z. B. Geplant, In Betrieb und Stillgelegt. Unterkategorien ohne eigene Status übernehmen sie. Eigene
                    Status einer Unterkategorie ersetzen die übernommenen.
                </CardDescription>
            </div>
            <Button type="button" variant="outline" size="sm" data-test="add-status" @click="openDialog(null)">
                <Plus class="h-4 w-4" />
                Status
            </Button>
        </CardHeader>
        <CardContent class="space-y-4">
            <ul v-show="sortedOwnStatuses.length > 0" ref="list" class="divide-y rounded-md border">
                <li
                    v-for="status in sortedOwnStatuses"
                    :key="status.id"
                    class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 text-sm"
                    data-test="status-row"
                >
                    <div class="flex items-center gap-2">
                        <GripVertical class="status-drag-handle h-4 w-4 cursor-grab text-gray-400" />
                        <MapPointStatusBadge :status="status" />
                        <span class="text-xs text-gray-500">
                            {{ status.map_points_count === 1 ? '1 Punkt' : `${status.map_points_count ?? 0} Punkte`
                            }}{{ status.is_closed ? ' · abgeschlossen' : '' }}
                        </span>
                    </div>
                    <div class="flex items-center gap-1">
                        <Button type="button" variant="ghost" size="sm" :aria-label="`${status.name} bearbeiten`" @click="openDialog(status)">
                            <Pencil class="h-4 w-4" />
                        </Button>
                        <Button type="button" variant="ghost" size="sm" :aria-label="`${status.name} löschen`" @click="deleteStatus(status)">
                            <Trash2 class="h-4 w-4 text-red-600" />
                        </Button>
                    </div>
                </li>
            </ul>

            <div v-if="isInherited" class="space-y-1" data-test="inherited-statuses">
                <p class="text-xs font-medium text-gray-500">Übernommen von der Oberkategorie {{ statuses[0].category_name }}:</p>
                <div class="flex flex-wrap gap-1">
                    <MapPointStatusBadge v-for="status in statuses" :key="status.id" :status="status" />
                </div>
            </div>
            <p v-else-if="statuses.length === 0" class="text-sm text-gray-500 italic">Die Punkte dieser Kategorie haben keinen Status.</p>

            <div v-if="statuses.length > 0" class="space-y-2">
                <Label for="default_status">Standard für neue Punkte</Label>
                <Select id="default_status" :model-value="defaultStatusId ?? NO_DEFAULT" @update:model-value="(value) => setDefault(String(value))">
                    <SelectTrigger data-test="default-status">
                        <SelectValue />
                    </SelectTrigger>
                    <SelectContent>
                        <SelectItem :value="NO_DEFAULT">{{ noDefaultLabel }}</SelectItem>
                        <SelectItem v-for="status in statuses" :key="status.id" :value="status.id">{{ status.name }}</SelectItem>
                    </SelectContent>
                </Select>
            </div>
        </CardContent>

        <MapPointStatusDialog v-model:open="showDialog" :category-id="categoryId" :status="editedStatus" :replaces-inherited="isInherited" />
    </Card>
</template>
