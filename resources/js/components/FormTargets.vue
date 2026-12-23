<script setup lang="ts">
import MapPointCategoryMapping from '@/components/MapPointCategoryMapping.vue';
import { Badge } from '@/shadcn/components/ui/badge';
import { Card, CardContent } from '@/shadcn/components/ui/card';
import { Checkbox } from '@/shadcn/components/ui/checkbox';
import { FormItem } from '@/shadcn/components/ui/form';
import { Input } from '@/shadcn/components/ui/input';
import { Label } from '@/shadcn/components/ui/label';
import { Select } from '@/shadcn/components/ui/select';
import SelectContent from '@/shadcn/components/ui/select/SelectContent.vue';
import SelectItem from '@/shadcn/components/ui/select/SelectItem.vue';
import SelectTrigger from '@/shadcn/components/ui/select/SelectTrigger.vue';
import SelectValue from '@/shadcn/components/ui/select/SelectValue.vue';
import { Textarea } from '@/shadcn/components/ui/textarea';
import { AlertTriangle, CheckCircle, XCircle } from '@lucide/vue';
import { computed } from 'vue';
type FormDefinitionData = App.Data.FormDefinitionData;

const formDefinition = defineModel<FormDefinitionData>('formDefinition', { required: true });

const props = withDefaults(
    defineProps<{
        /** The categories map points of this form can be created in. */
        mapPointCategories?: Array<App.Data.MapPointCategoryData>;
        mapPointFieldsByCategory?: Record<string, Array<App.Data.FormFieldData>>;
        mapPointFieldSourceTypes?: Partial<Record<App.Enums.FieldType, Array<App.Enums.FieldType>>>;
        mapPointCharacteristics?: Array<App.Data.MapPointCharacteristicData>;
        mapPointCharacteristicIdsByCategory?: Record<string, Array<string>>;
        mapPointFieldsByCharacteristic?: Record<string, Array<App.Data.FormFieldData>>;
        mapPointStatuses?: Array<App.Data.MapPointStatusData>;
        mapPointStatusIdsByCategory?: Record<string, Array<string>>;
        /** The forms of the initiative that add to existing points, the candidates for the follow-up form. */
        mapPointFollowUpForms?: Array<App.Data.MapPointFollowUpFormData>;
    }>(),
    {
        mapPointFollowUpForms: () => [],
        mapPointCharacteristics: () => [],
        mapPointCharacteristicIdsByCategory: () => ({}),
        mapPointFieldsByCharacteristic: () => ({}),
        mapPointStatuses: () => [],
        mapPointStatusIdsByCategory: () => ({}),
        mapPointCategories: () => [],
        mapPointFieldsByCategory: () => ({}),
        mapPointFieldSourceTypes: () => ({}),
    },
);

/**
 * Mirrors the label of each mapping select below, so a field named as missing is
 * the one the user then goes looking for.
 */
const mappingLabels: Record<string, string> = {
    first_name_field_id: 'Vorname',
    last_name_field_id: 'Nachname',
    address_field_id: 'Adresse',
    email_field_id: 'E-Mail',
    phone_field_id: 'Telefon',
    advice_type_field_id: 'Beratungstyp',
    advice_type_home_option_value: 'Option für „Vor Ort“',
    advice_type_virtual_option_value: 'Option für „Virtuell“',
    title_field_id: 'Titel',
    description_field_id: 'Beschreibung',
    coordinate_field_id: 'Koordinaten',
    contact_email_field_id: 'Kontaktadresse',
    contact_enabled_field_id: 'Kontakt erlauben',
    consent_point_text: 'Einwilligungstext für den Eintrag',
    consent_point_text_without_fields: 'Einwilligungstext für den Eintrag ohne {felder}, er listet keine Angaben',
    location_field_max_length: 'Maximale Länge des Ortsbeschreibung-Felds (höchstens 255 Zeichen)',
    consent_text: 'Einwilligungstext für Eintrag und Angaben',
    category_id: 'Kategorie der Kartenpunkte',
};

