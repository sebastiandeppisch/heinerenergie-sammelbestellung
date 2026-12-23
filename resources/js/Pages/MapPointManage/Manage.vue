<script setup lang="ts">
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Badge } from '@/shadcn/components/ui/badge';
import { Button } from '@/shadcn/components/ui/button';
import Card from '@/shadcn/components/ui/card/Card.vue';
import CardContent from '@/shadcn/components/ui/card/CardContent.vue';
import { Checkbox } from '@/shadcn/components/ui/checkbox';
import { Label } from '@/shadcn/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/shadcn/components/ui/select';
import type { CustomPageProps } from '@/types/pageProps';
import { Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';
import { route } from 'ziggy-js';

defineOptions({
    layout: PublicLayout,
});

const props = defineProps<{
    token: string;
    mapPoint: App.Data.MapPointManageData;
    /** Only a link from our mail proves the address, a link from the page after submitting does not. It is kept on the page. */
    proof: string | null;
}>();

const params = computed(() => (props.proof ? { token: props.token, nachweis: props.proof } : { token: props.token }));

const page = usePage<CustomPageProps>();
const success = computed(() => page.props.flashMessages?.success ?? null);

const form = useForm({
    show: props.mapPoint.public_consent === 'given',
    details: props.mapPoint.shows_details,
});

const statusForm = useForm({ status_id: props.mapPoint.status_id });

function saveStatus() {
    statusForm.put(route('map-point.manage.status', params.value), { preserveScroll: true });
}

const confirmingDelete = ref(false);

function updateShow(checked: boolean | 'indeterminate') {
    form.show = checked === true;

    if (!form.show) {
        form.details = false;
    }
}

function save() {
    form.put(route('map-point.manage.consent', params.value), { preserveScroll: true });
}

function setContact(enabled: boolean) {
    router.put(route('map-point.manage.contact', params.value), { enabled }, { preserveScroll: true });
}

function revoke() {
    router.post(route('map-point.manage.revoke', params.value), {}, { preserveScroll: true });
}

function destroy() {
    router.delete(route('map-point.manage.destroy', params.value));
}
</script>

<template>
    <div class="flex flex-col items-center justify-center">
        <Card class="w-full max-w-200">
            <CardContent class="flex flex-col gap-6">
                <div class="flex flex-col gap-1">
                    <h1 class="text-xl font-semibold">{{ mapPoint.title }}</h1>
                    <p v-if="mapPoint.category" class="text-sm text-muted-foreground">
                        {{ mapPoint.category
                        }}<template v-if="mapPoint.characteristics.length > 0"> · {{ mapPoint.characteristics.join(', ') }}</template>
                    </p>
                    <p v-if="mapPoint.description" class="mt-2 text-sm whitespace-pre-line">{{ mapPoint.description }}</p>
                    <p v-if="mapPoint.location" class="text-sm text-muted-foreground">Ortsbeschreibung: {{ mapPoint.location }}</p>
                </div>

                <p v-if="success" class="rounded-md border border-green-200 bg-green-50 p-3 text-sm text-green-800" data-test="manage-success">
                    {{ success }}
                </p>

                <section v-if="mapPoint.follow_up_button_text" class="flex flex-col gap-3 rounded-md border p-4" data-test="manage-follow-up">
                    <h2 class="font-semibold">Angaben ergänzen</h2>
                    <p class="text-sm">Erzähl mehr über deinen Eintrag, z. B. mit Fotos. Was du schon eingetragen hast, siehst du im Formular.</p>
                    <div>
                        <Button as-child>
                            <Link :href="route('map-point.manage.follow-up', params)">{{ mapPoint.follow_up_button_text }}</Link>
                        </Button>
                    </div>
                </section>

                <form
                    v-if="mapPoint.statuses.length > 0"
                    class="flex flex-col gap-3 rounded-md border p-4"
                    data-test="manage-status"
                    @submit.prevent="saveStatus"
                >
                    <h2 class="font-semibold">Status</h2>
                    <Label for="manage-status" class="text-sm font-normal">Wie steht es gerade um deinen Eintrag? Die Karte zeigt den Status.</Label>
                    <Select v-model="statusForm.status_id">
                        <SelectTrigger id="manage-status" class="w-full sm:w-72" data-test="manage-status-select">
                            <SelectValue placeholder="Status wählen" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem v-for="status in mapPoint.statuses" :key="status.id" :value="status.id">{{ status.name }}</SelectItem>
                        </SelectContent>
                    </Select>
                    <p v-if="statusForm.errors.status_id" class="text-sm text-red-500">{{ statusForm.errors.status_id }}</p>
                    <div>
                        <Button type="submit" :disabled="statusForm.processing || statusForm.status_id === null">Status speichern</Button>
                    </div>
                </form>

                <section class="flex flex-col gap-2">
                    <h2 class="font-semibold">Was ist öffentlich?</h2>
                    <div class="flex items-center gap-2">
                        <Badge :variant="mapPoint.public_consent === 'refused' ? 'destructive' : 'default'" data-test="manage-consent-status">
                            Einwilligung: {{ mapPoint.public_consent_label }}
                        </Badge>
                        <span v-if="!mapPoint.published && mapPoint.public_consent !== 'refused'" class="text-sm text-muted-foreground">
                            Noch nicht freigegeben, der Eintrag erscheint erst nach unserer Prüfung.
                        </span>
                    </div>
                    <p v-if="mapPoint.public_consent === 'given'" class="text-sm">
                        Gezeigt werden: {{ mapPoint.consented_labels.join(', ') }}. Ohne Titel erscheint der Name der Kategorie.
                    </p>
                    <p v-else-if="mapPoint.public_consent === 'refused'" class="text-sm">Dein Eintrag wird nicht öffentlich angezeigt.</p>
                </section>

                <form class="flex flex-col gap-3 rounded-md border p-4" @submit.prevent="save">
                    <h2 class="font-semibold">Auswahl ändern</h2>
                    <div class="flex items-start gap-2">
                        <Checkbox id="manage-show" :model-value="form.show" @update:model-value="updateShow" />
                        <Label for="manage-show" class="text-sm font-normal">Meinen Eintrag auf der Karte zeigen</Label>
                    </div>
                    <div v-if="form.show" class="ml-6 flex items-start gap-2">
                        <Checkbox
                            id="manage-details"
                            :model-value="form.details"
                            @update:model-value="(checked) => (form.details = checked === true)"
                        />
                        <Label for="manage-details" class="text-sm font-normal"
                            >zusätzlich diese Angaben zeigen: {{ mapPoint.offered_labels.join(', ') }}</Label
                        >
                    </div>
                    <p v-if="form.show" class="text-sm text-muted-foreground" data-test="manage-consent-text">
                        {{ form.details ? mapPoint.details_text : mapPoint.point_text }}
                    </p>
                    <div>
                        <Button type="submit" :disabled="form.processing">Auswahl speichern</Button>
                    </div>
                </form>

                <section v-if="mapPoint.has_contact_email" class="flex flex-col gap-3 rounded-md border p-4" data-test="manage-contact">
                    <h2 class="font-semibold">Kontaktanfragen</h2>
                    <template v-if="mapPoint.contact_enabled && mapPoint.contact_email_confirmed">
                        <p class="text-sm">
                            Besucher:innen der Karte können dir schreiben. Wir leiten die Nachrichten an deine E-Mail-Adresse weiter, ohne sie zu
                            zeigen.
                        </p>
                        <div>
                            <Button variant="outline" @click="setContact(false)">Kontaktanfragen ausschalten</Button>
                        </div>
                    </template>
                    <template v-else>
                        <p class="text-sm">
                            <template v-if="mapPoint.contact_enabled"
                                >Du hast Kontaktanfragen gewünscht, sie sind aber noch nicht freigeschaltet.</template
                            >
                            <template v-else>Kontaktanfragen über die Karte sind ausgeschaltet.</template>
                            Eingeschaltet können dir Besucher:innen der Karte schreiben, ohne deine Adresse zu sehen.
                        </p>
                        <p
                            v-if="!proof && !mapPoint.contact_email_confirmed"
                            class="text-sm text-muted-foreground"
                            data-test="manage-contact-needs-mail"
                        >
                            Freigeschaltet werden Kontaktanfragen, sobald du den Link aus unserer E-Mail öffnest. So wissen wir, dass die Adresse dir
                            gehört.
                        </p>
                        <div>
                            <Button @click="setContact(true)">Kontaktanfragen einschalten</Button>
                        </div>
                    </template>
                </section>

                <section class="flex flex-col gap-3 rounded-md border p-4">
                    <h2 class="font-semibold">Widerrufen oder löschen</h2>
                    <p class="text-sm text-muted-foreground">
                        Nach dem Widerruf erscheint dein Eintrag nicht mehr auf der Karte, bleibt aber bei uns gespeichert.
                        <template v-if="mapPoint.has_advice">
                            Beim Löschen entfernen wir den Eintrag und seine Bilder endgültig. Deine Beratungsanfrage bleibt davon unberührt.
                        </template>
                        <template v-else>Beim Löschen entfernen wir den Eintrag, seine Bilder und deine Angaben aus dem Formular endgültig.</template>
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <Button v-if="mapPoint.public_consent !== 'refused'" variant="outline" @click="revoke">Einwilligung widerrufen</Button>
                        <Button v-if="!confirmingDelete" variant="destructive" @click="confirmingDelete = true">Eintrag löschen</Button>
                        <template v-else>
                            <Button variant="destructive" data-test="manage-delete-confirm" @click="destroy">Ja, endgültig löschen</Button>
                            <Button variant="outline" @click="confirmingDelete = false">Abbrechen</Button>
                        </template>
                    </div>
                </section>
            </CardContent>
        </Card>
    </div>
</template>
