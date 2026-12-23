<script setup lang="ts">
import FormBuilderCanvas from '@/components/FormBuilder/FormBuilderCanvas.vue';
import FormBuilderPreview from '@/components/FormBuilder/FormBuilderPreview.vue';
import FormBuilderProperties from '@/components/FormBuilder/FormBuilderProperties.vue';
import FormBuilderToolbox from '@/components/FormBuilder/FormBuilderToolbox.vue';
import FormEmbedDialog from '@/components/FormBuilder/FormEmbedDialog.vue';
import FormTargets from '@/components/FormTargets.vue';
import PageHeader from '@/components/PageHeader.vue';
import Button from '@/shadcn/components/ui/button/Button.vue';
import { Card, CardContent } from '@/shadcn/components/ui/card';
import { Checkbox } from '@/shadcn/components/ui/checkbox';
import { Form, FormControl, FormField, FormItem, FormLabel } from '@/shadcn/components/ui/form';
import { Input } from '@/shadcn/components/ui/input';
import { Select } from '@/shadcn/components/ui/select';
import SelectContent from '@/shadcn/components/ui/select/SelectContent.vue';
import SelectItem from '@/shadcn/components/ui/select/SelectItem.vue';
import SelectTrigger from '@/shadcn/components/ui/select/SelectTrigger.vue';
import SelectValue from '@/shadcn/components/ui/select/SelectValue.vue';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/shadcn/components/ui/tabs';
import { Textarea } from '@/shadcn/components/ui/textarea';
import { clearBrokenConditions } from '@/utils/formFieldVisibility';
import { Link, router, setLayoutProps } from '@inertiajs/vue3';
import { ArrowUpRightFromSquare } from '@lucide/vue';
import { v4 as uuidv4 } from 'uuid';
import { computed, reactive, ref, watch } from 'vue';
import { toast } from 'vue-sonner';
import { route } from 'ziggy-js';
type FormDefinitionData = App.Data.FormDefinitionData;
type FormFieldData = App.Data.FormFieldData;
type FieldType = App.Enums.FieldType;
type FormType = App.Enums.FormType;

const props = defineProps<{
    formDefinition: FormDefinitionData | null;
    fieldTypes: FieldType[];
    isEdit: boolean;
    groups: App.Data.GroupData[];
    initialType?: FormType;
    /** Set when the definition holds the fields of a map point category, or of one of its characteristics („Maßnahmen“). */
    mapPointCategory?: { id: string; name: string } | null;
    /** Set when the definition holds the fields of a characteristic of mapPointCategory. */
    mapPointCharacteristic?: { id: string; name: string } | null;
    mapPointCategories: Array<App.Data.MapPointCategoryData>;
    mapPointFieldsByCategory: Record<string, Array<FormFieldData>>;
    mapPointFieldSourceTypes: Partial<Record<FieldType, Array<FieldType>>>;
    mapPointCharacteristics: Array<App.Data.MapPointCharacteristicData>;
    mapPointCharacteristicIdsByCategory: Record<string, Array<string>>;
    mapPointFieldsByCharacteristic: Record<string, Array<FormFieldData>>;
    mapPointStatuses: Array<App.Data.MapPointStatusData>;
    mapPointStatusIdsByCategory: Record<string, Array<string>>;
    mapPointFollowUpForms: Array<App.Data.MapPointFollowUpFormData>;
}>();

const formDefinition = reactive<FormDefinitionData>(
    props.formDefinition || {
        id: uuidv4(),
        name: props.initialType === (1 as FormType) ? 'Neue Checkliste' : 'Neues Formular',
        description: null,
        is_active: true,
        type: (props.initialType ?? 0) as FormType,
        fields: [],
        group_id: '-1',
        advice_mapping: null,
        map_point_mapping: null,
        success_message: null,
        show_next_form_button: false,
        next_form_button_text: null,
        allowed_embed_domains: null,
        requires_email_confirmation: false,
        map_point_consent: null,
    },
);

