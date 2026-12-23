<?php

use App\Data\FormDefinitionData;
use App\Enums\AdviceType;
use App\Enums\FieldType;
use App\Enums\GroupRole;
use App\Models\FormDefinition;
use App\Models\FormDefinitionToAdvice;
use App\Models\FormField;
use App\Models\FormFieldOption;
use App\Models\Group;
use App\Models\User;
use App\Services\SessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->user = User::factory()->create();
    $this->group = Group::factory()->create(['name' => 'Test Initiative']);
    $this->group->addMember($this->user, GroupRole::ADMIN);
    app(SessionService::class)->actAsGroup($this->group, true);
    $this->actingAs($this->user);
});

test('index page can be rendered without data', function (): void {

    $this->withoutExceptionHandling();

    $response = $this->get(route('form-definitions.index'));

    $response->assertStatus(200);
    $response->assertInertia(fn (Assert $page): Assert => $page
        ->component('FormBuilder/Index')
        ->has('formDefinitions', 0)
    );
});

test('formbuilder index page can be rendered with empty form definitions', function (): void {
    $formDefinitions = FormDefinition::factory(3)->create(['group_id' => $this->group->id]);

    $response = $this->get(route('form-definitions.index'));

    $response->assertStatus(200);
    $response->assertInertia(fn (Assert $page): Assert => $page
        ->component('FormBuilder/Index')
        ->has('formDefinitions', 3)
    );
});

test('index page can be rendered with form definitions', function (): void {
    $formDefinitions = FormDefinition::factory(3)->withFields(10)->create(['group_id' => $this->group->id]);

    $response = $this->get(route('form-definitions.index'));

    $response->assertStatus(200);
    $response->assertInertia(fn (Assert $page): Assert => $page
        ->component('FormBuilder/Index')
        ->has('formDefinitions', 3)
        ->where('formDefinitions.0.id', $formDefinitions[0]->uuid)
        ->where('formDefinitions.1.id', $formDefinitions[1]->uuid)
        ->where('formDefinitions.2.id', $formDefinitions[2]->uuid)
    );
});

test('formbuilder create page can be rendered', function (): void {
    $response = $this->get(route('form-definitions.create'));

    $response->assertStatus(200);
    $response->assertInertia(fn (Assert $page): Assert => $page
        ->component('FormBuilder/Edit')
        ->where('formDefinition', null)
        ->has('fieldTypes')
    );
});

test('formbuilder edit page can be rendered', function (): void {
    $formDefinition = FormDefinition::factory()->for($this->group)
        ->hasFields(3)
        ->create();

    $formFields = $formDefinition->fields;

    foreach ($formFields as $field) {
        if (in_array($field->type, [FieldType::SELECT->value, FieldType::RADIO->value, FieldType::CHECKBOX->value])) {
            FormFieldOption::factory()->count(2)->create([
                'form_field_id' => $field->id,
            ]);
        }
    }

    $response = $this->get(route('form-definitions.edit', $formDefinition));

    $response->assertStatus(200);
    $response->assertInertia(fn (Assert $page): Assert => $page
        ->component('FormBuilder/Edit')
        ->has('formDefinition')
        ->has('formDefinition.fields')
        ->has('fieldTypes')
    );
});

