<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue';

defineProps<{
    visible: boolean;
    label?: string;
}>();
</script>

<template>
    <Transition
        enter-from-class="opacity-0"
        leave-to-class="opacity-0"
        enter-active-class="transition-opacity duration-150"
        leave-active-class="transition-opacity duration-300"
    >
        <span
            v-if="visible"
            role="status"
            class="inline-flex items-center gap-1 text-sm font-medium text-emerald-700 dark:text-emerald-400"
        >
            <AppIcon name="check" class="size-4 shrink-0" />
            <span>{{ label ?? $t('common.saved') }}</span>
        </span>
    </Transition>
</template>
