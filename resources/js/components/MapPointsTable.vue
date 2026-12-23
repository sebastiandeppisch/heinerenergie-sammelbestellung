<script setup lang="ts">
import CategoryVisibilityFilter from '@/components/CategoryVisibilityFilter.vue';
import CoordinateFieldPreview from '@/components/FormSubmissions/FieldPreview/CoordinateFieldPreview.vue';
import MapPointCharacteristicBadge from '@/components/MapPointCharacteristics/MapPointCharacteristicBadge.vue';
import MapPointFieldList from '@/components/MapPointFieldList.vue';
import MapPointStatusBadge from '@/components/MapPointStatuses/MapPointStatusBadge.vue';
import { useExpandedIds } from '@/composables/useExpandedIds';
import { Button } from '@/shadcn/components/ui/button';
import { Card, CardContent } from '@/shadcn/components/ui/card';
import { Input } from '@/shadcn/components/ui/input';
import { Popover, PopoverContent, PopoverTrigger } from '@/shadcn/components/ui/popover';
import { Table, TableBody, TableCell, TableEmpty, TableHead, TableHeader, TableRow } from '@/shadcn/components/ui/table';
import { TooltipProvider } from '@/shadcn/components/ui/tooltip';
import { Link } from '@inertiajs/vue3';
import { categoryPath, isShownWithAncestors } from '@/utils/categoryTree';
import { ChevronDown, ChevronRight, ChevronUp, Filter, Mail } from '@lucide/vue';
import { filterFns, sortFns } from '@/lib/tableFns';
import {
    columnFilteringFeature,
    columnVisibilityFeature,
    createColumnHelper,
    createFilteredRowModel,
    createSortedRowModel,
    FlexRender,
    globalFilteringFeature,
    rowSortingFeature,
    tableFeatures,
    useTable,
    type ColumnFiltersState,
    type SortingState,
    type Updater,
} from '@tanstack/vue-table';
import { computed, reactive, ref, watch } from 'vue';

type MapPointData = App.Data.PublicMapPointData;
type MapPointCategoryData = App.Data.MapPointCategoryData;
type Coordinate = App.ValueObjects.Coordinate;

interface MapPointRow {
    id: string;
    title: string;
    description: string;
    location: string;
    coordinate: Coordinate;
    categoryId: string | null;
    categoryName: string;
    categoryImagePath: string | null;
    fields: Array<App.Data.MapPointFieldValueData>;
    characteristics: Array<App.Data.MapPointCharacteristicData>;
    status: App.Data.MapPointStatusData | null;
    hasContact: boolean;
}

const props = defineProps<{
    pointsByCategory: Record<string, Array<MapPointData>>;
    categories: Array<MapPointCategoryData>;
    contactUrl?: (pointId: string) => string;
}>();

function categoryById(categoryId: string | null): MapPointCategoryData | undefined {
    return props.categories.find((category) => category.id === categoryId);
}

const rows = computed<Array<MapPointRow>>(() =>
    Object.values(props.pointsByCategory)
        .flat()
        .map((point) => {
            const category = categoryById(point.category_id);
            return {
                id: point.id,
                title: point.title,
                description: point.description,
                location: point.location ?? '',
                coordinate: point.coordinate,
                categoryId: point.category_id,
                categoryName: point.category_id ? categoryPath(props.categories, point.category_id) : '',
                categoryImagePath: category?.marker_image_path ?? null,
                fields: point.fields,
                characteristics: point.characteristics,
                status: point.status,
                hasContact: point.has_contact,
            };
        }),
);

const categoryVisibility = reactive<Record<string, boolean>>(Object.fromEntries(props.categories.map((category) => [category.id, true])));

const globalFilter = ref('');
const columnFilters = ref<ColumnFiltersState>([]);
const sorting = ref<SortingState>([]);
const showFilters = ref(false);

const features = tableFeatures({
    rowSortingFeature,
    columnVisibilityFeature,
    columnFilteringFeature,
    globalFilteringFeature,
    sortedRowModel: createSortedRowModel(),
    sortFns,
    filteredRowModel: createFilteredRowModel(),
    filterFns,
});

const columnHelper = createColumnHelper<typeof features, MapPointRow>();