test('form definition can be created', function (): void {

    $this->withoutExceptionHandling();

    $formData = [
        'name' => 'Test Form',
        'description' => 'This is a test form',
        'is_active' => true,
        'id' => 'temp',
        'group_id' => $this->group->uuid,
        'fields' => [
            [
                'type' => FieldType::TEXT->value,
                'name' => 'text_field',
                'label' => 'Text Field',
                'placeholder' => 'Enter text',
                'required' => true,
                'id' => 'temp',
                'options' => [],
            ],
            [
                'type' => FieldType::SELECT->value,
                'name' => 'select_field',
                'label' => 'Select Field',
                'required' => false,
                'id' => 'temp',
                'options' => [
                    [
                        'label' => 'Option 1',
                        'value' => 'option1',
                        'is_default' => true,
                        'sort_order' => 1,
                        'id' => 'temp',
                        'is_required' => false,
                    ],
                    [
                        'label' => 'Option 2',
                        'value' => 'option2',
                        'is_default' => false,
                        'sort_order' => 2,
                        'id' => 'temp',
                        'is_required' => false,
                    ],
                ],
            ],
        ],
    ];

    $response = $this->post(route('form-definitions.store'), $formData);
    $response->assertSessionHasNoErrors();
    $response->assertStatus(302);

    $formDefinition = FormDefinition::firstOrFail();

    $response->assertRedirect(route('form-definitions.edit', $formDefinition));
    $response->assertSessionHas('success');

    // Überprüfe, ob die Formular-Definition in der Datenbank existiert
    $this->assertDatabaseHas('form_definitions', [
        'name' => 'Test Form',
        'description' => 'This is a test form',
        'is_active' => true,
    ]);

    // Überprüfe, ob die Formular-Felder erstellt wurden
    $this->assertDatabaseHas('form_fields', [
        'form_definition_id' => $formDefinition->id,
        'type' => FieldType::TEXT->value,
        'label' => 'Text Field',
        'placeholder' => 'Enter text',
        'required' => true,
    ]);

    $this->assertDatabaseHas('form_fields', [
        'form_definition_id' => $formDefinition->id,
        'type' => FieldType::SELECT->value,
        'label' => 'Select Field',
        'required' => false,
    ]);

    // Überprüfe, ob die Optionen für das Select-Feld erstellt wurden
    $selectField = FormField::where('label', 'Select Field')->first();

    $this->assertDatabaseHas('form_field_options', [
        'form_field_id' => $selectField->id,
        'label' => 'Option 1',
        'value' => 'option1',
        'is_default' => true,
    ]);

    $this->assertDatabaseHas('form_field_options', [
        'form_field_id' => $selectField->id,
        'label' => 'Option 2',
        'value' => 'option2',
        'is_default' => false,
    ]);
});

test('form definition can be updated', function (): void {
    // Erstelle ein Formular mit Feldern
    $formDefinition = FormDefinition::factory()->for($this->group)->create([
        'name' => 'Original Form',
        'description' => 'Original description',
    ]);

    $field = FormField::factory()->create([
        'form_definition_id' => $formDefinition->id,
        'type' => FieldType::TEXT->value,
        'label' => 'Original Field',
    ]);

    // Aktualisierte Formulardaten
    $updatedData = [
        'name' => 'Updated Form',
        'description' => 'Updated description',
        'is_active' => true,
        'group_id' => $this->group->uuid,
        'id' => $formDefinition->uuid,
        'fields' => [
            [
                'type' => FieldType::TEXTAREA->value,
                'name' => 'new_field',
                'label' => 'New Field',
                'placeholder' => 'Enter text here',
                'required' => true,
                'id' => $field->uuid,
                'options' => [],
            ],
        ],
    ];

    $response = $this->put(route('form-definitions.update', $formDefinition), $updatedData);

    $response->assertRedirect();
    $response->assertSessionHas('success');

    // Überprüfe, ob die Formular-Definition aktualisiert wurde
    $this->assertDatabaseHas('form_definitions', [
        'id' => $formDefinition->id,
        'name' => 'Updated Form',
        'description' => 'Updated description',
    ]);

    // Überprüfe, ob das Feld aktualisiert wurde
    $this->assertDatabaseHas('form_fields', [
        'form_definition_id' => $formDefinition->id,
        'type' => FieldType::TEXTAREA->value,
        'label' => 'New Field',
        'placeholder' => 'Enter text here',
        'required' => true,
    ]);
});

test('allowed embed domains can be saved and updated', function (): void {
    $formDefinition = FormDefinition::factory()->for($this->group)->create(['allowed_embed_domains' => null]);

    $data = FormDefinitionData::fromModel($formDefinition);
    $data->allowed_embed_domains = ['example.com', 'sub.example.org'];

    $response = $this->put(route('form-definitions.update', $formDefinition), $data->toArray());

    $response->assertSessionHasNoErrors();
    expect($formDefinition->fresh()->allowed_embed_domains)->toBe(['example.com', 'sub.example.org']);
});

test('allowed embed domains reject values that are not a bare hostname', function (): void {
    $formDefinition = FormDefinition::factory()->for($this->group)->create(['allowed_embed_domains' => null]);

    $data = FormDefinitionData::fromModel($formDefinition);
    $data->allowed_embed_domains = ['https://example.com/embed'];

    $response = $this->put(route('form-definitions.update', $formDefinition), $data->toArray());

    $response->assertSessionHasErrors('allowed_embed_domains.0');
    expect($formDefinition->fresh()->allowed_embed_domains)->toBeNull();
});

