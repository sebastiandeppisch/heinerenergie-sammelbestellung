<?php

declare(strict_types=1);

namespace App\Imports;

use App\Data\MapPointImportRowData;
use App\Data\MapPointSpreadsheetColumnData;
use App\Data\SpreadsheetRowErrorData;
use App\Enums\MapPointSpreadsheetField;
use App\Exceptions\SpreadsheetValueException;
use App\Models\FormField;
use App\Models\Group;
use App\Models\MapPoint;
use App\Models\MapPointCategory;
use App\Models\MapPointCharacteristic;
use App\Models\MapPointStatus;
use App\Services\MapPointFieldService;
use App\ValueObjects\Coordinate;
use App\ValueObjects\MapPointCategoryTree;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Maatwebsite\Excel\Concerns\OnEachRow;
use Maatwebsite\Excel\Concerns\SkipsEmptyRows;
use Maatwebsite\Excel\Concerns\SkipsOnFailure;
use Maatwebsite\Excel\Concerns\WithCalculatedFormulas;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStartRow;
use Maatwebsite\Excel\Concerns\WithValidation;
use Maatwebsite\Excel\Row;
use Maatwebsite\Excel\Validators\Failure;

/**
 * Imports the rows of a spreadsheet as map points of a group, using the column mapping the user chose.
 *
 * Laravel Excel reads the file, skips empty rows, validates every row against the rules below and calls
 * onRow() only for the rows that passed, together with their row number in the file. What is specific to
 * map points happens here: finding the point a row refers to and resolving its category.
 */
class MapPointsImport implements OnEachRow, SkipsEmptyRows, SkipsOnFailure, WithCalculatedFormulas, WithMultipleSheets, WithStartRow, WithValidation
{
    /** @var array<int, MapPointImportRowData> */
    private array $importedRows = [];

    /** @var array<int, SpreadsheetRowErrorData> */
    private array $errors = [];

    /** @var array<int, SpreadsheetRowErrorData> */
    private array $warnings = [];

    /** @var array<int, EloquentCollection<int, MapPointStatus>> */
    private array $statusesByCategoryId = [];

    /**
     * The mapped characteristics, keyed by their uuid, with the key their column has in $columnsByField.
     *
     * @var array<string, string>
     */
    private readonly array $characteristicTargets;

    /**
     * The ids of the mapped characteristics, keyed by their uuid.
     *
     * @var array<string, int>
     */
    private readonly array $characteristicIds;

    /**
     * The names of the characteristics owning mapped fields, keyed by the uuid of the field.
     *
     * @var array<string, string>
     */
    private readonly array $characteristicNamesByFieldUuid;

    /**
     * The column of every mapped field, keyed by the field, see MapPointSpreadsheetColumnData::target().
     *
     * @var array<string, int>
     */
    private readonly array $columnsByField;

    /**
     * The main category and all categories below it.
     *
     * @var array<int, int>
     */
    private readonly array $mainSubtreeIds;

    /**
     * The mapped category fields, keyed by their uuid, with the key their column has in $columnsByField.
     *
     * @var array<string, string>
     */
    private readonly array $fieldTargets;

    /**
     * @param  array<int, MapPointSpreadsheetColumnData>  $columns  One entry per spreadsheet column, in the order of the file.
     * @param  bool  $defaultPublished  Whether created points are public. A mapped published column decides per row instead.
     * @param  MapPointCategory|null  $mainCategory  New points without a category go here, category names are its sub categories.
     */
    public function __construct(
        private readonly array $columns,
        private readonly MapPointKeyMatcher $matcher,
        private readonly MapPointCategoryResolver $categories,
        private readonly Group $group,
        private readonly MapPointFieldService $fieldService,
        private readonly MapPointCategoryTree $tree,
        private readonly bool $defaultPublished = false,
        private readonly ?MapPointCategory $mainCategory = null,
    ) {
        $columnsByField = [];
        $fieldTargets = [];
        $characteristicTargets = [];

        foreach ($columns as $index => $column) {
            if ($column->field !== MapPointSpreadsheetField::IGNORE) {
                $columnsByField[$column->target()] = $index;
            }

            if ($column->field === MapPointSpreadsheetField::FIELD && $column->form_field_id !== null) {
                $fieldTargets[$column->form_field_id] = $column->target();
            }

            if ($column->field === MapPointSpreadsheetField::CHARACTERISTIC && $column->characteristic_id !== null) {
                $characteristicTargets[$column->characteristic_id] = $column->target();
            }
        }

        $this->columnsByField = $columnsByField;
        $this->fieldTargets = $fieldTargets;
        $this->characteristicTargets = $characteristicTargets;
        $this->characteristicIds = MapPointCharacteristic::whereIn('uuid', array_keys($characteristicTargets))->pluck('id', 'uuid')->all();
        $this->characteristicNamesByFieldUuid = FormField::query()
            ->whereIn('uuid', array_keys($fieldTargets))
            ->whereHas('formDefinition.mapPointCharacteristic')
            ->with('formDefinition.mapPointCharacteristic')
            ->get()
            ->mapWithKeys(fn (FormField $field): array => [$field->uuid => (string) $field->formDefinition?->mapPointCharacteristic?->name])
            ->all();
        $this->mainSubtreeIds = $mainCategory === null ? [] : $tree->subtreeIds([$mainCategory->id]);
    }