function labelFor(field: string): string {
    return mappingLabels[field] ?? field;
}

// Validation helpers for targets
const adviceValidation = computed(() => {
    const mapping = formDefinition.value.advice_mapping;
    if (!mapping?.enabled) return { status: 'disabled', missing: [], warnings: [] };

    const required = ['first_name_field_id', 'last_name_field_id', 'address_field_id', 'email_field_id', 'phone_field_id'] as const;

    // Check if advice type is configured (either direct or via field)
    const hasAdviceType = mapping.advice_type_direct !== null && mapping.advice_type_direct !== undefined;
    const hasAdviceTypeField = mapping.advice_type_field_id !== null && mapping.advice_type_field_id !== undefined;

    const missing: string[] = required.filter((field) => !mapping[field]);

    // Add advice type validation
    if (!hasAdviceType && !hasAdviceTypeField) {
        missing.push('advice_type_field_id');
    } else if (hasAdviceTypeField && !hasAdviceType) {
        if (!mapping.advice_type_home_option_value) {
            missing.push('advice_type_home_option_value');
        }
        if (!mapping.advice_type_virtual_option_value) {
            missing.push('advice_type_virtual_option_value');
        }
    }

    const warnings: string[] = [];

    // Type validation
    if (mapping.email_field_id) {
        const field = formDefinition.value.fields.find((f: any) => f.id === mapping.email_field_id);
        if (field && field.type !== 'email') warnings.push('E-Mail Feld sollte vom Typ "email" sein');
    }

    if (mapping.address_field_id) {
        const field = formDefinition.value.fields.find((f: any) => f.id === mapping.address_field_id);
        if (field && field.type !== 'address') warnings.push('Adresse Feld sollte vom Typ "address" sein');
    }

    if (mapping.phone_field_id) {
        const field = formDefinition.value.fields.find((f: any) => f.id === mapping.phone_field_id);
        if (field && field.type !== 'phone') warnings.push('Telefon Feld sollte vom Typ "phone" sein');
    }

    return {
        status: missing.length === 0 ? 'complete' : 'incomplete',
        missing,
        warnings,
    };
});

const mapPointValidation = computed(() => {
    const mapping = formDefinition.value.map_point_mapping;
    if (!mapping?.enabled) return { status: 'disabled', missing: [], warnings: [] };

    if (mapping.mode === 'update') {
        const missing = mapping.category_id ? [] : ['category_id'];

        return { status: missing.length === 0 ? 'complete' : 'incomplete', missing, warnings: [] as string[] };
    }

    const required = ['title_field_id', 'description_field_id', 'coordinate_field_id', 'consent_point_text', 'consent_text'] as const;
    const missing: string[] = required.filter((field) => !mapping[field]?.trim());

    const warnings: string[] = [];

    // Type validation
    if (mapping.coordinate_field_id) {
        const field = formDefinition.value.fields.find((f: any) => f.id === mapping.coordinate_field_id);
        if (field && field.type !== 'geo_coordinate') warnings.push('Koordinaten Feld sollte vom Typ "geo_coordinate" sein');
    }

    if (mapping.consent_point_text?.includes('{felder}')) {
        missing.push('consent_point_text_without_fields');
    }

    if (mapping.consent_text && !mapping.consent_text.includes('{felder}')) {
        warnings.push('Der Text für Eintrag und Angaben nennt die Angaben nicht. Füge {felder} ein, damit die Person sieht, was öffentlich wird.');
    }

    if (
        (mapping.consent_point_text && !mapping.consent_point_text.includes('{widerruf}')) ||
        (mapping.consent_text && !mapping.consent_text.includes('{widerruf}'))
    ) {
        warnings.push('Ein Einwilligungstext sagt nicht, wie man widerruft. Füge {widerruf} ein.');
    }

    if (!mapping.contact_email_field_id) {
        warnings.push('Ohne E-Mail-Feld können Teilnehmende ihren Eintrag nicht selbst verwalten oder widerrufen.');
    }

    if (mapping.location_field_id) {
        const field = formDefinition.value.fields.find((f: any) => f.id === mapping.location_field_id);
        if (field && !['text', 'textarea'].includes(field.type)) warnings.push('Ortsbeschreibung Feld sollte vom Typ "text" oder "textarea" sein');
        if (field && !(field.max_length && field.max_length <= 255)) missing.push('location_field_max_length');
    }

    if (mapping.contact_enabled_field_id && !mapping.contact_email_field_id) {
        warnings.push('Ohne Kontaktadresse-Feld hat „Kontakt erlauben“ keine Wirkung');
    }

    return {
        status: missing.length === 0 ? 'complete' : 'incomplete',
        missing,
        warnings,
    };
});