test('form definition can be deleted', function (): void {
    // Erstelle ein Formular mit Feldern und Optionen
    $formDefinition = FormDefinition::factory()->for($this->group)->withFields(10)->create();

    $response = $this->delete(route('form-definitions.destroy', $formDefinition));

    $response->assertRedirect(route('form-definitions.index'));
    $response->assertSessionHas('success');

    // Überprüfe, ob die Formular-Definition gelöscht wurde
    $this->assertDatabaseMissing('form_definitions', [
        'id' => $formDefinition->id,
    ]);

});

todo('Should only admins create forms or can regular users view forms?');

test('form fields can be saved with required field', function (): void {

    $this->withoutExceptionHandling();

    $response = $this->post(route('form-definitions.store'), [
        'name' => 'Test Form',
        'id' => (string) Str::uuid7(),
        'is_active' => true,
        'group_id' => $this->group->uuid,
        'fields' => [
            [
                'type' => FieldType::TEXTAREA->value,
                'label' => 'Text Field',
                'required' => true,
                'form_definition_id' => 'some id',
                'id' => (string) Str::uuid7(),
                'options' => [],
            ],
        ]]);

    $response->assertSessionHasNoErrors();

    $this->assertTrue(FormField::firstOrFail()->required);

});

test('form fields can be updated to be required', function (): void {
    $this->withoutExceptionHandling();
    FormDefinition::factory()->for($this->group)->withFields(1)->create();

    FormField::firstOrFail()->update([
        'required' => false,
        'type' => FieldType::TEXTAREA->value,
    ]);
    $this->assertFalse(FormField::first()->required);

    $data = FormDefinitionData::fromModel(FormDefinition::firstOrFail());

    $data->fields[0]->required = true;
    $response = $this->put(route('form-definitions.update', [FormDefinition::firstOrFail()]), $data->toArray());

    $response->assertSessionHasNoErrors();

    $this->assertTrue(FormField::first()->required);
});

test('form fields are updated in-place', function (): void {
    $this->withoutExceptionHandling();

    $id = FormDefinition::factory()->for($this->group)->withFields()->create()->id;

    $ids = FormDefinition::firstOrFail()->fields()->pluck('id');

    $data = FormDefinitionData::fromModel(FormDefinition::firstOrFail());

    $this->put(route('form-definitions.update', [FormDefinition::find($id)]), $data->toArray())->assertSessionHasNoErrors();

    $this->assertEquals(1, FormDefinition::count());
    $this->assertEquals(count($ids), FormField::count());
    $this->assertEquals($id, FormDefinition::firstOrFail()->id);
    $this->assertEquals($ids, FormDefinition::firstOrFail()->fields()->pluck('id'));
});

test('form fields can be deleted', function (): void {
    $this->withoutExceptionHandling();

    $id = FormDefinition::factory()->for($this->group)->withFields(3)->create()->id;

    $ids = FormDefinition::firstOrFail()->fields()->pluck('id');
    $ids->forget(1);
    $ids = $ids->values();

    $data = FormDefinitionData::fromModel(FormDefinition::firstOrFail());

    unset($data->fields[1]);

    $this->put(route('form-definitions.update', [FormDefinition::find($id)]), $data->toArray())->assertSessionHasNoErrors();

    $this->assertEquals(1, FormDefinition::count());
    $this->assertEquals(2, FormField::count());
    $this->assertEquals($id, FormDefinition::firstOrFail()->id);
    $this->assertEquals($ids, FormDefinition::firstOrFail()->fields()->pluck('id'));
});

test('form field options can be deleted', function (): void {
    $this->withoutExceptionHandling();

    $formDefinition = FormDefinition::factory()->for($this->group)->withFields(1)->create();
    $field = $formDefinition->fields->first();
    $field->options()->delete();
    $field->options()->createMany([
        ['label' => 'Option 1', 'value' => 'option1', 'is_default' => false, 'sort_order' => 1],
        ['label' => 'Option 2', 'value' => 'option2', 'is_default' => false, 'sort_order' => 2],
    ]);

    $data = FormDefinitionData::fromModel($formDefinition);
    unset($data->fields[0]->options[1]);
    $optionsId = $data->fields[0]->options[0]->id;

    $this->put(route('form-definitions.update', [$formDefinition]), $data->toArray())->assertSessionHasNoErrors();

    $this->assertEquals(1, FormField::count());
    $this->assertEquals(1, FormField::first()->options()->count());

    $this->assertEquals($optionsId, FormField::first()->options->first()->uuid);
});

