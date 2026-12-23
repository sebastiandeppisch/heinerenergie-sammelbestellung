type FormDefinitionData = App.Data.FormDefinitionData;
type FormFieldData = App.Data.FormFieldData;
type FormToAdviceMappingData = App.Data.FormToAdviceMappingData;
type FormToMapPointMappingData = App.Data.FormToMapPointMappingData;

export function makeField(overrides: Partial<FormFieldData> & Pick<FormFieldData, 'id' | 'type'>): FormFieldData {
    return {
        label: overrides.id,
        options: [],
        placeholder: null,
        help_text: null,
        required: false,
        default_value: null,
        sort_order: 0,
        min_length: null,
        max_length: null,
        min_value: null,
        max_value: null,
        accepted_file_types: null,
        max_images: 1,
        visible_if_field_id: null,
        visible_if_option_value: null,
        ...overrides,
    };
}

export function makeAdviceMapping(overrides: Partial<FormToAdviceMappingData> = {}): FormToAdviceMappingData {
    return {
        enabled: true,
        first_name_field_id: null,
        last_name_field_id: null,
        address_field_id: null,
        email_field_id: null,
        phone_field_id: null,
        advice_type_field_id: null,
        advice_type_direct: null,
        advice_type_home_option_value: null,
        advice_type_virtual_option_value: null,
        default_group_id: null,
        condition_field_id: null,
        ...overrides,
    };
}

export function makeMapPointMapping(overrides: Partial<FormToMapPointMappingData> = {}): FormToMapPointMappingData {
    return {
        enabled: true,
        title_field_id: null,
        description_field_id: null,
        coordinate_field_id: null,
        category_id: null,
        subcategory_field_id: null,
        subcategory_options: [],
        status_field_id: null,
        status_options: [],
        field_mappings: [],
        characteristics_field_id: null,
        characteristic_options: [],
        contact_email_field_id: null,
        contact_enabled_field_id: null,
        consent_text: 'Ich bin einverstanden, dass mein Eintrag auf der Karte von {initiative} mit {felder} angezeigt wird. {widerruf}',
        consent_point_text: 'Ich bin einverstanden, dass mein Eintrag auf der Karte von {initiative} angezeigt wird. {widerruf}',
        location_field_id: null,
        mode: 'create',
        follow_up_form_definition_id: null,
        follow_up_button_text: null,
        ...overrides,
    };
}

export function makeFormDefinition(overrides: Partial<FormDefinitionData> = {}): FormDefinitionData {
    return {
        id: 'form-1',
        name: 'Testformular',
        description: null,
        is_active: true,
        fields: [],
        group_id: 'group-1',
        advice_mapping: null,
        map_point_mapping: null,
        success_message: null,
        show_next_form_button: false,
        next_form_button_text: null,
        type: 0,
        allowed_embed_domains: null,
        requires_email_confirmation: false,
        map_point_consent: null,
        ...overrides,
    };
}

/** The five fields the advice mapping always requires, each of the type it expects. */
export const wellTypedAdviceFields = [
    makeField({ id: 'f-first', type: 'text' }),
    makeField({ id: 'f-last', type: 'text' }),
    makeField({ id: 'f-address', type: 'address' }),
    makeField({ id: 'f-email', type: 'email' }),
    makeField({ id: 'f-phone', type: 'phone' }),
];

export const completeAdviceMapping = makeAdviceMapping({
    first_name_field_id: 'f-first',
    last_name_field_id: 'f-last',
    address_field_id: 'f-address',
    email_field_id: 'f-email',
    phone_field_id: 'f-phone',
    advice_type_direct: '0',
});