// Filter fields by type for dropdowns
const textFields = computed(() => formDefinition.value.fields.filter((f: any) => f.type === 'text'));
const emailFields = computed(() => formDefinition.value.fields.filter((f: any) => f.type === 'email'));
const phoneFields = computed(() => formDefinition.value.fields.filter((f: any) => f.type === 'phone'));
const addressFields = computed(() => formDefinition.value.fields.filter((f: any) => f.type === 'address'));
const geoCoordinateFields = computed(() => formDefinition.value.fields.filter((f: any) => f.type === 'geo_coordinate'));
const textareaFields = computed(() => formDefinition.value.fields.filter((f: any) => f.type === 'textarea'));
const locationFields = computed(() => formDefinition.value.fields.filter((f: any) => ['text', 'textarea'].includes(f.type)));
const singleOptionCheckboxFields = computed(() =>
    formDefinition.value.fields.filter((f: any) => f.type === 'checkbox' && (f.options?.length ?? 0) === 1),
);
const selectFields = computed(() => formDefinition.value.fields.filter((f: any) => ['select', 'radio'].includes(f.type)));
const singleCheckboxFields = computed(() => formDefinition.value.fields.filter((f) => f.type === 'checkbox' && f.options.length === 1));

const NO_CONDITION = 'none';
const NO_FOLLOW_UP = 'none';

const isFollowUpMode = computed(() => formDefinition.value.map_point_mapping?.mode === 'update');

const mapPointMode = computed({
    get: () => formDefinition.value.map_point_mapping?.mode ?? 'create',
    set: (mode: App.Enums.MapPointTargetMode) => {
        const mapping = formDefinition.value.map_point_mapping;
        if (!mapping) return;

        mapping.mode = mode;
        // A follow-up form only writes fields and characteristics, the mappings for creating a point no longer apply.
        mapping.title_field_id = null;
        mapping.description_field_id = null;
        mapping.coordinate_field_id = null;
        mapping.contact_email_field_id = null;
        mapping.contact_enabled_field_id = null;
        mapping.location_field_id = null;
        mapping.subcategory_field_id = null;
        mapping.subcategory_options = [];
        mapping.status_field_id = null;
        mapping.status_options = [];
        mapping.follow_up_form_definition_id = null;
        mapping.follow_up_button_text = null;
    },
});

/** Only follow-up forms whose fields fit the points of the chosen category. */
const followUpCandidates = computed(() => {
    const categoryId = formDefinition.value.map_point_mapping?.category_id ?? null;

    return props.mapPointFollowUpForms.filter(
        (form) => form.id !== formDefinition.value.id && (categoryId === null ? form.category_id === null : form.category_ids.includes(categoryId)),
    );
});