const columns = columnHelper.columns([
    columnHelper.accessor((row) => row.categoryName, {
        id: 'category',
        header: 'Kategorie',
        filterFn: (row, _columnId, filterValue: Array<string>) => filterValue.includes(row.original.categoryId ?? ''),
    }),
    columnHelper.accessor((row) => row.title, {
        id: 'title',
        header: 'Name',
        enableColumnFilter: true,
    }),
    columnHelper.accessor((row) => row.description, {
        id: 'description',
        header: 'Beschreibung',
        enableColumnFilter: true,
    }),
    columnHelper.accessor((row) => row.location, {
        id: 'location',
        header: 'Ort',
        enableColumnFilter: true,
    }),
    /** Hidden, only there so the search also finds the values of the category fields. */
    columnHelper.accessor((row) => row.fields.map((field) => field.display_value).join(' '), {
        id: 'fields',
        header: 'Zusatzfelder',
        enableColumnFilter: false,
        enableSorting: false,
    }),
]);

/** The category fields are shown in a detail row, so the table does not get wider with every field. */
const { isExpanded, toggleExpanded } = useExpandedIds();

const table = useTable({
    features,
    get data() {
        return rows.value;
    },
    columns,
    state: {
        get sorting() {
            return sorting.value;
        },
        get columnFilters() {
            return columnFilters.value;
        },
        get globalFilter() {
            return globalFilter.value;
        },
        columnVisibility: { fields: false },
    },
    onSortingChange: (updater: Updater<SortingState>) => {
        sorting.value = typeof updater === 'function' ? updater(sorting.value) : updater;
    },
    onColumnFiltersChange: (updater: Updater<ColumnFiltersState>) => {
        columnFilters.value = typeof updater === 'function' ? updater(columnFilters.value) : updater;
    },
    onGlobalFilterChange: (value: string) => {
        globalFilter.value = value;
    },
});

watch(
    categoryVisibility,
    () => {
        table
            .getColumn('category')
            ?.setFilterValue(
                props.categories
                    .filter((category) => isShownWithAncestors(props.categories, categoryVisibility, category.id))
                    .map((category) => category.id),
            );
    },
    { deep: true, immediate: true },
);
</script>

