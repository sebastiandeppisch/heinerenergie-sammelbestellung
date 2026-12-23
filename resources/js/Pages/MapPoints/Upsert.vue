<script setup lang="ts">
import FormFieldInputRenderer from '@/components/FormBuilder/FormFieldInputRenderer.vue';
import MapPointCharacteristicBadge from '@/components/MapPointCharacteristics/MapPointCharacteristicBadge.vue';
import MapPointConsentCard from '@/components/MapPointConsentCard.vue';
import MapPointFieldList from '@/components/MapPointFieldList.vue';
import MapPointImageInput from '@/components/MapPointImageInput.vue';
import PageHeader from '@/components/PageHeader.vue';
import PinLocationMap from '@/components/PinLocationMap.vue';
import { Badge } from '@/shadcn/components/ui/badge';
import { Button } from '@/shadcn/components/ui/button';
import { Card, CardContent, CardFooter, CardHeader, CardTitle } from '@/shadcn/components/ui/card';
import { Checkbox } from '@/shadcn/components/ui/checkbox';
import { Input } from '@/shadcn/components/ui/input';
import { Label } from '@/shadcn/components/ui/label';
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/shadcn/components/ui/select';
import { Switch } from '@/shadcn/components/ui/switch';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/shadcn/components/ui/table';
import { Textarea } from '@/shadcn/components/ui/textarea';
import type { CustomPageProps } from '@/types/pageProps';
import { flattenCategoryTree } from '@/utils/categoryTree';
import { router, setLayoutProps, useForm, usePage } from '@inertiajs/vue3';
import { Lock } from '@lucide/vue';
import axios from 'axios';
import { computed, ref, watch } from 'vue';
import { route } from 'ziggy-js';

const props = defineProps<{
    mapPoint?: App.Data.MapPointData;
    /** Only when editing. */
    consent?: App.Data.MapPointConsentInfoData;
    categories?: Array<App.Data.MapPointCategoryData>;
    groups: Array<App.Data.GroupBaseData>;
    usableCategoryIdsByGroup: Record<string, Array<string>>;
    /** The fields of each category including the inherited ones, keyed by category id. */
    fieldsByCategory: Record<string, Array<App.Data.FormFieldData>>;
    publicFieldIds: Array<string>;
    /** All characteristics the categories offer. */
    characteristics: Array<App.Data.MapPointCharacteristicData>;
    /** The characteristics points of each category can have: those of the category and of its parents, keyed by category id. */
    characteristicIdsByCategory: Record<string, Array<string>>;
    fieldsByCharacteristic: Record<string, Array<App.Data.FormFieldData>>;
    statuses: Array<App.Data.MapPointStatusData>;
    /** The statuses points of each category can have, keyed by category id. */
    statusIdsByCategory: Record<string, Array<string>>;
    defaultStatusIdByCategory: Record<string, string | null>;
    contactRequests?: Array<App.Data.MapPointContactRequestData>;
}>();

const isEditing = !!props.mapPoint;

setLayoutProps({
    breadcrumbs: [{ title: 'Kartenpunkte', href: route('mappoints.index') }, { title: isEditing ? 'Bearbeiten' : 'Neu' }],
});

const page = usePage<CustomPageProps>();

const defaultMapPoint: App.Data.MapPointData = {
    id: '',
    title: '',
    description: '',
    coordinate: { lat: 0, lng: 0 },
    published: false,
    userReadablePointableType: '',
    created_at: '',
    /** New points default to the initiative the admin is currently acting for. */
    group_id: page.props.auth.currentGroup?.id ?? props.groups[0]?.id ?? '',
    category_id: null,
    location: null,
    fields: [],
    former_fields: [],
    characteristics: [],
    contact_email: null,
    contact_enabled: false,
    contact_email_verified_at: null,
    status: null,
};

const initialPoint = props.mapPoint || defaultMapPoint;

type FieldValue = App.Data.MapPointFieldValueData['value'] | Array<string | File>;

/** Image fields hold the file names of their images, which keep them when saving. */
function initialValue(field: App.Data.MapPointFieldValueData): FieldValue {
    return field.type === 'image' ? field.images.map((image) => image.name) : field.value;
}

const form = useForm<
    App.Data.MapPointData & { field_values: Record<string, FieldValue>; characteristic_ids: Array<string>; status_id: string | null }