    /**
     * Only the first sheet is imported, the one the user saw when choosing the mapping.
     *
     * @return array<int, $this>
     */
    public function sheets(): array
    {
        return [0 => $this];
    }

    /**
     * Row 1 holds the headers. They are read by SpreadsheetReader instead of WithHeadingRow, because the
     * mapping works per column and the heading row formatter would turn headers into slugged array keys.
     */
    public function startRow(): int
    {
        return 2;
    }

    /**
     * Rules are keyed by the column index, because every field can sit in any column of the file.
     *
     * @return array<array-key, array<int, string>>
     */
    public function rules(): array
    {
        $rules = [];

        foreach (self::checks() as $field => $check) {
            if (isset($this->columnsByField[$field])) {
                $rules[(string) $this->columnsByField[$field]] = $check['rules'];
            }
        }

        return $rules;
    }

    /**
     * One message per column and rule, so a wrong value reads like a sentence about that column.
     *
     * @return array<string, string>
     */
    public function customValidationMessages(): array
    {
        $messages = [];

        foreach (self::checks() as $field => $check) {
            if (! isset($this->columnsByField[$field])) {
                continue;
            }

            foreach ($check['rules'] as $rule) {
                $name = Str::before($rule, ':');

                if ($name !== 'nullable') {
                    $messages[$this->columnsByField[$field].'.'.$name] = $check['message'];
                }
            }
        }

        return $messages;
    }

    /**
     * Failures name the column the way the file writes it.
     *
     * @return array<array-key, string>
     */
    public function customValidationAttributes(): array
    {
        $attributes = [];

        foreach ($this->columns as $index => $column) {
            $attributes[(string) $index] = $column->header;
        }

        return $attributes;
    }

    /**
     * Cells arrive as the file holds them. Spreadsheets have no types for what we need, so this turns them
     * into the values the rules and the import expect: trimmed text, coordinates written with a decimal
     * comma as numbers, and yes or no as a boolean.
     *
     * @param  array<array-key, mixed>  $row
     * @return array<array-key, mixed>
     */
    public function prepareForValidation(array $row, int $index): array
    {
        foreach ($this->columnsByField as $field => $column) {
            $value = $row[$column] ?? null;

            $row[$column] = match (MapPointSpreadsheetField::tryFrom($field)) {
                MapPointSpreadsheetField::LATITUDE, MapPointSpreadsheetField::LONGITUDE => SpreadsheetCell::decimal($value) ?? SpreadsheetCell::text($value),
                MapPointSpreadsheetField::PUBLISHED => SpreadsheetCell::boolean($value) ?? SpreadsheetCell::text($value),
                // Category fields are read by their own type later, a date cell must stay a number until then.
                null => $value,
                default => SpreadsheetCell::text($value),
            };
        }

        return $row;
    }

    public function onRow(Row $row): void
    {
        $cells = $row->toArray();
        $values = [];

        foreach ($this->columnsByField as $field => $column) {
            $values[$field] = $cells[$column] ?? null;
        }

        try {
            $this->importedRows[] = $this->importRow($row->getIndex(), $values);
        } catch (SpreadsheetValueException $exception) {
            $this->errors[] = new SpreadsheetRowErrorData($row->getIndex(), $this->headerOf($exception->field), $exception->getMessage());
        } catch (QueryException) {
            $this->errors[] = new SpreadsheetRowErrorData($row->getIndex(), null, 'Die Zeile konnte nicht gespeichert werden.');
        }
    }