test('the address field mapped to an advice must be a required field', function (): void {
    $adviceMapping = FormDefinitionToAdvice::factory()->create();
    $formDefinition = $adviceMapping->formDefinition;
    $formDefinition->update(['group_id' => $this->group->id]);
    $addressField = $adviceMapping->addressField;

    $payload = FormDefinitionData::fromModel($formDefinition)->toArray();
    $payload['advice_mapping']['advice_type_home_option_value'] = (string) AdviceType::Home->value;
    $payload['advice_mapping']['advice_type_virtual_option_value'] = (string) AdviceType::Virtual->value;
    $payload['fields'] = array_map(function (array $field) use ($addressField): array {
        if ($field['id'] === $addressField->uuid) {
            $field['required'] = false;
        }

        return $field;
    }, $payload['fields']);

    $response = $this->put(route('form-definitions.update', $formDefinition), $payload);

    $response->assertSessionHasErrors('advice_mapping.address_field_id');
    $this->assertTrue($addressField->fresh()->required);
});

test('a form can contain a second optional address field next to the advice address', function (): void {
    $adviceMapping = FormDefinitionToAdvice::factory()->create();
    $formDefinition = $adviceMapping->formDefinition;
    $formDefinition->update(['group_id' => $this->group->id]);

    $payload = FormDefinitionData::fromModel($formDefinition)->toArray();
    $payload['advice_mapping']['advice_type_home_option_value'] = (string) AdviceType::Home->value;
    $payload['advice_mapping']['advice_type_virtual_option_value'] = (string) AdviceType::Virtual->value;
    $payload['fields'][] = [
        'id' => 'temp',
        'type' => FieldType::ADDRESS->value,
        'label' => 'Abweichende Lieferadresse',
        'required' => false,
        'sort_order' => 99,
        'options' => [],
    ];

    $response = $this->put(route('form-definitions.update', $formDefinition), $payload);

    $response->assertSessionHasNoErrors();

    $this->assertDatabaseHas('form_fields', [
        'form_definition_id' => $formDefinition->id,
        'label' => 'Abweichende Lieferadresse',
        'required' => false,
    ]);
    $this->assertTrue($adviceMapping->addressField->fresh()->required);

    $newField = FormField::where('label', 'Abweichende Lieferadresse')->firstOrFail();
    $this->assertTrue(Str::isUuid($newField->uuid), 'Placeholder ids must not be stored as uuid, postgres rejects them.');
});

test('a form of an initiative the user does not administer cannot be changed', function (): void {
    $formDefinition = FormDefinition::factory()->for(Group::factory())->create(['name' => 'Fremdes Formular']);
    $payload = FormDefinitionData::fromModel($formDefinition)->toArray();

    $this->put(route('form-definitions.update', $formDefinition), [...$payload, 'name' => 'Geändert'])
        ->assertForbidden();

    expect($formDefinition->refresh()->name)->toBe('Fremdes Formular');
});

test('a form cannot be moved to or created in an initiative the user does not administer', function (): void {
    $otherGroup = Group::factory()->create();
    $formDefinition = FormDefinition::factory()->for($this->group)->create();
    $payload = FormDefinitionData::fromModel($formDefinition)->toArray();

    $this->put(route('form-definitions.update', $formDefinition), [...$payload, 'group_id' => $otherGroup->uuid])
        ->assertForbidden();

    $this->post(route('form-definitions.store'), [...$payload, 'id' => 'temp', 'group_id' => $otherGroup->uuid])
        ->assertForbidden();

    expect($formDefinition->refresh()->group_id)->toBe($this->group->id)
        ->and(FormDefinition::count())->toBe(1);
});

