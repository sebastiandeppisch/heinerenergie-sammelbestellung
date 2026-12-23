<script setup lang="ts">
defineProps<{
    status: Pick<App.Data.MapPointStatusData, 'name' | 'color' | 'is_closed'>;
}>();
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-md border px-2 py-0.5 text-xs font-medium whitespace-nowrap"
        :class="{ 'text-muted-foreground': status.is_closed }"
        :style="status.color ? { borderColor: status.color } : undefined"
        data-test="status-badge"
    >
        <span v-if="status.color" class="h-2 w-2 rounded-full" :style="{ backgroundColor: status.color }" />
        {{ status.name }}
    </span>
</template>