const followUpSelection = computed({
    get: () => formDefinition.value.map_point_mapping?.follow_up_form_definition_id ?? NO_FOLLOW_UP,
    set: (value: string) => {
        const mapping = formDefinition.value.map_point_mapping;
        if (!mapping) return;

        mapping.follow_up_form_definition_id = value === NO_FOLLOW_UP ? null : value;
        mapping.follow_up_button_text = value === NO_FOLLOW_UP ? null : (mapping.follow_up_button_text ?? 'Erzähl mehr');
    },
});

const adviceConditionValue = computed({
    get: () => formDefinition.value.advice_mapping?.condition_field_id ?? NO_CONDITION,
    set: (value: string) => {
        const mapping = formDefinition.value.advice_mapping;
        if (!mapping) return;

        mapping.condition_field_id = value === NO_CONDITION ? null : value;
    },
});

// Get the options of the selected advice type field
const adviceTypeFieldOptions = computed(() => {
    const mapping = formDefinition.value.advice_mapping;
    if (!mapping?.advice_type_field_id) return [];

    const field = formDefinition.value.fields.find((f: any) => f.id === mapping.advice_type_field_id);
    return field?.options || [];
});

// Computed property for the advice type select value (field ID or direct type)
const adviceTypeSelectValue = computed({
    get: () => {
        const mapping = formDefinition.value.advice_mapping;
        if (!mapping) return null;

        // If direct type is set, return the direct value prefixed with "direct:"
        if (mapping.advice_type_direct !== null && mapping.advice_type_direct !== undefined) {
            return `direct:${mapping.advice_type_direct}`;
        }

        // Otherwise return the field ID
        return mapping.advice_type_field_id || null;
    },
    set: (value: string | null) => {
        const mapping = formDefinition.value.advice_mapping;
        if (!mapping) return;

        if (value && value.startsWith('direct:')) {
            // Direct type selected
            const directValue = value.replace('direct:', '');
            mapping.advice_type_direct = directValue;
            mapping.advice_type_field_id = null;
            // Clear option values when using direct type
            mapping.advice_type_home_option_value = null;
            mapping.advice_type_virtual_option_value = null;
        } else {
            // Field selected
            mapping.advice_type_field_id = value;
            mapping.advice_type_direct = null;
        }
    },
});
</script>