test('an admin of a parent initiative can change the forms of a sub initiative', function (): void {
    $subGroup = Group::factory()->create(['parent_id' => $this->group->id]);
    $formDefinition = FormDefinition::factory()->for($subGroup)->create();
    $payload = FormDefinitionData::fromModel($formDefinition)->toArray();

    $this->put(route('form-definitions.update', $formDefinition), [...$payload, 'name' => 'Geändert'])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    expect($formDefinition->refresh()->name)->toBe('Geändert');
});

/**
 * @param  list<array{type: FieldType, required: bool}>  $emailFields
 * @return array<string, mixed>
 */
function payloadWithEmailFields(FormDefinition $formDefinition, array $emailFields): array
{
    $payload = FormDefinitionData::fromModel($formDefinition)->toArray();
    $payload['requires_email_confirmation'] = true;
    $payload['fields'] = array_map(fn (array $field, int $index): array => [
        'id' => (string) Str::uuid(),
        'type' => $field['type']->value,
        'label' => "Feld {$index}",
        'required' => $field['required'],
        'sort_order' => $index,
        'options' => [],
    ], $emailFields, array_keys($emailFields));

    return $payload;
}

test('email confirmation needs exactly one required email field', /** @param list<array{type: FieldType, required: bool}> $fields */ function (array $fields, bool $valid): void {
    $formDefinition = FormDefinition::factory()->for($this->group)->create();

    $response = $this->put(route('form-definitions.update', $formDefinition), payloadWithEmailFields($formDefinition, $fields));

    if ($valid) {
        $response->assertSessionHasNoErrors();
        expect($formDefinition->fresh()->requires_email_confirmation)->toBeTrue();
    } else {
        $response->assertSessionHasErrors('requires_email_confirmation');
        expect($formDefinition->fresh()->requires_email_confirmation)->toBeFalse();
    }
})->with([
    'one required email field' => [[['type' => FieldType::EMAIL, 'required' => true], ['type' => FieldType::TEXT, 'required' => false]], true],
    'no email field' => [[['type' => FieldType::TEXT, 'required' => true]], false],
    'two email fields' => [[['type' => FieldType::EMAIL, 'required' => true], ['type' => FieldType::EMAIL, 'required' => true]], false],
    'optional email field' => [[['type' => FieldType::EMAIL, 'required' => false]], false],
]);

test('the advice condition must be a checkbox with exactly one option', function (FieldType $type, int $options, bool $valid): void {
    $adviceMapping = FormDefinitionToAdvice::factory()->create();
    $formDefinition = $adviceMapping->formDefinition;
    $formDefinition->update(['group_id' => $this->group->id]);

    $condition = $formDefinition->fields()->create(['type' => $type, 'label' => 'Bedingung', 'required' => false, 'sort_order' => 20]);
    for ($i = 0; $i < $options; $i++) {
        $condition->options()->create(['label' => "Option {$i}", 'value' => "option{$i}", 'sort_order' => $i]);
    }

    $payload = FormDefinitionData::fromModel($formDefinition->fresh())->toArray();
    $payload['advice_mapping']['advice_type_home_option_value'] = (string) AdviceType::Home->value;
    $payload['advice_mapping']['advice_type_virtual_option_value'] = (string) AdviceType::Virtual->value;
    $payload['advice_mapping']['condition_field_id'] = $condition->uuid;

    $response = $this->put(route('form-definitions.update', $formDefinition), $payload);

    if ($valid) {
        $response->assertSessionHasNoErrors();
        expect($adviceMapping->fresh()->condition_field_id)->toBe($condition->id);
    } else {
        $response->assertSessionHasErrors('advice_mapping.condition_field_id');
        expect($adviceMapping->fresh()->condition_field_id)->toBeNull();
    }
})->with([
    'checkbox with one option' => [FieldType::CHECKBOX, 1, true],
    'checkbox with two options' => [FieldType::CHECKBOX, 2, false],
    'radio' => [FieldType::RADIO, 1, false],
]);

test('deleting the condition field makes the advice unconditional again', function (): void {
    $adviceMapping = FormDefinitionToAdvice::factory()->create();
    $condition = $adviceMapping->formDefinition->fields()->create(['type' => FieldType::CHECKBOX, 'label' => 'Bedingung', 'required' => false, 'sort_order' => 20]);
    $adviceMapping->conditionField()->associate($condition)->save();

    $condition->delete();

    expect($adviceMapping->fresh()->condition_field_id)->toBeNull();
});