>({
    ...initialPoint,
    /** Keyed by field id. Values of fields the chosen category and characteristics do not have are ignored by the server. */
    field_values: Object.fromEntries(
        initialPoint.fields.filter((field) => field.field_id !== null).map((field) => [field.field_id!, initialValue(field)]),
    ),
    characteristic_ids: initialPoint.characteristics.map((characteristic) => characteristic.id),
    status_id: initialPoint.status?.id ?? null,
});

function imageEntries(fieldId: string): Array<string | File> {
    const value = form.field_values[fieldId];
    return Array.isArray(value) ? value : [];
}

function storedImages(fieldId: string): Array<App.Data.ImageData> {
    return initialPoint.fields.find((field) => field.field_id === fieldId)?.images ?? [];
}

const categoryFields = computed(() => (form.category_id ? (props.fieldsByCategory[form.category_id] ?? []) : []));

const selectableCharacteristics = computed(() => {
    const selectableIds = form.category_id ? (props.characteristicIdsByCategory[form.category_id] ?? []) : [];

    return props.characteristics.filter((characteristic) => selectableIds.includes(characteristic.id));
});

/** The chosen characteristics with fields, in the order of the selection list. */
const chosenCharacteristicsWithFields = computed(() =>
    selectableCharacteristics.value.filter(
        (characteristic) => form.characteristic_ids.includes(characteristic.id) && (props.fieldsByCharacteristic[characteristic.id] ?? []).length > 0,
    ),
);

function setCharacteristic(characteristicId: string, isChosen: boolean | 'indeterminate') {
    form.characteristic_ids =
        isChosen === true ? [...form.characteristic_ids, characteristicId] : form.characteristic_ids.filter((id) => id !== characteristicId);
}

const selectableStatuses = computed(() => {
    const selectableIds = form.category_id ? (props.statusIdsByCategory[form.category_id] ?? []) : [];

    return props.statuses.filter((status) => selectableIds.includes(status.id));
});

/** Reka's select cannot hold null, so „no status“ gets its own value. */
const NO_STATUS = 'none';

const statusSelection = computed({
    get: () => form.status_id ?? NO_STATUS,
    set: (value: string) => {
        form.status_id = value === NO_STATUS ? null : value;
    },
});

/** Like on the server, a status the new category does not offer is replaced by its default. */
watch(
    () => form.category_id,
    (categoryId) => {
        if (!selectableStatuses.value.some((status) => status.id === form.status_id)) {
            form.status_id = categoryId ? (props.defaultStatusIdByCategory[categoryId] ?? null) : null;
        }
    },
);

/** A point can only keep the characteristics its new category offers. */
watch(
    () => form.category_id,
    () => {
        form.characteristic_ids = form.characteristic_ids.filter((id) =>
            selectableCharacteristics.value.some((characteristic) => characteristic.id === id),
        );
    },
);

/** Errors of single images are reported for the field. */
function fieldError(fieldId: string): string | undefined {
    const errors = form.errors as Record<string, string>;
    const key = Object.keys(errors).find((key) => key === `field_values.${fieldId}` || key.startsWith(`field_values.${fieldId}.`));

    return key ? errors[key] : undefined;
}

/** Only categories of the selected initiative and its parent initiatives can be assigned. */
const availableCategories = computed(() => {
    const usableCategoryIds = props.usableCategoryIdsByGroup[form.group_id] ?? [];

    return (props.categories ?? []).filter((category) => usableCategoryIds.includes(category.id));
});

const availableCategoryEntries = computed(() => flattenCategoryTree(availableCategories.value));

watch(
    () => form.group_id,
    () => {
        if (form.category_id !== null && !availableCategories.value.some((category) => category.id === form.category_id)) {
            form.category_id = null;
        }
    },
);

const isFetchingLocation = ref(false);

const locationInput = computed({
    get: () => form.location ?? '',
    set: (value: string) => {
        form.location = value;
    },
});

const locationError = ref<string | null>(null);

/** With a given consent the location is public only if the person consented to it. Then a loaded address would be public too. */
const locationConsent = computed<'public' | 'private' | null>(() => {
    if (props.consent?.public_consent !== 'given') {
        return null;
    }

    return props.consent.location_consented ? 'public' : 'private';
});
const confirmingLocationFetch = ref(false);