    /**
     * Rows that fail a rule are never imported. They are reported with the column they concern.
     */
    public function onFailure(Failure ...$failures): void
    {
        foreach ($failures as $failure) {
            foreach ($failure->errors() as $message) {
                $this->errors[] = new SpreadsheetRowErrorData($failure->row(), $failure->attribute(), $message);
            }
        }
    }

    /**
     * @return array<int, MapPointImportRowData>
     */
    public function importedRows(): array
    {
        return $this->importedRows;
    }

    /**
     * @return array<int, SpreadsheetRowErrorData>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Values that were left out without stopping the import, because the point does not have the field.
     *
     * @return array<int, SpreadsheetRowErrorData>
     */
    public function warnings(): array
    {
        return $this->warnings;
    }

    /**
     * @param  array<string, mixed>  $values  The cells of the row, keyed by the field they are mapped to.
     *
     * @throws SpreadsheetValueException When the row refers to a point or category that cannot be used.
     */
    private function importRow(int $rowNumber, array $values): MapPointImportRowData
    {
        $existingPoint = $this->matcher->find(SpreadsheetCell::text($values[$this->matcher->keyField->value] ?? null));

        $categoryIsMapped = array_key_exists(MapPointSpreadsheetField::CATEGORY->value, $values);
        $categoryName = SpreadsheetCell::text($values[MapPointSpreadsheetField::CATEGORY->value] ?? null);

        if ($categoryName !== null) {
            $category = $this->categories->resolve($categoryName);
            $categoryIsSet = true;
        } elseif ($this->mainCategory !== null) {
            // Without a category name, the points belong to the main category. A point already in the main category
            // or below keeps its category, every other one moves into the main category, also one without category.
            $category = $this->mainCategory;
            $categoryIsSet = ! in_array($existingPoint?->category_id, $this->mainSubtreeIds, true);
        } else {
            $category = null;
            $categoryIsSet = $categoryIsMapped;
        }

        $attributes = [
            'title' => $this->requiredText($values, MapPointSpreadsheetField::TITLE),
            'coordinate' => new Coordinate(
                $this->requiredDecimal($values, MapPointSpreadsheetField::LATITUDE),
                $this->requiredDecimal($values, MapPointSpreadsheetField::LONGITUDE),
            ),
            ...$this->optionalTexts($values),
            ...($categoryIsSet ? ['category_id' => $category?->id] : []),
            ...$this->status($rowNumber, $values, $categoryIsSet ? $category?->id : $existingPoint?->category_id),
            ...(array_key_exists(MapPointSpreadsheetField::PUBLISHED->value, $values)
                ? ['published' => $values[MapPointSpreadsheetField::PUBLISHED->value] === true]
                : []),
        ];

        // Points are recognised by the key field, so an import never changes it.
        if ($existingPoint !== null) {
            unset($attributes[$this->matcher->keyField->value]);
        }

        // Points that already exist keep their visibility unless the file has a column for it.
        $mapPoint = $existingPoint ?? new MapPoint(['group_id' => $this->group->id, 'published' => $this->defaultPublished]);
        $mapPoint->fill($attributes)->save();
        $mapPoint->load('status');

        $characteristicIds = $this->importCharacteristics($rowNumber, $mapPoint, $values);
        $this->importFieldValues($rowNumber, $mapPoint, $characteristicIds, $values);

        return new MapPointImportRowData(
            row: $rowNumber,
            is_update: $existingPoint !== null,
            title: $mapPoint->title,
            lat: $mapPoint->coordinate->lat,
            lng: $mapPoint->coordinate->lng,
            location: $mapPoint->location,
            category: $categoryIsSet ? $category?->name : $existingPoint?->category?->name,
            status: $mapPoint->status?->name,
            published: $mapPoint->published,
            group_name: $existingPoint?->group->name ?? $this->group->name,
        );
    }

    /**
     * Description and location are only changed when the file has a column for them.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, string|null>
     */
    private function optionalTexts(array $values): array
    {
        $texts = [];

        foreach ([MapPointSpreadsheetField::DESCRIPTION, MapPointSpreadsheetField::LOCATION] as $field) {
            if (array_key_exists($field->value, $values)) {
                $texts[$field->value] = SpreadsheetCell::text($values[$field->value]);
            }
        }

        return $texts;
    }