/**
 * A form with a checkbox "Maßnahmen" and a field shown only when "Igeltor" is checked, as the builder sends it.
 *
 * @param  array<string, mixed>  $conditionalField
 * @param  array<string, mixed>  $conditionField
 * @return array<string, mixed>
 */
function formWithConditionalField(FormDefinition $formDefinition, array $conditionalField = [], array $conditionField = [], bool $conditionFirst = true): array
{
    $payload = FormDefinitionData::fromModel($formDefinition)->toArray();
    $condition = [
        'id' => (string) Str::uuid(),
        'type' => FieldType::CHECKBOX->value,
        'label' => 'Maßnahmen',
        'required' => false,
        'options' => [
            ['id' => (string) Str::uuid(), 'label' => 'Igeltor', 'value' => 'gate', 'sort_order' => 0, 'is_default' => false, 'is_required' => false],
        ],
        ...$conditionField,
    ];
    $dependent = [
        'id' => (string) Str::uuid(),
        'type' => FieldType::NUMBER->value,
        'label' => 'Breite',
        'required' => false,
        'options' => [],
        'visible_if_field_id' => $condition['id'],
        'visible_if_option_value' => 'gate',
        ...$conditionalField,
    ];
    $payload['fields'] = $conditionFirst ? [$condition, $dependent] : [$dependent, $condition];

    return $payload;
}

test('a field can depend on an option of a field created in the same request', function (array $conditionField): void {
    $formDefinition = FormDefinition::factory()->for($this->group)->create();
    $payload = formWithConditionalField($formDefinition, conditionalField: isset($conditionField['id']) ? ['id' => 'temp-2', 'visible_if_field_id' => $conditionField['id']] : [], conditionField: $conditionField);

    $this->put(route('form-definitions.update', $formDefinition), $payload)->assertSessionHasNoErrors();

    $condition = $formDefinition->fields()->where('label', 'Maßnahmen')->sole();
    $dependent = $formDefinition->fields()->where('label', 'Breite')->sole();
    expect($dependent->visible_if_field_id)->toBe($condition->id)
        ->and($dependent->visible_if_option_value)->toBe('gate')
        ->and(FormDefinitionData::fromModel($formDefinition->fresh())->fields[1]->visible_if_field_id)->toBe($condition->uuid);
})->with([
    'client generated uuids' => [[]],
    'placeholder ids' => [['id' => 'temp-1']],
]);

test('a condition must point to an existing option of an earlier option field and keep the field optional', function (array $conditionalField, array $conditionField, bool $conditionFirst, string $errorKey): void {
    $formDefinition = FormDefinition::factory()->for($this->group)->create();
    $payload = formWithConditionalField($formDefinition, $conditionalField, $conditionField, $conditionFirst);

    $this->put(route('form-definitions.update', $formDefinition), $payload)->assertSessionHasErrors($errorKey);

    expect($formDefinition->fields()->count())->toBe(0);
})->with([
    'later field' => [[], [], false, 'fields.0.visible_if_field_id'],
    'field without options' => [[], ['type' => FieldType::TEXT->value, 'options' => []], true, 'fields.1.visible_if_field_id'],
    'unknown option' => [['visible_if_option_value' => 'removed'], [], true, 'fields.1.visible_if_option_value'],
    'required field' => [['required' => true], [], true, 'fields.1.required'],
    'required checkbox option' => [['type' => FieldType::CHECKBOX->value, 'options' => [['id' => (string) Str::uuid(), 'label' => 'Ja', 'value' => 'yes', 'sort_order' => 0, 'is_default' => false, 'is_required' => true]]], [], true, 'fields.1.required'],
]);

test('deleting the condition field shows the dependent field always', function (): void {
    $formDefinition = FormDefinition::factory()->for($this->group)->create();
    $this->put(route('form-definitions.update', $formDefinition), formWithConditionalField($formDefinition))->assertSessionHasNoErrors();
    $dependent = $formDefinition->fields()->where('label', 'Breite')->sole();

    $formDefinition->fields()->where('label', 'Maßnahmen')->sole()->delete();

    expect($dependent->fresh()->only(['visible_if_field_id', 'visible_if_option_value']))->toBe(['visible_if_field_id' => null, 'visible_if_option_value' => null]);
});
