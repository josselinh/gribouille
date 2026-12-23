<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import AppIcon from '@/components/AppIcon.vue';

/**
 * Full-screen overlay shown only on smartphones in real landscape orientation, asking players to turn their device
 * back to portrait mode while inside a game room. Uses `screen.orientation` (falling back to viewport aspect ratio
 * only when no text field is focused) so an open mobile keyboard in portrait never triggers it.
 */
const isPhoneLandscape = ref(false);

function isTextFieldFocused(): boolean {
    const active = document.activeElement;

    return active instanceof HTMLInputElement || active instanceof HTMLTextAreaElement || (active instanceof HTMLElement && active.isContentEditable);
}

function updateOrientation(): void {
    const isPhone = Math.min(window.screen.width, window.screen.height) <= 600;
    if (!isPhone) {
        isPhoneLandscape.value = false;

        return;
    }

    const orientationType = window.screen.orientation?.type;
    if (orientationType) {
        isPhoneLandscape.value = orientationType.startsWith('landscape');

        return;
    }

    if (isTextFieldFocused()) {
        return;
    }

    isPhoneLandscape.value = window.innerWidth > window.innerHeight && window.innerHeight <= 500;
}

onMounted(() => {
    updateOrientation();
    window.screen.orientation?.addEventListener('change', updateOrientation);
    window.addEventListener('orientationchange', updateOrientation);
    window.addEventListener('resize', updateOrientation);
});

onUnmounted(() => {
    window.screen.orientation?.removeEventListener('change', updateOrientation);
    window.removeEventListener('orientationchange', updateOrientation);
    window.removeEventListener('resize', updateOrientation);
});
</script>

<template>
    <div
        v-if="isPhoneLandscape"
        class="fixed inset-0 z-[100] flex flex-col items-center justify-center gap-3 bg-zinc-50 px-6 text-center text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100"
        role="alert"
    >
        <div class="flex size-14 items-center justify-center rounded-2xl bg-brand-100 text-brand-700 dark:bg-brand-950 dark:text-brand-300">
            <AppIcon name="phone" class="size-7!" />
        </div>
        <p class="text-lg font-semibold">{{ $t('room.rotate.title') }}</p>
        <p class="max-w-xs text-sm text-zinc-600 dark:text-zinc-400">{{ $t('room.rotate.message') }}</p>
    </div>
</template>
