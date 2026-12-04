<script setup lang="ts">
import { onBeforeUnmount, watch } from 'vue';
import { setPageScrollLocked } from '@/lib/scroll';

/**
 * Dims the page behind an open header menu (`NavigationMenu`, `UserMenu`, `SiteVersionSwitcher`), as the backdrop of
 * `ModalDialog` does, fading in and out; a click on it closes the menu. Placed in the menu's wrapper, inside the
 * header's stacking context: it covers the page and the header, the menu's button and the menu itself (`z-20`) staying
 * above it. The page does not scroll meanwhile.
 */
const props = defineProps<{
    isShown: boolean;
}>();

const emit = defineEmits<{
    close: [];
}>();

const scrollLock = Symbol('menu');

watch(
    () => props.isShown,
    (isShown) => setPageScrollLocked(scrollLock, isShown),
    { immediate: true },
);

onBeforeUnmount(() => setPageScrollLocked(scrollLock, false));
</script>

<template>
    <Transition
        enter-active-class="transition-opacity duration-150 ease-out motion-reduce:transition-none"
        enter-from-class="opacity-0"
        leave-active-class="transition-opacity duration-100 ease-in motion-reduce:transition-none"
        leave-to-class="opacity-0"
    >
        <div v-if="isShown" class="fixed inset-0 z-10 bg-zinc-950/40 dark:bg-black/60" aria-hidden="true" @click="emit('close')" />
    </Transition>
</template>