<template>
    <TooltipProvider>
        <Card class="flex h-full flex-col">
            <CardContent class="flex h-full min-h-0 flex-col space-y-4">
                <div class="flex flex-wrap items-center gap-2">
                    <Input v-model="globalFilter" placeholder="Suchen..." class="h-8 w-48" />
                    <Button type="button" variant="outline" size="sm" class="h-8" @click="showFilters = !showFilters">
                        {{ showFilters ? 'Suche pro Spalte ausblenden' : 'Suche pro Spalte' }}
                        <ChevronUp v-if="showFilters" class="h-4 w-4" />
                        <ChevronDown v-else class="h-4 w-4" />
                    </Button>
                </div>

                <div class="min-h-0 flex-1 overflow-auto rounded-lg border">
                    <Table class="w-full">
                        <TableHeader>
                            <TableRow v-for="headerGroup in table.getHeaderGroups()" :key="headerGroup.id">
                                <TableHead class="w-8"><span class="sr-only">Details</span></TableHead>
                                <TableHead
                                    v-for="header in headerGroup.headers"
                                    :key="header.id"
                                    :class="header.column.getCanSort() ? 'cursor-pointer whitespace-nowrap select-none' : 'whitespace-nowrap'"
                                    @click="header.column.getToggleSortingHandler()?.($event)"
                                >
                                    <div class="flex items-center gap-1">
                                        <FlexRender :render="header.column.columnDef.header" :props="header.getContext()" />
                                        <span v-if="header.column.getIsSorted() === 'asc'">↑</span>
                                        <span v-else-if="header.column.getIsSorted() === 'desc'">↓</span>

                                        <Popover v-if="header.column.id === 'category' && categories.length > 1">
                                            <PopoverTrigger as-child>
                                                <Button type="button" variant="ghost" size="icon" class="h-6 w-6" @click.stop>
                                                    <Filter class="h-3.5 w-3.5" />
                                                </Button>
                                            </PopoverTrigger>
                                            <PopoverContent class="w-64" @click.stop>
                                                <CategoryVisibilityFilter
                                                    v-model:visibility="categoryVisibility"
                                                    :categories="categories"
                                                    id-prefix="table-category-"
                                                />
                                            </PopoverContent>
                                        </Popover>
                                    </div>
                                </TableHead>
                                <TableHead v-if="contactUrl" />
                            </TableRow>
                            <TableRow v-if="showFilters">
                                <TableHead />
                                <TableHead v-for="header in table.getHeaderGroups()[0].headers" :key="`f-${header.id}`" class="py-1">
                                    <Input
                                        v-if="header.column.getCanFilter() && header.column.id !== 'category'"
                                        :model-value="(header.column.getFilterValue() as string) ?? ''"
                                        @update:model-value="(v) => header.column.setFilterValue(String(v))"
                                        :data-test="`filter-${header.column.id}`"
                                        class="h-6 text-xs"
                                        placeholder="Filter..."
                                    />
                                </TableHead>
                                <TableHead v-if="contactUrl" />
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            <template v-for="row in table.getRowModel().rows" :key="row.id">
                                <TableRow>
                                    <TableCell class="w-8 px-1">
                                        <Button
                                            v-if="row.original.fields.length > 0"
                                            type="button"
                                            variant="ghost"
                                            size="icon"
                                            class="h-7 w-7"
                                            :aria-expanded="isExpanded(row.original.id)"
                                            :aria-label="isExpanded(row.original.id) ? 'Details ausblenden' : 'Details anzeigen'"
                                            data-test="toggle-point-details"
                                            @click="toggleExpanded(row.original.id)"
                                        >
                                            <ChevronDown v-if="isExpanded(row.original.id)" class="h-4 w-4" />
                                            <ChevronRight v-else class="h-4 w-4" />
                                        </Button>
                                    </TableCell>
                                    <TableCell class="whitespace-normal">
                                        <div class="flex items-center gap-2">
                                            <div v-if="row.original.categoryImagePath" class="h-6 w-6 flex-shrink-0">
                                                <img
                                                    :src="row.original.categoryImagePath"
                                                    :alt="row.original.categoryName"
                                                    class="h-full w-full object-contain"
                                                />
                                            </div>
                                            <span>{{ row.original.categoryName }}</span>
                                        </div>
                                        <div v-if="row.original.characteristics.length > 0" class="mt-1 flex flex-wrap gap-1">
                                            <MapPointCharacteristicBadge
                                                v-for="characteristic in row.original.characteristics"
                                                :key="characteristic.id"
                                                :characteristic="characteristic"
                                            />
                                        </div>
                                    </TableCell>
                                    <TableCell class="min-w-48 font-medium whitespace-normal">
                                        {{ row.original.title }}
                                        <div v-if="row.original.status" class="mt-1">
                                            <MapPointStatusBadge :status="row.original.status" />
                                        </div>
                                    </TableCell>
                                    <TableCell class="max-w-xs truncate">{{ row.original.description }}</TableCell>
                                    <TableCell>
                                        <CoordinateFieldPreview :value="row.original.coordinate" :label="row.original.location || undefined" />
                                    </TableCell>
                                    <TableCell v-if="contactUrl">
                                        <Button v-if="row.original.hasContact" as-child variant="outline" size="sm">
                                            <Link :href="contactUrl(row.original.id)">
                                                <Mail class="h-4 w-4" />
                                                Kontakt aufnehmen
                                            </Link>
                                        </Button>
                                    </TableCell>
                                </TableRow>
                                <TableRow v-if="isExpanded(row.original.id)" class="bg-muted/30 hover:bg-muted/30">
                                    <TableCell />
                                    <TableCell :colspan="contactUrl ? 5 : 4" class="whitespace-normal">
                                        <MapPointFieldList :fields="row.original.fields" :characteristics="row.original.characteristics" />
                                    </TableCell>
                                </TableRow>
                            </template>

                            <TableEmpty v-if="table.getRowModel().rows.length === 0" :colspan="contactUrl ? 6 : 5">
                                Keine Punkte gefunden.
                            </TableEmpty>
                        </TableBody>
                    </Table>
                </div>
            </CardContent>
        </Card>
    </TooltipProvider>
</template>