    /**
     * Only changed when the file has a column for it. An empty cell removes the status, new points get the default then.
     *
     * @param  array<string, mixed>  $values
     * @return array{map_point_status_id?: int|null}
     *
     * @throws SpreadsheetValueException When the category offers statuses, but none with this name.
     */
    private function status(int $rowNumber, array $values, ?int $categoryId): array
    {
        if (! array_key_exists(MapPointSpreadsheetField::STATUS->value, $values)) {
            return [];
        }

        $name = SpreadsheetCell::text($values[MapPointSpreadsheetField::STATUS->value]);

        if ($name === null) {
            return ['map_point_status_id' => null];
        }

        $statuses = $this->statusesFor($categoryId);

        if ($statuses->isEmpty()) {
            $this->warnings[] = new SpreadsheetRowErrorData($rowNumber, $this->headerOf(MapPointSpreadsheetField::STATUS->value), 'Die Kategorie des Punkts hat keine Status, der Wert wird nicht übernommen.');

            return ['map_point_status_id' => null];
        }

        $status = $statuses->first(fn (MapPointStatus $status): bool => Str::lower($status->name) === Str::lower($name))
            ?? throw new SpreadsheetValueException("Den Status „{$name}“ gibt es in der Kategorie des Punkts nicht. Erlaubt sind: {$statuses->implode('name', ', ')}.", MapPointSpreadsheetField::STATUS->value);

        return ['map_point_status_id' => $status->id];
    }

    /**
     * Loaded once per category, because many rows share a category.
     *
     * @return EloquentCollection<int, MapPointStatus>
     */
    private function statusesFor(?int $categoryId): EloquentCollection
    {
        if ($categoryId === null) {
            return new EloquentCollection;
        }

        return $this->statusesByCategoryId[$categoryId] ??= MapPointStatus::selectableFor($categoryId)->get();
    }