function requestLocationFetch() {
    if (locationConsent.value === 'public' && !confirmingLocationFetch.value) {
        confirmingLocationFetch.value = true;

        return;
    }

    confirmingLocationFetch.value = false;
    fetchLocation();
}

async function fetchLocation() {
    isFetchingLocation.value = true;
    locationError.value = null;

    try {
        const response = await axios.get(route('api.map.reverse-search'), {
            params: { lat: form.coordinate.lat, lng: form.coordinate.lng },
        });

        if (response.data.location) {
            form.location = response.data.location;
        } else {
            locationError.value = 'Zu dieser Position ist keine Adresse bekannt. Bitte beschreibe den Ort selbst.';
        }
    } catch {
        // The pin is already set, so the point stays usable. Only the
        // convenience of a prefilled address is lost.
        locationError.value = 'Die Adresse konnte nicht geladen werden. Bitte beschreibe den Ort selbst.';
    } finally {
        isFetchingLocation.value = false;
    }
}

watch(
    () => form.coordinate,
    () => {
        if (!form.location && locationConsent.value !== 'public') {
            fetchLocation();
        }
    },
    { deep: true },
);

const contactEmailInput = computed({
    get: () => form.contact_email ?? '',
    set: (value: string) => {
        form.contact_email = value === '' ? null : value;
    },
});

const contactEmailSaved = computed(() => props.mapPoint?.contact_email !== null && props.mapPoint?.contact_email === form.contact_email);

/** The person confirms the address by using the manage link, e.g. by switching contact requests on. */
function sendEditLink() {
    router.post(route('mappoints.send-edit-link', props.mapPoint!.id), {}, { preserveScroll: true });
}

const contactRequestStatusLabels: Record<App.Data.MapPointContactRequestData['status'], string> = {
    forwarded: 'Weitergeleitet',
    confirmed: 'Bestätigt, nicht weitergeleitet',
    expired: 'Nicht bestätigt (abgelaufen)',
    pending: 'Wartet auf Bestätigung',
};

function formatDate(date: string) {
    return new Date(date).toLocaleString('de-DE', { dateStyle: 'short', timeStyle: 'short' });
}

/**
 * Uploads are sent as multipart form data, which drops empty lists. They are sent as empty values instead, so
 * removing all images or unchecking all boxes still clears the field. PHP only parses multipart bodies of POST
 * requests, so updates with uploads are sent as POST with the method spoofed.
 */
function submit() {
    const hasUploads = Object.values(form.field_values).some((value) => Array.isArray(value) && value.some((entry) => entry instanceof File));
    const spoofsPut = isEditing && hasUploads;

    form.transform(
        ({
            fields: _fields,
            former_fields: _formerFields,
            characteristics: _characteristics,
            status: _status,
            field_values,
            characteristic_ids,
            ...data
        }) => ({
            ...data,
            ...(spoofsPut ? { _method: 'put' } : {}),
            // Form data leaves out empty lists, the server reads an empty string as no characteristics.
            characteristic_ids: characteristic_ids.length === 0 ? '' : characteristic_ids,
            field_values: Object.fromEntries(
                Object.entries(field_values).map(([id, value]) => [id, Array.isArray(value) && value.length === 0 ? '' : value]),
            ),
        }),
    );

    if (!isEditing) {
        form.post(route('mappoints.store'));
    } else if (spoofsPut) {
        form.post(route('mappoints.update', props.mapPoint!.id));
    } else {
        form.put(route('mappoints.update', props.mapPoint!.id));
    }
}

const errors: Record<string, string> = form.errors;
</script>

