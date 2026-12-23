<script setup lang="ts">
import { GROUP_ROLES, includesRole, type GroupRole } from '@/lib/groupRoles';
import { Checkbox } from '@/shadcn/components/ui/checkbox';

const roles = defineModel<GroupRole[]>({ required: true });

function isLocked(role: GroupRole): boolean {
    return role !== 'admin' && roles.value.includes('admin');
}

function toggle(role: GroupRole, checked: boolean) {
    const others = roles.value.filter((selected) => selected !== role);
    roles.value = checked ? [...others, role] : others;
}
</script>

<template>
    <fieldset class="space-y-3">
        <legend class="mb-2 text-sm font-medium">Rollen</legend>
        <div v-for="role in GROUP_ROLES" :key="role.value" class="flex items-start space-x-2">
            <Checkbox
                :id="`role-${role.value}`"
                :model-value="includesRole(roles, role.value)"
                :disabled="isLocked(role.value)"
                @update:model-value="(checked) => toggle(role.value, checked === true)"
            />
            <label :for="`role-${role.value}`" class="text-sm leading-none font-medium">
                {{ role.label }}
                <span class="mt-1 block text-xs leading-snug font-normal text-muted-foreground">{{ role.description }}</span>
            </label>
        </div>
    </fieldset>
</template>