    /**
     * The rules refused rows without these values already. Reading them again keeps the types sound.
     *
     * @param  array<string, mixed>  $values
     */
    private function requiredText(array $values, MapPointSpreadsheetField $field): string
    {
        return SpreadsheetCell::text($values[$field->value] ?? null)
            ?? throw new SpreadsheetValueException('Der Wert fehlt.', $field->value);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private function requiredDecimal(array $values, MapPointSpreadsheetField $field): float
    {
        return SpreadsheetCell::decimal($values[$field->value] ?? null)
            ?? throw new SpreadsheetValueException('Der Wert ist keine Zahl.', $field->value);
    }

    /**
     * Sets or removes the mapped characteristics, others stay as they are. Characteristics the point's category does
     * not offer are removed, e.g. after the point moved into another category.
     *
     * @param  array<string, mixed>  $values
     * @return array<int, int> The characteristics the point has now.
     *
     * @throws SpreadsheetValueException When a cell is neither yes nor no.
     */
    private function importCharacteristics(int $rowNumber, MapPoint $mapPoint, array $values): array
    {
        $characteristics = $mapPoint->characteristics()->get()->keyBy('id');
        $characteristicIds = $characteristics->keys()->all();

        foreach ($this->characteristicTargets as $uuid => $target) {
            $isSet = SpreadsheetCell::boolean($values[$target] ?? null)
                ?? throw new SpreadsheetValueException('Erlaubt sind „ja“ oder „nein“, „x“, „1“ oder „0“.', $target);
            $characteristicId = $this->characteristicIds[$uuid] ?? null;

            if ($characteristicId === null) {
                continue;
            }

            $characteristicIds = $isSet
                ? array_values(array_unique([...$characteristicIds, $characteristicId]))
                : array_values(array_diff($characteristicIds, [$characteristicId]));
        }

        $selectableIds = $mapPoint->category_id === null ? [] : MapPointCharacteristic::query()
            ->whereIn('map_point_category_id', $this->categoryWithAncestorIds($mapPoint->category_id))
            ->pluck('id')
            ->all();

        foreach (array_diff($characteristicIds, $selectableIds) as $unselectableId) {
            $target = array_search($unselectableId, $this->characteristicIds, true);

            if ($target !== false && ! $characteristics->has($unselectableId)) {
                $this->warnings[] = new SpreadsheetRowErrorData($rowNumber, $this->headerOf($this->characteristicTargets[$target]), 'Die Kategorie des Punkts bietet diese Maßnahme nicht an, sie wird nicht gesetzt.');
            }
        }

        $characteristicIds = array_values(array_intersect($characteristicIds, $selectableIds));
        $mapPoint->characteristics()->sync($characteristicIds);

        return $characteristicIds;
    }

    /**
     * Categories the import created are not in the tree yet. They are created below the main category.
     *
     * @return array<int, int>
     */
    private function categoryWithAncestorIds(int $categoryId): array
    {
        if ($this->tree->contains($categoryId) || $this->mainCategory === null) {
            return [$categoryId, ...$this->tree->ancestorIds($categoryId)];
        }

        return [$categoryId, $this->mainCategory->id, ...$this->tree->ancestorIds($this->mainCategory->id)];
    }

    /**
     * Stores the values of the mapped fields the point has. An empty cell removes the value, like for
     * description and location. A file may hold columns for the fields of several categories or of characteristics
     * the point does not have, so a value for a field the point does not have is only reported as a warning.
     *
     * @param  array<int, int>  $characteristicIds
     * @param  array<string, mixed>  $values
     *
     * @throws SpreadsheetValueException When a value does not fit its field.
     */
    private function importFieldValues(int $rowNumber, MapPoint $mapPoint, array $characteristicIds, array $values): void
    {
        if ($this->fieldTargets === []) {
            return;
        }

        $pointFields = $this->fieldService->effectiveFields($mapPoint->category_id, $characteristicIds, $this->tree)->keyBy('uuid');
        $fieldValues = [];

        foreach ($this->fieldTargets as $fieldUuid => $target) {
            $cell = $values[$target] ?? null;
            $field = $pointFields->get($fieldUuid);

            if ($field === null) {
                if (SpreadsheetCell::text($cell) !== null) {
                    $this->warnings[] = new SpreadsheetRowErrorData($rowNumber, $this->headerOf($target), isset($this->characteristicNamesByFieldUuid[$fieldUuid])
                        ? "Die Maßnahme {$this->characteristicNamesByFieldUuid[$fieldUuid]} ist nicht gesetzt, der Wert wird nicht übernommen."
                        : 'Die Kategorie des Punkts hat dieses Feld nicht, der Wert wird nicht übernommen.');
                }

                continue;
            }

            try {
                $value = MapPointFieldCell::import($field, $cell);
            } catch (InvalidArgumentException $exception) {
                throw new SpreadsheetValueException($exception->getMessage(), $target);
            }

            $validator = Validator::make(
                ['values' => [$fieldUuid => $value]],
                $this->fieldService->validationRules(new EloquentCollection([$field]), 'values'),
                [],
                ['values.'.$fieldUuid => (string) $this->headerOf($target)],
            );

            if ($validator->fails()) {
                throw new SpreadsheetValueException((string) $validator->errors()->first(), $target);
            }

            $fieldValues[$fieldUuid] = $value;
        }

        $this->fieldService->syncValues($mapPoint, $fieldValues, $pointFields->values());
    }

    private function headerOf(?string $field): ?string
    {
        $column = $field === null ? null : ($this->columnsByField[$field] ?? null);

        return $column === null ? null : $this->columns[$column]->header;
    }

    /**
     * The fields whose values a row must hold, with the message shown for the column they sit in.
     *
     * @return array<string, array{rules: array<int, string>, message: string}>
     */
    private static function checks(): array
    {
        return [
            MapPointSpreadsheetField::TITLE->value => ['rules' => ['required', 'string'], 'message' => 'Der Titel fehlt.'],
            MapPointSpreadsheetField::LATITUDE->value => ['rules' => ['required', 'numeric', 'between:-90,90'], 'message' => 'Kein gültiger Breitengrad.'],
            MapPointSpreadsheetField::LONGITUDE->value => ['rules' => ['required', 'numeric', 'between:-180,180'], 'message' => 'Kein gültiger Längengrad.'],
            MapPointSpreadsheetField::PUBLISHED->value => ['rules' => ['nullable', 'boolean'], 'message' => 'Erlaubt sind „ja“ oder „nein“.'],
        ];
    }
}
