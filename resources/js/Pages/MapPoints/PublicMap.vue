<script setup lang="ts">
import CategorizedPointsMap from '@/components/CategorizedPointsMap.vue';
import CategoryVisibilityFilter from '@/components/CategoryVisibilityFilter.vue';
import CharacteristicFilter from '@/components/CharacteristicFilter.vue';
import MapPointsTable from '@/components/MapPointsTable.vue';
import { isIframe, useAutoResizeIframeIfIsIframe } from '@/helpers';
import NoLayout from '@/layouts/NoLayout.vue';
import PublicLayout from '@/layouts/PublicLayout.vue';
import { Button } from '@/shadcn/components/ui/button';
import { Checkbox } from '@/shadcn/components/ui/checkbox';
import { Label } from '@/shadcn/components/ui/label';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/shadcn/components/ui/tabs';
import { isShownWithAncestors } from '@/utils/categoryTree';
import { characteristicGroups, filterPointsByCategory, isClosed } from '@/utils/mapPointFilter';
import { Filter, Map as MapIcon, Table as TableIcon, X } from '@lucide/vue';
import { computed, reactive, ref, watch } from 'vue';
import { route } from 'ziggy-js';

defineOptions({
    layout: isIframe ? NoLayout : PublicLayout,
});

const props = defineProps<{
    mapEmbedId: string;
    pointsByCategory: Record<string, Array<App.Data.PublicMapPointData>>;
    categories: Array<App.Data.MapPointCategoryData>;
    center: App.ValueObjects.Coordinate;
    zoom: number;
    showTable: boolean;
    aspectRatioWidth: number;
    aspectRatioHeight: number;
}>();

useAutoResizeIframeIfIsIframe();

const contactUrl = (pointId: string) => route('map-contact.create', [props.mapEmbedId, pointId]);

const activeTab = ref<'map' | 'table'>('map');

const map = reactive({
    center: { lat: props.center.lat, lng: props.center.lng },
    zoom: props.zoom,
});

const categoryVisibility = reactive<Record<string, boolean>>(Object.fromEntries(props.categories.map((category) => [category.id, true])));

const shownPoints = computed(() => props.categories.flatMap((category) => props.pointsByCategory[category.id] ?? []));
const hasClosedPoints = computed(() => shownPoints.value.some(isClosed));
const offeredCharacteristics = computed(() => characteristicGroups(shownPoints.value));
const hasFilters = computed(() => props.categories.length > 1 || hasClosedPoints.value || offeredCharacteristics.value.length > 0);

const onlyCurrent = ref(false);
const characteristicIds = ref<Array<string>>([]);

const filteredPointsByCategory = computed(() =>
    filterPointsByCategory(props.pointsByCategory, { onlyCurrent: onlyCurrent.value, characteristicIds: characteristicIds.value }),
);

/** On phones and in narrow embeds the open filters would cover the map. */
const showFilters = ref(window.innerWidth >= 640);

// Karte und Tabelle bekommen exakt dasselbe Seitenverhältnis, min- und max-height,
// damit der Inhaltsbereich beim Wechseln zwischen den Tabs gleich hoch bleibt.
const contentBoxStyle = computed(() => ({
    aspectRatio: `${props.aspectRatioWidth} / ${props.aspectRatioHeight}`,
    minHeight: '280px',
    maxHeight: isIframe ? '520px' : 'calc(100vh - 220px)',
}));

const visibleCategories = computed(() =>
    props.categories.filter((category) => isShownWithAncestors(props.categories, categoryVisibility, category.id)),
);

// Check if hash exists in URL for map position
const hash = window.location.hash;
if (hash !== '') {
    const parts = hash.replace('#', '').split('/');
    map.zoom = parseInt(parts[0]);
    map.center.lat = parseFloat(parts[1]);
    map.center.lng = parseFloat(parts[2]);
}

// Update URL hash when map changes
watch(map, () => {
    window.location.hash = '#' + map.zoom + '/' + map.center.lat + '/' + map.center.lng;
});
</script>

<template>
    <div>
        <Tabs v-model="activeTab">
            <TabsList v-if="showTable">
                <TabsTrigger value="map" class="flex items-center gap-2">
                    <MapIcon class="h-4 w-4" />
                    Karte
                </TabsTrigger>
                <TabsTrigger value="table" class="flex items-center gap-2">
                    <TableIcon class="h-4 w-4" />
                    Tabelle
                </TabsTrigger>
            </TabsList>

            <TabsContent value="map">
                <div class="relative w-full overflow-hidden rounded-xl border shadow-sm" :style="contentBoxStyle">
                    <div
                        v-if="hasFilters"
                        class="absolute top-2 right-2 z-[1000] flex max-h-[calc(100%-1rem)] flex-col rounded-lg bg-white/90 shadow"
                        data-test="map-filters"
                    >
                        <Button
                            type="button"
                            variant="ghost"
                            size="sm"
                            class="justify-between"
                            :aria-expanded="showFilters"
                            data-test="toggle-map-filters"
                            @click="showFilters = !showFilters"
                        >
                            <span class="flex items-center gap-2"><Filter class="h-4 w-4" />Filter</span>
                            <X v-if="showFilters" class="h-4 w-4" />
                        </Button>
                        <div v-show="showFilters" class="min-h-0 space-y-4 overflow-y-auto p-3 pt-1">
                            <CategoryVisibilityFilter
                                v-if="categories.length > 1"
                                v-model:visibility="categoryVisibility"
                                :categories="categories"
                                id-prefix="map-category-"
                            />
                            <div v-if="hasClosedPoints" class="flex items-center gap-2" data-test="only-current-filter">
                                <Checkbox id="map-only-current" v-model="onlyCurrent" />
                                <Label for="map-only-current" class="text-sm font-normal">Nur aktuelle</Label>
                            </div>
                            <div v-if="offeredCharacteristics.length > 0" class="space-y-2">
                                <p class="text-sm font-medium">Maßnahmen</p>
                                <CharacteristicFilter
                                    v-model:selected-ids="characteristicIds"
                                    :groups="offeredCharacteristics"
                                    id-prefix="map-characteristic-"
                                />
                            </div>
                        </div>
                    </div>

                    <CategorizedPointsMap
                        v-model:center="map.center"
                        v-model:zoom="map.zoom"
                        :points-by-category="filteredPointsByCategory"
                        :categories="visibleCategories"
                        show-manage-link
                        :contact-url="contactUrl"
                    />
                </div>
            </TabsContent>

            <TabsContent v-if="showTable" value="table">
                <div class="w-full overflow-hidden" :style="contentBoxStyle">
                    <MapPointsTable :points-by-category="pointsByCategory" :categories="categories" :contact-url="contactUrl" />
                </div>
            </TabsContent>
        </Tabs>
    </div>
</template>

<style scoped></style>