const isChecklist = computed(() => formDefinition.type === (1 as FormType));
const isMapPointFields = computed(() => formDefinition.type === (2 as FormType));
const isForm = computed(() => formDefinition.type === (0 as FormType));
/** A follow-up form adds to existing map points and is only opened with the manage link of a point. */
const isFollowUp = computed(() => formDefinition.map_point_mapping?.enabled === true && formDefinition.map_point_mapping.mode === 'update');
const savedAsFollowUp = computed(
    () => props.formDefinition?.map_point_mapping?.enabled === true && props.formDefinition.map_point_mapping.mode === 'update',
);

watch(isFollowUp, (followUp) => {
    if (followUp) {
        formDefinition.requires_email_confirmation = false;
    }
});

const pageTitle = computed(() => {
    if (isMapPointFields.value) {
        return props.mapPointCharacteristic
            ? `Felder der Maßnahme ${props.mapPointCharacteristic.name}`
            : `Felder der Kategorie ${props.mapPointCategory?.name ?? ''}`;
    }
    if (isChecklist.value) {
        return props.isEdit ? 'Checkliste bearbeiten' : 'Neue Checkliste';
    }
    return props.isEdit ? 'Formular bearbeiten' : 'Neues Formular';
});

setLayoutProps({
    breadcrumbs:
        isMapPointFields.value && props.mapPointCategory
            ? [
                  { title: 'Kartenpunkte', href: route('mappoints.index') },
                  { title: 'Kategorien', href: route('mappoint-categories.index') },
                  { title: props.mapPointCategory.name, href: route('mappoint-categories.edit', props.mapPointCategory.id) },
                  { title: props.mapPointCharacteristic ? `Felder der Maßnahme ${props.mapPointCharacteristic.name}` : 'Felder' },
              ]
            : [{ title: 'Formulare' }, { title: 'Formular-Verwaltung', href: route('form-definitions.index') }, { title: pageTitle.value }],
});

const selectedField = ref<FormFieldData | null>(null);

/** The field mapped as the advice address, which can never be optional because an advice always needs an address. */
const adviceAddressFieldId = computed(() => (formDefinition.advice_mapping?.enabled ? formDefinition.advice_mapping.address_field_id : null));

const isAdviceAddressFieldSelected = computed(() => selectedField.value !== null && selectedField.value.id === adviceAddressFieldId.value);

watch(
    adviceAddressFieldId,
    (fieldId) => {
        if (!fieldId) {
            return;
        }

        const field = formDefinition.fields.find((f) => f.id === fieldId);

        if (field) {
            field.required = true;
        }
    },
    { immediate: true },
);

const selectedTab = ref('canvas');

function handleFieldSelect(field: FormFieldData | null) {
    selectedField.value = field;
    console.log('Selected field Edit:', field);
}

function handleFieldsUpdate(fields: FormFieldData[]) {
    formDefinition.fields = fields;
}

// Deleting a field or an option removes the conditions on it, like the server does.
watch(
    () => formDefinition.fields,
    (fields) => clearBrokenConditions(fields),
    { deep: true },
);

function saveForm() {
    formDefinition.fields.forEach((field, index) => {
        field.sort_order = index;
    });

    if (props.isEdit) {
        router.put(route('form-definitions.update', formDefinition.id), formDefinition, {
            onError: (errors) => {
                Object.values(errors).forEach((error) => {
                    toast.error(error);
                });
            },
        });
    } else {
        router.post(route('form-definitions.store'), formDefinition, {
            onError: (errors) => {
                Object.values(errors).forEach((error) => {
                    toast.error(error);
                });
            },
        });
    }
}

function createField(type: FieldType): FormFieldData {
    const field: FormFieldData = {
        id: uuidv4(),
        placeholder: null,
        help_text: null,
        default_value: null,
        min_length: null,
        max_length: null,
        min_value: null,
        max_value: null,
        accepted_file_types: [],
        type: type,
        label: `${type.toString()} Feld`,
        required: false,
        sort_order: formDefinition.fields.length,
        options: [],
        max_images: 1,
        visible_if_field_id: null,
        visible_if_option_value: null,
    };

    switch (type) {
        case 'select':
        case 'radio':
            field.options = [
                {
                    id: uuidv4(),
                    label: 'Option 1',
                    value: 'option1',
                    sort_order: 0,
                    is_default: false,
                    is_required: false,
                },
                {
                    id: uuidv4(),
                    label: 'Option 2',
                    value: 'option2',
                    sort_order: 1,
                    is_default: false,
                    is_required: false,
                },
            ];
            break;
        case 'checkbox':
            field.options = [
                {
                    id: uuidv4(),
                    label: 'Option',
                    value: 'option',
                    sort_order: 0,
                    is_default: false,
                    is_required: false,
                },
            ];
            break;
        case 'file':
            field.accepted_file_types = ['.jpg', '.png', '.pdf'];
            break;
    }

    return field;
}