<template>
    <div class="mx-auto w-full max-w-3xl">
        <PageHeader :title="isEditing ? 'Kartenpunkt bearbeiten' : 'Neuen Kartenpunkt erstellen'" />

        <Card>
            <form @submit.prevent="submit">
                <CardContent class="space-y-4">
                    <div class="space-y-2">
                        <Label for="title">Titel</Label>
                        <Input id="title" v-model="form.title" required />
                        <p v-if="errors.title" class="text-sm text-red-500">{{ errors.title }}</p>
                    </div>

                    <div class="space-y-2">
                        <Label for="description">Beschreibung</Label>
                        <Textarea id="description" v-model="form.description" rows="4" />
                        <p v-if="errors.description" class="text-sm text-red-500">{{ errors.description }}</p>
                    </div>

                    <div class="space-y-2">
                        <Label for="coordinate">Position auf der Karte</Label>
                        <PinLocationMap v-model="form.coordinate" />
                        <p v-if="errors.coordinate" class="text-sm text-red-500">{{ errors.coordinate }}</p>
                    </div>

                    <div class="space-y-2">
                        <Label for="location">Ort</Label>
                        <div class="flex gap-2">
                            <Input id="location" v-model="locationInput" placeholder="Adresse" />
                            <Button type="button" variant="outline" :disabled="isFetchingLocation" @click="requestLocationFetch">
                                {{ isFetchingLocation ? 'Lädt...' : confirmingLocationFetch ? 'Trotzdem laden' : 'Adresse laden' }}
                            </Button>
                        </div>
                        <p v-if="confirmingLocationFetch" class="text-sm text-amber-600" data-test="location-fetch-warning">
                            Die Person hat eingewilligt, dass ihre Ortsbeschreibung öffentlich ist. Eine geladene Adresse ersetzt sie und erscheint
                            ebenfalls auf der Karte.
                        </p>
                        <p v-else-if="locationConsent === 'public'" class="text-xs text-gray-500" data-test="location-consent-public">
                            Öffentlich: Die Person hat eingewilligt, dass die Ortsbeschreibung auf der Karte erscheint.
                        </p>
                        <p
                            v-else-if="locationConsent === 'private'"
                            class="flex items-center gap-1 text-xs text-gray-500"
                            data-test="location-consent-private"
                        >
                            <Lock class="h-3 w-3" /> Nicht öffentlich: Die Person hat der Ortsbeschreibung nicht zugestimmt.
                        </p>
                        <p v-if="errors.location" class="text-sm text-red-500">{{ errors.location }}</p>
                        <p v-if="locationError" class="text-sm text-amber-600">{{ locationError }}</p>
                        <p class="text-xs text-gray-500">
                            Wird beim Setzen der Position automatisch per Geocoding vorbefüllt, kann aber frei angepasst werden.
                        </p>
                    </div>

                    <div class="space-y-2">
                        <Label for="group_id">Initiative</Label>
                        <Select id="group_id" v-model="form.group_id">
                            <SelectTrigger>
                                <SelectValue placeholder="Wähle eine Initiative aus" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem v-for="group in groups" :key="group.id" :value="group.id">
                                    {{ group.name }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p v-if="errors.group_id" class="text-sm text-red-500">{{ errors.group_id }}</p>
                        <p class="text-xs text-gray-500">Der Punkt ist für diese Initiative und alle übergeordneten Initiativen sichtbar.</p>
                    </div>

                    <div class="space-y-2">
                        <Label for="category">Kategorie</Label>
                        <Select v-model="form.category_id">
                            <SelectTrigger>
                                <SelectValue placeholder="Kategorie wählen (optional)" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="{ category, depth } in availableCategoryEntries"
                                    :key="category.id"
                                    :value="category.id"
                                    :style="{ paddingLeft: `${0.5 + depth * 1.25}rem` }"
                                >
                                    <div class="flex items-center gap-2">
                                        <div v-if="category.marker_image_path" class="h-4 w-4 flex-shrink-0">
                                            <img :src="category.marker_image_path" :alt="category.name" class="h-full w-full object-contain" />
                                        </div>
                                        <span>{{ category.name }}</span>
                                    </div>
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <p v-if="errors.category_id" class="text-sm text-red-500">{{ errors.category_id }}</p>
                    </div>

                    <div v-if="selectableStatuses.length > 0" class="space-y-2">
                        <Label for="status">Status</Label>
                        <Select id="status" v-model="statusSelection">
                            <SelectTrigger data-test="point-status">
                                <SelectValue />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem :value="NO_STATUS">Ohne Status</SelectItem>
                                <SelectItem v-for="status in selectableStatuses" :key="status.id" :value="status.id">{{ status.name }}</SelectItem>
                            </SelectContent>
                        </Select>
                        <p v-if="errors.status_id" class="text-sm text-red-500">{{ errors.status_id }}</p>
                    </div>

                    <div v-if="categoryFields.length > 0" class="space-y-4 rounded-md border p-4" data-test="category-fields">
                        <div>
                            <h3 class="text-sm font-semibold">Zusatzfelder der Kategorie</h3>
                            <p class="text-xs text-gray-500">
                                Alle Angaben sind freiwillig. Felder mit Schloss sind intern und erscheinen nicht auf der öffentlichen Karte.
                            </p>
                        </div>
                        <div v-for="field in categoryFields" :key="field.id" class="space-y-2">
                            <Label :for="`field_${field.id}`" class="flex items-center gap-1">
                                {{ field.label }}
                                <Lock v-if="!publicFieldIds.includes(field.id)" class="h-3 w-3 text-muted-foreground" aria-label="intern" />
                            </Label>
                            <p v-if="field.help_text" class="text-xs text-muted-foreground">{{ field.help_text }}</p>
                            <MapPointImageInput
                                v-if="field.type === 'image'"
                                :model-value="imageEntries(field.id)"
                                @update:model-value="(entries) => (form.field_values[field.id] = entries)"
                                :stored-images="storedImages(field.id)"
                                :max-images="field.max_images"
                                :has-error="!!fieldError(field.id)"
                            />
                            <FormFieldInputRenderer v-else v-model="form.field_values[field.id]" :field="field" :has-error="!!fieldError(field.id)" />
                            <p v-if="fieldError(field.id)" class="text-sm text-red-500">{{ fieldError(field.id) }}</p>
                        </div>
                    </div>

                    <div v-if="selectableCharacteristics.length > 0" class="space-y-2" data-test="point-characteristics">
                        <Label>Maßnahmen</Label>
                        <div class="flex flex-wrap gap-x-4 gap-y-2">
                            <div v-for="characteristic in selectableCharacteristics" :key="characteristic.id" class="flex items-center gap-2">
                                <Checkbox
                                    :id="`characteristic_${characteristic.id}`"
                                    :model-value="form.characteristic_ids.includes(characteristic.id)"
                                    @update:model-value="(checked) => setCharacteristic(characteristic.id, checked)"
                                />
                                <Label :for="`characteristic_${characteristic.id}`" class="font-normal">
                                    <MapPointCharacteristicBadge :characteristic="characteristic" />
                                </Label>
                            </div>
                        </div>
                        <p v-if="errors.characteristic_ids" class="text-sm text-red-500">{{ errors.characteristic_ids }}</p>
                    </div>

                    <div
                        v-for="characteristic in chosenCharacteristicsWithFields"
                        :key="characteristic.id"
                        class="space-y-4 rounded-md border p-4"
                        data-test="characteristic-fields"
                    >
                        <div>
                            <h3 class="text-sm font-semibold">Felder der Maßnahme {{ characteristic.name }}</h3>
                            <p class="text-xs text-gray-500">
                                Alle Angaben sind freiwillig. Felder mit Schloss sind intern und erscheinen nicht auf der öffentlichen Karte.
                            </p>
                        </div>
                        <div v-for="field in fieldsByCharacteristic[characteristic.id]" :key="field.id" class="space-y-2">
                            <Label :for="`field_${field.id}`" class="flex items-center gap-1">
                                {{ field.label }}
                                <Lock v-if="!publicFieldIds.includes(field.id)" class="h-3 w-3 text-muted-foreground" aria-label="intern" />
                            </Label>
                            <p v-if="field.help_text" class="text-xs text-muted-foreground">{{ field.help_text }}</p>
                            <MapPointImageInput
                                v-if="field.type === 'image'"
                                :model-value="imageEntries(field.id)"
                                @update:model-value="(entries) => (form.field_values[field.id] = entries)"
                                :stored-images="storedImages(field.id)"
                                :max-images="field.max_images"
                                :has-error="!!fieldError(field.id)"
                            />
                            <FormFieldInputRenderer v-else v-model="form.field_values[field.id]" :field="field" :has-error="!!fieldError(field.id)" />
                            <p v-if="fieldError(field.id)" class="text-sm text-red-500">{{ fieldError(field.id) }}</p>
                        </div>
                    </div>

                    <div v-if="isEditing && props.mapPoint!.former_fields.length > 0" class="space-y-2 rounded-md border border-dashed p-4">
                        <div>
                            <h3 class="text-sm font-semibold">Frühere Angaben</h3>
                            <p class="text-xs text-gray-500">
                                Diese Felder gehören nicht mehr zur Kategorie oder zu den Maßnahmen des Punkts. Die Werte bleiben erhalten und sind
                                nur hier sichtbar.
                            </p>
                        </div>
                        <MapPointFieldList :fields="props.mapPoint!.former_fields" />
                    </div>

                    <div class="flex items-center space-x-2">
                        <Switch id="published" v-model="form.published" />
                        <Label for="published">Veröffentlicht</Label>
                        <p v-if="errors.published" class="text-sm text-red-500">{{ errors.published }}</p>
                    </div>

                    <div v-if="isEditing">
                        <p class="text-sm text-gray-500">Typ: {{ props.mapPoint!.userReadablePointableType }}</p>
                    </div>

                    <div class="space-y-4 rounded-lg border p-4">
                        <h3 class="font-semibold">Kontakt über die Karte</h3>

                        <div class="space-y-2">
                            <Label for="contact_email">Kontaktadresse</Label>
                            <Input id="contact_email" v-model="contactEmailInput" type="email" placeholder="name@example.org" />
                            <p v-if="errors.contact_email" class="text-sm text-red-500">{{ errors.contact_email }}</p>
                            <p class="text-xs text-gray-500">
                                Wird nie öffentlich angezeigt. Anfragen von der Karte werden an diese Adresse weitergeleitet. Eine hier eingetragene
                                Adresse gilt als bestätigt.
                            </p>
                        </div>

                        <div v-if="contactEmailSaved" class="flex flex-wrap items-center gap-2">
                            <Badge v-if="mapPoint!.contact_email_verified_at" data-test="contact-email-verified">Adresse bestätigt</Badge>
                            <Badge v-else variant="secondary" data-test="contact-email-unverified">Adresse nicht bestätigt</Badge>
                            <Button type="button" variant="outline" size="sm" @click="sendEditLink">Verwaltungslink senden</Button>
                        </div>

                        <div class="flex items-center space-x-2">
                            <Switch id="contact_enabled" v-model="form.contact_enabled" />
                            <Label for="contact_enabled">Kontakt über die Karte erlauben</Label>
                        </div>
                        <p class="text-xs text-gray-500">
                            Der Button „Kontakt aufnehmen“ erscheint nur, wenn der Punkt veröffentlicht ist, Kontakt erlaubt ist und die Adresse
                            bestätigt wurde.
                        </p>
                    </div>
                </CardContent>

                <CardFooter class="flex justify-between">
                    <div></div>
                    <Button type="submit" :disabled="form.processing">
                        {{ isEditing ? 'Kartenpunkt aktualisieren' : 'Kartenpunkt erstellen' }}
                    </Button>
                </CardFooter>
            </form>
        </Card>

        <MapPointConsentCard v-if="isEditing && consent" class="mt-6" :map-point-id="props.mapPoint!.id" :consent="consent" />
        <Card v-if="isEditing" class="mt-6">
            <CardHeader>
                <CardTitle>Kontaktanfragen</CardTitle>
            </CardHeader>
            <CardContent>
                <p v-if="!contactRequests || contactRequests.length === 0" class="text-sm text-gray-500">Noch keine Kontaktanfragen.</p>
                <Table v-else>
                    <TableHeader>
                        <TableRow>
                            <TableHead>Datum</TableHead>
                            <TableHead>Absender:in</TableHead>
                            <TableHead>Status</TableHead>
                            <TableHead>Nachricht</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="contactRequest in contactRequests" :key="contactRequest.id">
                            <TableCell class="whitespace-nowrap">{{ formatDate(contactRequest.created_at) }}</TableCell>
                            <TableCell>
                                <div>{{ contactRequest.sender_name }}</div>
                                <div class="text-xs text-gray-500">{{ contactRequest.sender_email }}</div>
                            </TableCell>
                            <TableCell>{{ contactRequestStatusLabels[contactRequest.status] }}</TableCell>
                            <TableCell class="max-w-md whitespace-pre-wrap">{{ contactRequest.message }}</TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
                <p class="mt-4 text-xs text-gray-500">Anfragen werden nach Ablauf der Aufbewahrungsfrist automatisch gelöscht.</p>
            </CardContent>
        </Card>
    </div>
</template>
