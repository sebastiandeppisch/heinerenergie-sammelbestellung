<script setup lang="ts">
import { Checkbox } from '@/shadcn/components/ui/checkbox';
import { Label } from '@/shadcn/components/ui/label';
import type { CharacteristicGroup } from '@/utils/mapPointFilter';

defineProps<{
    groups: Array<CharacteristicGroup>;
    idPrefix: string;
}>();

const selectedIds = defineModel<Array<string>>('selectedIds', { required: true });

function setSelected(characteristicId: string, isSelected: boolean | 'indeterminate') {
    selectedIds.value = isSelected === true ? [...selectedIds.value, characteristicId] : selectedIds.value.filter((id) => id !== characteristicId);
}
</script>

<template>
    <div class="space-y-3">
        <div v-for="group in groups" :key="group.categoryId" class="space-y-2" data-test="characteristic-filter-group">
            <p class="text-xs text-muted-foreground">{{ group.categoryName }}</p>
            <div
                v-for="characteristic in group.characteristics"
                :key="characteristic.id"
                class="flex items-center gap-2"
                :data-test="`characteristic-filter-${characteristic.id}`"
            >
                <Checkbox
                    :id="idPrefix + characteristic.id"
                    :model-value="selectedIds.includes(characteristic.id)"
                    @update:model-value="(checked) => setSelected(characteristic.id, checked)"
                />
                <Label :for="idPrefix + characteristic.id" class="flex items-center gap-2 text-sm font-normal">
                    <img v-if="characteristic.icon_path" :src="characteristic.icon_path" alt="" class="h-4 w-4 object-contain" />
                    <span
                        v-else-if="characteristic.color"
                        class="h-2 w-2 flex-shrink-0 rounded-full"
                        :style="{ backgroundColor: characteristic.color }"
                    />
                    {{ characteristic.name }}
                </Label>
            </div>
        </div>
    </div>
</template>
