<script setup lang="ts">
import { Button } from '@/shadcn/components/ui/button';
import { Checkbox } from '@/shadcn/components/ui/checkbox';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/shadcn/components/ui/dialog';
import { Input } from '@/shadcn/components/ui/input';
import { Label } from '@/shadcn/components/ui/label';
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    categoryId: string;
    /** Edited status, a new one is created without. */
    status: App.Data.MapPointStatusData | null;
    /** The new status is the first own one, so it replaces the statuses of the parent category. */
    replacesInherited: boolean;
}>();

const open = defineModel<boolean>('open', { required: true });

const DEFAULT_COLOR = '#2e7d32';

const form = useForm({
    name: '',
    color: null as string | null,
    is_closed: false,
});

watch(open, (isOpen) => {
    if (!isOpen) {
        return;
    }

    form.defaults({
        name: props.status?.name ?? '',
        color: props.status?.color ?? null,
        is_closed: props.status?.is_closed ?? false,
    });
    form.reset();
    form.clearErrors();
});

function submit() {
    const options = {
        preserveScroll: true,
        onSuccess: () => {
            open.value = false;
        },
    };

    if (props.status) {
        form.put(route('mappoint-statuses.update', props.status.id), options);
    } else {
        form.post(route('mappoint-categories.statuses.store', props.categoryId), options);
    }
}
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent>
            <form class="space-y-4" @submit.prevent="submit">
                <DialogHeader>
                    <DialogTitle>{{ status ? 'Status bearbeiten' : 'Neuer Status' }}</DialogTitle>
                    <DialogDescription>Der Status zeigt, wo ein Punkt gerade steht, und ist öffentlich sichtbar.</DialogDescription>
                </DialogHeader>

                <p
                    v-if="replacesInherited && !status"
                    class="rounded-md border border-amber-200 bg-amber-50 p-3 text-sm text-amber-800"
                    data-test="status-replaces-inherited"
                >
                    Eigene Status ersetzen die übernommenen. Die Punkte dieser Kategorie verlieren dadurch ihren bisherigen Status, ebenso die Punkte
                    von Unterkategorien ohne eigene Status.
                </p>

                <div class="space-y-2">
                    <Label for="status_name">Name</Label>
                    <Input id="status_name" v-model="form.name" required placeholder="z. B. In Betrieb" />
                    <p v-if="form.errors.name" class="text-sm text-red-500">{{ form.errors.name }}</p>
                </div>

                <div class="space-y-2">
                    <Label for="status_color">Farbe</Label>
                    <div class="flex items-center gap-2">
                        <input
                            id="status_color"
                            type="color"
                            class="h-9 w-14 cursor-pointer rounded border"
                            :value="form.color ?? DEFAULT_COLOR"
                            @input="form.color = ($event.target as HTMLInputElement).value"
                        />
                        <span class="text-sm text-gray-500">{{ form.color ?? 'Keine Farbe' }}</span>
                        <Button v-if="form.color" type="button" variant="ghost" size="sm" @click="form.color = null">Keine Farbe</Button>
                    </div>
                    <p v-if="form.errors.color" class="text-sm text-red-500">{{ form.errors.color }}</p>
                </div>

                <div class="space-y-1">
                    <div class="flex items-center gap-2">
                        <Checkbox id="status_is_closed" v-model="form.is_closed" />
                        <Label for="status_is_closed" class="font-normal">Abgeschlossen</Label>
                    </div>
                    <p class="text-xs text-gray-500">
                        Punkte mit diesem Status erscheinen auf der Karte abgeschwächt und lassen sich dort mit „Nur aktuelle“ ausblenden.
                    </p>
                    <p v-if="form.errors.is_closed" class="text-sm text-red-500">{{ form.errors.is_closed }}</p>
                </div>

                <DialogFooter>
                    <Button type="button" variant="outline" @click="open = false">Abbrechen</Button>
                    <Button type="submit" :disabled="form.processing">{{ status ? 'Speichern' : 'Anlegen' }}</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