function addField(type: FieldType) {
    const newField = createField(type);
    formDefinition.fields.push(newField);
    selectedField.value = newField;
    selectedTab.value = 'canvas';
}

function openFormular() {
    if (props.formDefinition?.id) {
        window.open(route('form.show', props.formDefinition?.id), '_blank');
    }
}

const nullsafeDescription = computed<string>({
    get() {
        return formDefinition.description || '';
    },
    set(value: string) {
        formDefinition.description = value;
    },
});

const nullsafeSuccessMessage = computed<string>({
    get() {
        return formDefinition.success_message || '';
    },
    set(value: string) {
        formDefinition.success_message = value || null;
    },
});

const nullsafeNextFormButtonText = computed<string>({
    get() {
        return formDefinition.next_form_button_text || '';
    },
    set(value: string) {
        formDefinition.next_form_button_text = value || null;
    },
});

const allowedEmbedDomainsText = computed<string>({
    get() {
        return (formDefinition.allowed_embed_domains || []).join('\n');
    },
    set(value: string) {
        const domains = value
            .split('\n')
            .map((domain) => domain.trim())
            .filter((domain) => domain.length > 0);
        formDefinition.allowed_embed_domains = domains.length > 0 ? domains : null;
    },
});
</script>

<template>
    <div>
        <PageHeader :title="pageTitle">
            <template #actions>
                <FormEmbedDialog
                    :form-definition="props.formDefinition"
                    v-if="props.isEdit && props.formDefinition !== null && isForm && !savedAsFollowUp"
                />
                <Button @click="openFormular" variant="outline" v-if="props.isEdit && isForm && !savedAsFollowUp">
                    Formular öffnen
                    <ArrowUpRightFromSquare />
                </Button>
                <Button @click="saveForm" variant="default">Speichern</Button>
            </template>
        </PageHeader>

        <div class="form-builder">
            <Card class="form-builder__header" v-if="isMapPointFields">
                <CardContent class="space-y-2 text-sm">
                    <p v-if="mapPointCharacteristic">
                        Diese Felder bekommen alle Punkte mit der Maßnahme {{ mapPointCharacteristic.name }} zusätzlich zu den Feldern ihrer
                        Kategorie. Die Maßnahme gehört zur Kategorie
                        <Link v-if="mapPointCategory" :href="route('mappoint-categories.edit', mapPointCategory.id)" class="font-medium underline">{{
                            mapPointCategory.name
                        }}</Link
                        >. Alle Felder sind freiwillig.
                    </p>
                    <p v-else>
                        Diese Felder gelten für alle Punkte der Kategorie
                        <Link v-if="mapPointCategory" :href="route('mappoint-categories.edit', mapPointCategory.id)" class="font-medium underline">{{
                            mapPointCategory.name
                        }}</Link>
                        und ihrer Unterkategorien, solange diese keine eigenen Felder haben. Alle Felder sind freiwillig.
                    </p>
                    <p class="text-muted-foreground">
                        Neue Felder sind intern. Welche Felder auf der öffentlichen Karte erscheinen, legst du in der Kategorie fest. Benennst du ein
                        Feld um, behalten bereits gespeicherte Werte die alte Bezeichnung, bis sie geändert werden.
                    </p>
                </CardContent>
            </Card>

            <Card class="form-builder__header" v-else>
                <CardContent>
                    <Form class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <FormField v-slot="{ componentField }" name="name">
                            <FormItem>
                                <FormLabel>Name</FormLabel>
                                <FormControl>
                                    <Input v-model="formDefinition.name" />
                                </FormControl>
                            </FormItem>
                        </FormField>
                        <FormField v-slot="{ componentField }" name="description">
                            <FormItem>
                                <FormLabel>Beschreibung</FormLabel>
                                <FormControl>
                                    <Textarea v-model="nullsafeDescription" />
                                </FormControl>
                            </FormItem>
                        </FormField>
                        <FormField v-slot="{ componentField }" name="is_active">
                            <FormItem class="flex flex-row items-center space-y-0 space-x-2">
                                <FormControl>
                                    <Checkbox v-model="formDefinition.is_active" />
                                </FormControl>
                                <FormLabel>Aktiv</FormLabel>
                            </FormItem>
                        </FormField>
                        <FormField v-slot="{ componentField }" name="type">
                            <FormItem class="flex flex-row items-center space-y-0 space-x-2">
                                <FormLabel>Typ</FormLabel>
                                <FormControl>
                                    <Select
                                        v-bind="componentField"
                                        :model-value="String(formDefinition.type)"
                                        @update:model-value="(v) => (formDefinition.type = Number(v) as FormType)"
                                    >
                                        <SelectTrigger>
                                            <SelectValue placeholder="Typ wählen" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem value="0">Formular</SelectItem>
                                            <SelectItem value="1">Checkliste</SelectItem>
                                        </SelectContent>
                                    </Select>
                                </FormControl>
                            </FormItem>
                        </FormField>
                        <FormField v-slot="{ componentField }" name="group_id">
                            <FormItem class="flex flex-row items-center space-y-0 space-x-2">
                                <FormLabel>Initiative</FormLabel>
                                <FormControl>
                                    <Select v-bind="componentField" v-model="formDefinition.group_id">
                                        <SelectTrigger>
                                            <SelectValue placeholder="Wähle ein Initiative aus" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem v-for="group in props.groups" :value="group.id" :key="group.id">
                                                {{ group.name }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                </FormControl>
                            </FormItem>
                        </FormField>
                    </Form>
                </CardContent>
            </Card>

            <Card class="form-builder__header" v-if="isForm">
                <CardContent>
                    <h3 class="mb-4 text-lg font-semibold">Erfolgsmeldung</h3>
                    <Form class="grid grid-cols-1 gap-4 md:grid-cols-2">
                        <FormField v-slot="{ componentField }" name="success_message" class="md:col-span-2">
                            <FormItem>
                                <FormLabel>Erfolgsmeldung</FormLabel>
                                <FormControl>
                                    <Textarea v-model="nullsafeSuccessMessage" placeholder="Vielen Dank für Deine Anfrage" />
                                </FormControl>
                            </FormItem>
                        </FormField>
                        <FormField v-slot="{ componentField }" name="show_next_form_button">
                            <FormItem class="flex flex-row items-center space-y-0 space-x-2">
                                <FormControl>
                                    <Checkbox v-model="formDefinition.show_next_form_button" />
                                </FormControl>
                                <FormLabel>Button nach Absenden anzeigen</FormLabel>
                            </FormItem>
                        </FormField>
                        <FormField v-slot="{ componentField }" name="next_form_button_text" v-if="formDefinition.show_next_form_button">
                            <FormItem>
                                <FormLabel>Button-Text</FormLabel>
                                <FormControl>
                                    <Input v-model="nullsafeNextFormButtonText" placeholder="Nächstes Formular" />
                                </FormControl>
                            </FormItem>
                        </FormField>
                    </Form>
                </CardContent>
            </Card>

            <Card class="form-builder__header" v-if="isForm && !isFollowUp">
                <CardContent>
                    <h3 class="mb-4 text-lg font-semibold">E-Mail-Bestätigung</h3>
                    <Form class="grid grid-cols-1 gap-4">
                        <FormField v-slot="{ componentField }" name="requires_email_confirmation">
                            <FormItem class="flex flex-row items-center space-y-0 space-x-2">
                                <FormControl>
                                    <Checkbox v-model="formDefinition.requires_email_confirmation" />
                                </FormControl>
                                <FormLabel>E-Mail-Adresse bestätigen lassen</FormLabel>
                            </FormItem>
                        </FormField>
                        <p class="text-sm text-muted-foreground">
                            Nach dem Absenden bekommt die Person eine E-Mail mit einem Bestätigungslink. Erst nach der Bestätigung werden die Ziele
                            (z. B. Beratung, Kartenpunkt) angelegt. Das Formular braucht dafür genau ein E-Mail-Feld, das ein Pflichtfeld ist.
                        </p>
                    </Form>
                </CardContent>
            </Card>

            <Card class="form-builder__header" v-if="isForm && !isFollowUp">
                <CardContent>
                    <h3 class="mb-4 text-lg font-semibold">Einbettung (iframe)</h3>
                    <Form class="grid grid-cols-1 gap-4">
                        <FormField v-slot="{ componentField }" name="allowed_embed_domains">
                            <FormItem>
                                <FormLabel>Erlaubte Domains für Einbettung</FormLabel>
                                <FormControl>
                                    <Textarea v-model="allowedEmbedDomainsText" placeholder="beispiel.de&#10;www.andere-domain.de" />
                                </FormControl>
                                <p class="text-sm text-muted-foreground">
                                    Eine Domain pro Zeile. Nur Seiten dieser Domains dürfen das Formular per iframe einbetten. Ist die Liste leer, ist
                                    die Einbettung per iframe auf fremden Domains gesperrt.
                                </p>
                            </FormItem>
                        </FormField>
                    </Form>
                </CardContent>
            </Card>

            <Tabs v-model="selectedTab" class="form-builder__content">
                <TabsList>
                    <TabsTrigger value="canvas">Canvas</TabsTrigger>
                    <TabsTrigger value="preview">Vorschau</TabsTrigger>
                    <TabsTrigger value="targets" v-if="isForm">Ziele</TabsTrigger>
                </TabsList>

                <TabsContent value="canvas">
                    <div class="flex flex-col items-center">
                        <div class="form-builder__canvas-container">
                            <FormBuilderToolbox :field-types="fieldTypes" @add-field="addField" class="form-builder__toolbox" />
                            <FormBuilderCanvas
                                :modelValue="formDefinition.fields"
                                @update:model-value="handleFieldsUpdate"
                                @field-selected="handleFieldSelect"
                                class="form-builder__canvas"
                            />

                            <FormBuilderProperties
                                v-model="selectedField"
                                v-if="selectedField"
                                :required-locked="isAdviceAddressFieldSelected"
                                :always-optional="isMapPointFields"
                                :fields="formDefinition.fields"
                                class="form-builder__properties"
                            />
                        </div>
                    </div>
                </TabsContent>

                <TabsContent value="preview">
                    <FormBuilderPreview v-if="props.formDefinition !== null" :form-definition="props.formDefinition" class="form-builder__preview" />
                </TabsContent>

                <TabsContent value="targets">
                    <FormTargets
                        v-model:form-definition="formDefinition"
                        :map-point-categories="mapPointCategories"
                        :map-point-fields-by-category="mapPointFieldsByCategory"
                        :map-point-field-source-types="mapPointFieldSourceTypes"
                        :map-point-characteristics="mapPointCharacteristics"
                        :map-point-characteristic-ids-by-category="mapPointCharacteristicIdsByCategory"
                        :map-point-fields-by-characteristic="mapPointFieldsByCharacteristic"
                        :map-point-statuses="mapPointStatuses"
                        :map-point-status-ids-by-category="mapPointStatusIdsByCategory"
                        :map-point-follow-up-forms="mapPointFollowUpForms"
                    />
                </TabsContent>
            </Tabs>
        </div>
    </div>
</template>

<style scoped>
.form-builder {
    display: flex;
    flex-direction: column;
    height: 100%;
    gap: 24px;
}

.form-builder__header {
    padding: 15px;
    border-radius: 4px;
}

.form-builder__content {
    flex-grow: 1;
}

.form-builder__canvas-container {
    display: grid;
    grid-template-columns: 200px 300px 1fr;
    gap: 20px;
    height: 100%;
    max-width: 1200px;
}

.form-builder__toolbox,
.form-builder__canvas,
.form-builder__properties,
.form-builder__preview {
    padding: 15px;
    border-radius: 4px;
    overflow: auto;
}

.form-builder__toolbox {
    grid-column: 1;
}

.form-builder__canvas {
    grid-column: 2;
}

.form-builder__properties {
    grid-column: 3;
}

.form-builder__preview {
    height: 100%;
}
</style>