<template>
    <div class="space-y-6">
        <div
            v-if="adviceValidation.status === 'incomplete' || mapPointValidation.status === 'incomplete'"
            class="rounded-md border border-yellow-200 bg-yellow-50 p-4"
        >
            <div class="flex">
                <AlertTriangle class="h-4 w-4 text-yellow-600" />
                <div class="ml-3">
                    <p class="text-sm text-yellow-800">Einige Ziele sind unvollständig konfiguriert. Bitte vervollständige die Zuordnungen.</p>
                </div>
            </div>
        </div>

        <div class="grid gap-6 md:grid-cols-2">
            <!-- Advice Mapping Card -->
            <Card>
                <CardContent class="space-y-4" v-if="formDefinition.advice_mapping !== null">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <h3 class="font-semibold">Beratung erstellen</h3>
                            <Badge
                                data-test="advice-status"
                                :variant="
                                    adviceValidation.status === 'complete'
                                        ? 'default'
                                        : adviceValidation.status === 'incomplete'
                                          ? 'destructive'
                                          : 'secondary'
                                "
                                class="flex items-center gap-1"
                            >
                                <CheckCircle v-if="adviceValidation.status === 'complete'" class="h-3 w-3" />
                                <XCircle v-else-if="adviceValidation.status === 'incomplete'" class="h-3 w-3" />
                                <span v-if="adviceValidation.status === 'complete'">Vollständig</span>
                                <span v-else-if="adviceValidation.status === 'incomplete'">Unvollständig</span>
                                <span v-else>Deaktiviert</span>
                            </Badge>
                        </div>
                        <div class="flex items-center gap-2">
                            <Checkbox v-model="formDefinition.advice_mapping.enabled" />
                            <span class="text-sm">Aktiv</span>
                        </div>
                    </div>

                    <div v-if="formDefinition.advice_mapping.enabled" class="space-y-4">
                        <!-- Missing mappings -->
                        <div
                            v-if="adviceValidation.missing.length > 0"
                            data-test="advice-missing"
                            class="rounded-md border border-yellow-200 bg-yellow-50 p-4"
                        >
                            <div class="flex">
                                <AlertTriangle class="h-4 w-4 text-yellow-600" />
                                <div class="ml-3">
                                    <p class="text-sm font-medium text-yellow-800">Diese Zuordnungen fehlen noch:</p>
                                    <ul class="mt-1 list-inside list-disc space-y-1 text-sm text-yellow-800">
                                        <li v-for="field in adviceValidation.missing" :key="field">{{ labelFor(field) }}</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <!-- Warnings -->
                        <div
                            v-if="adviceValidation.warnings.length > 0"
                            data-test="advice-warnings"
                            class="rounded-md border border-red-200 bg-red-50 p-4"
                        >
                            <div class="flex">
                                <AlertTriangle class="h-4 w-4 text-red-600" />
                                <div class="ml-3">
                                    <ul class="list-inside list-disc space-y-1 text-sm text-red-800">
                                        <li v-for="warning in adviceValidation.warnings" :key="warning">{{ warning }}</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <div class="grid gap-3">
                            <FormItem>
                                <Label>Vorname *</Label>
                                <Select v-model="formDefinition.advice_mapping.first_name_field_id">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Feld auswählen" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="field in textFields" :key="field.id" :value="field.id">
                                            {{ field.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormItem>

                            <FormItem>
                                <Label>Nachname *</Label>
                                <Select v-model="formDefinition.advice_mapping.last_name_field_id">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Feld auswählen" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="field in textFields" :key="field.id" :value="field.id">
                                            {{ field.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormItem>

                            <FormItem>
                                <Label>Adresse *</Label>
                                <Select v-model="formDefinition.advice_mapping.address_field_id">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Feld auswählen" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="field in addressFields" :key="field.id" :value="field.id">
                                            {{ field.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormItem>

                            <FormItem>
                                <Label>E-Mail *</Label>
                                <Select v-model="formDefinition.advice_mapping.email_field_id">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Feld auswählen" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="field in emailFields" :key="field.id" :value="field.id">
                                            {{ field.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormItem>

                            <FormItem>
                                <Label>Telefon *</Label>
                                <Select v-model="formDefinition.advice_mapping.phone_field_id">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Feld auswählen" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="field in phoneFields" :key="field.id" :value="field.id">
                                            {{ field.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormItem>

                            <FormItem>
                                <Label>Beratungstyp *</Label>
                                <Select v-model="adviceTypeSelectValue">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Feld oder Typ auswählen" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem value="direct:0">Vor Ort</SelectItem>
                                        <SelectItem value="direct:1">Virtuell</SelectItem>
                                        <template v-if="selectFields.length > 0">
                                            <div class="my-1 border-t border-gray-200"></div>
                                        </template>
                                        <SelectItem v-for="field in selectFields" :key="field.id" :value="field.id">
                                            {{ field.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormItem>

                            <!-- Enum Mapping: Show when advice type field is selected (not direct) -->
                            <div
                                v-if="
                                    formDefinition.advice_mapping.advice_type_field_id &&
                                    !formDefinition.advice_mapping.advice_type_direct &&
                                    adviceTypeFieldOptions.length > 0
                                "
                                class="space-y-3 rounded-md border border-gray-200 bg-gray-50 p-4"
                            >
                                <h4 class="text-sm font-medium text-gray-900">Beratungstyp-Zuordnung</h4>
                                <p class="mb-3 text-xs text-gray-600">Ordne die Formular-Optionen den Beratungstypen zu:</p>

                                <FormItem>
                                    <Label class="text-xs">Option für "Vor Ort" *</Label>
                                    <Select v-model="formDefinition.advice_mapping.advice_type_home_option_value">
                                        <SelectTrigger>
                                            <SelectValue placeholder="Option auswählen" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem v-for="option in adviceTypeFieldOptions" :key="option.id" :value="option.value">
                                                {{ option.label }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </FormItem>

                                <FormItem>
                                    <Label class="text-xs">Option für "Virtuell" *</Label>
                                    <Select v-model="formDefinition.advice_mapping.advice_type_virtual_option_value">
                                        <SelectTrigger>
                                            <SelectValue placeholder="Option auswählen" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem v-for="option in adviceTypeFieldOptions" :key="option.id" :value="option.value">
                                                {{ option.label }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </FormItem>
                            </div>

                            <FormItem>
                                <Label>Nur anlegen, wenn angehakt</Label>
                                <Select v-model="adviceConditionValue">
                                    <SelectTrigger data-test="advice-condition">
                                        <SelectValue placeholder="Immer anlegen" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem :value="NO_CONDITION">Immer anlegen</SelectItem>
                                        <SelectItem v-for="field in singleCheckboxFields" :key="field.id" :value="field.id">
                                            {{ field.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <p class="text-xs text-muted-foreground">Wählbar sind Checkboxen mit genau einer Option.</p>
                            </FormItem>
                        </div>
                    </div>
                </CardContent>
            </Card>

            <!-- MapPoint Mapping Card -->
            <Card>
                <CardContent class="space-y-4" v-if="formDefinition.map_point_mapping !== null">
                    <div class="flex items-center justify-between">
                        <div class="flex items-center gap-2">
                            <h3 class="font-semibold">Kartenpunkt</h3>
                            <Badge
                                data-test="map-point-status"
                                :variant="
                                    mapPointValidation.status === 'complete'
                                        ? 'default'
                                        : mapPointValidation.status === 'incomplete'
                                          ? 'destructive'
                                          : 'secondary'
                                "
                                class="flex items-center gap-1"
                            >
                                <CheckCircle v-if="mapPointValidation.status === 'complete'" class="h-3 w-3" />
                                <XCircle v-else-if="mapPointValidation.status === 'incomplete'" class="h-3 w-3" />
                                <span v-if="mapPointValidation.status === 'complete'">Vollständig</span>
                                <span v-else-if="mapPointValidation.status === 'incomplete'">Unvollständig</span>
                                <span v-else>Deaktiviert</span>
                            </Badge>
                        </div>
                        <div class="flex items-center gap-2">
                            <Checkbox v-model="formDefinition.map_point_mapping.enabled" />
                            <span class="text-sm">Aktiv</span>
                        </div>
                    </div>

                    <div v-if="formDefinition.map_point_mapping.enabled" class="space-y-4">
                        <!-- Missing mappings -->
                        <div
                            v-if="mapPointValidation.missing.length > 0"
                            data-test="map-point-missing"
                            class="rounded-md border border-yellow-200 bg-yellow-50 p-4"
                        >
                            <div class="flex">
                                <AlertTriangle class="h-4 w-4 text-yellow-600" />
                                <div class="ml-3">
                                    <p class="text-sm font-medium text-yellow-800">Diese Zuordnungen fehlen noch:</p>
                                    <ul class="mt-1 list-inside list-disc space-y-1 text-sm text-yellow-800">
                                        <li v-for="field in mapPointValidation.missing" :key="field">{{ labelFor(field) }}</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <!-- Warnings -->
                        <div
                            v-if="mapPointValidation.warnings.length > 0"
                            data-test="map-point-warnings"
                            class="rounded-md border border-red-200 bg-red-50 p-4"
                        >
                            <div class="flex">
                                <AlertTriangle class="h-4 w-4 text-red-600" />
                                <div class="ml-3">
                                    <ul class="list-inside list-disc space-y-1 text-sm text-red-800">
                                        <li v-for="warning in mapPointValidation.warnings" :key="warning">{{ warning }}</li>
                                    </ul>
                                </div>
                            </div>
                        </div>

                        <FormItem>
                            <Label>Was soll das Formular tun?</Label>
                            <Select v-model="mapPointMode">
                                <SelectTrigger data-test="map-point-mode">
                                    <SelectValue />
                                </SelectTrigger>
                                <SelectContent>
                                    <SelectItem value="create">Kartenpunkt anlegen</SelectItem>
                                    <SelectItem value="update">Bestehenden Kartenpunkt ergänzen</SelectItem>
                                </SelectContent>
                            </Select>
                            <p v-if="isFollowUpMode" class="text-xs text-muted-foreground" data-test="map-point-follow-up-hint">
                                Ein Folgeformular öffnet die Person über den Link zu ihrem Eintrag. Es zeigt die vorhandenen Angaben und schreibt nur
                                Felder und Maßnahmen. Titel, Beschreibung, Standort, Kategorie, Einwilligung und Kontakt bleiben, wie sie sind. Leere
                                Felder löschen nichts.
                            </p>
                        </FormItem>

                        <div v-if="!isFollowUpMode" class="grid gap-3">
                            <FormItem>
                                <Label>Titel *</Label>
                                <Select v-model="formDefinition.map_point_mapping.title_field_id">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Feld auswählen" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="field in textFields" :key="field.id" :value="field.id">
                                            {{ field.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormItem>

                            <FormItem>
                                <Label>Beschreibung *</Label>
                                <Select v-model="formDefinition.map_point_mapping.description_field_id">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Feld auswählen" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="field in textareaFields" :key="field.id" :value="field.id">
                                            {{ field.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormItem>

                            <FormItem>
                                <Label>Koordinaten *</Label>
                                <Select v-model="formDefinition.map_point_mapping.coordinate_field_id">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Feld auswählen" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem v-for="field in geoCoordinateFields" :key="field.id" :value="field.id">
                                            {{ field.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                            </FormItem>

                            <FormItem>
                                <Label>Kontaktadresse (optional)</Label>
                                <Select v-model="formDefinition.map_point_mapping.contact_email_field_id">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Kein Feld" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem :value="null">Kein Feld</SelectItem>
                                        <SelectItem v-for="field in emailFields" :key="field.id" :value="field.id">
                                            {{ field.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <p class="text-xs text-muted-foreground">
                                    An diese Adresse geht der Link, mit dem die Person ihren Eintrag verwalten und Kontaktanfragen freischalten kann.
                                    Sie wird nie veröffentlicht.
                                </p>
                            </FormItem>

                            <FormItem>
                                <Label>Kontakt über die Karte erlauben (optional)</Label>
                                <Select v-model="formDefinition.map_point_mapping.contact_enabled_field_id">
                                    <SelectTrigger>
                                        <SelectValue placeholder="Kein Feld" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem :value="null">Kein Feld</SelectItem>
                                        <SelectItem v-for="field in singleOptionCheckboxFields" :key="field.id" :value="field.id">
                                            {{ field.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <p class="text-xs text-muted-foreground">Ein Checkbox-Feld mit genau einer Option. Angehakt erlaubt den Kontakt.</p>
                            </FormItem>

                            <FormItem>
                                <Label>Ortsbeschreibung (optional)</Label>
                                <Select v-model="formDefinition.map_point_mapping.location_field_id">
                                    <SelectTrigger data-test="map-point-location-field">
                                        <SelectValue placeholder="Kein Feld" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem :value="null">Kein Feld</SelectItem>
                                        <SelectItem v-for="field in locationFields" :key="field.id" :value="field.id">
                                            {{ field.label }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <p class="text-xs text-muted-foreground">
                                    Wird zur Ortsangabe des Punkts. Öffentlich nur, wenn die Person die Angaben zeigt und das Feld ausgefüllt hat.
                                </p>
                            </FormItem>

                            <FormItem>
                                <Label for="map-point-consent-point-text">Einwilligungstext für den Eintrag *</Label>
                                <Textarea
                                    id="map-point-consent-point-text"
                                    :model-value="formDefinition.map_point_mapping.consent_point_text ?? ''"
                                    rows="3"
                                    data-test="map-point-consent-point-text"
                                    @update:model-value="(value) => (formDefinition.map_point_mapping!.consent_point_text = String(value))"
                                />
                                <p class="text-xs text-muted-foreground">
                                    Gilt, wenn die Person nur „Meinen Eintrag auf der Karte zeigen“ wählt. Platzhalter: <code>{initiative}</code> für
                                    den Namen der Initiative, <code>{widerruf}</code> für den Satz, wie man widerruft.
                                </p>
                            </FormItem>

                            <FormItem>
                                <Label for="map-point-consent-text">Einwilligungstext für Eintrag und Angaben *</Label>
                                <Textarea
                                    id="map-point-consent-text"
                                    :model-value="formDefinition.map_point_mapping.consent_text ?? ''"
                                    rows="4"
                                    data-test="map-point-consent-text"
                                    @update:model-value="(value) => (formDefinition.map_point_mapping!.consent_text = String(value))"
                                />
                                <p class="text-xs text-muted-foreground">
                                    Gilt, wenn die Person zusätzlich die Angaben zeigt. <code>{felder}</code> listet die öffentlichen Angaben aus dem
                                    Formular, dazu <code>{initiative}</code> und <code>{widerruf}</code>.
                                </p>
                            </FormItem>

                            <FormItem>
                                <Label>Folgeformular (optional)</Label>
                                <Select v-model="followUpSelection">
                                    <SelectTrigger data-test="map-point-follow-up-form">
                                        <SelectValue placeholder="Kein Folgeformular" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem :value="NO_FOLLOW_UP">Kein Folgeformular</SelectItem>
                                        <SelectItem v-for="form in followUpCandidates" :key="form.id" :value="form.id">
                                            {{ form.name }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <p class="text-xs text-muted-foreground">
                                    Nach dem Absenden und auf der Seite zum Verwalten kann die Person damit weitere Angaben ergänzen, z. B. Fotos.
                                    Wählbar sind Formulare der Initiative, die bestehende Kartenpunkte derselben Kategorie ergänzen.
                                </p>
                            </FormItem>

                            <FormItem v-if="formDefinition.map_point_mapping.follow_up_form_definition_id">
                                <Label for="map-point-follow-up-button-text">Button-Text für das Folgeformular</Label>
                                <Input
                                    id="map-point-follow-up-button-text"
                                    :model-value="formDefinition.map_point_mapping.follow_up_button_text ?? ''"
                                    placeholder="Erzähl mehr"
                                    data-test="map-point-follow-up-button-text"
                                    @update:model-value="(value) => (formDefinition.map_point_mapping!.follow_up_button_text = String(value))"
                                />
                            </FormItem>
                        </div>

                        <MapPointCategoryMapping
                            v-model:mapping="formDefinition.map_point_mapping"
                            :form-fields="formDefinition.fields"
                            :categories="mapPointCategories"
                            :fields-by-category="mapPointFieldsByCategory"
                            :field-source-types="mapPointFieldSourceTypes"
                            :characteristics="mapPointCharacteristics"
                            :characteristic-ids-by-category="mapPointCharacteristicIdsByCategory"
                            :fields-by-characteristic="mapPointFieldsByCharacteristic"
                            :statuses="mapPointStatuses"
                            :status-ids-by-category="mapPointStatusIdsByCategory"
                            :creates-points="!isFollowUpMode"
                            class="border-t pt-4"
                        />
                    </div>
                </CardContent>
            </Card>
        </div>
    </div>
</template>
