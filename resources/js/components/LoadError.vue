<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue';
import { dangerButtonClass } from '@/lib/buttons';

/**
 * Something could not be loaded: the message in a red box, read out at once by screen readers, with a "Try again"
 * button doing the loading again (`retry`).
 */
defineProps<{
    message: string;
}>();

defineEmits<{
    retry: [];
}>();
</script>

<template>
    <div
        role="alert"
        class="flex flex-col gap-3 rounded-lg border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 p-3 sm:flex-row sm:items-center sm:justify-between"
    >
        <p class="text-sm text-red-800 dark:text-red-300">{{ message }}</p>
        <button type="button" :class="[dangerButtonClass, 'shrink-0']" @click="$emit('retry')">
            <AppIcon name="regenerate" />
            {{ $t('common.retry') }}
        </button>
    </div>
</template>
