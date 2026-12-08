<script setup lang="ts">
import { primaryButtonClass } from '@/lib/buttons';

withDefaults(
    defineProps<{
        type?: 'button' | 'submit';
        isLoading?: boolean;
    }>(),
    { type: 'submit', isLoading: false },
);
</script>

<template>
    <button
        :type="type"
        :disabled="isLoading"
        :class="[primaryButtonClass, 'w-full disabled:cursor-not-allowed']"
    >
        <slot />
    </button>
</template>
