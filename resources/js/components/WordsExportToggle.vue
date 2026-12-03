<script setup lang="ts">
import { ref } from 'vue';
import type { ExportedWord } from '@/api/exports';
import AppIcon from '@/components/AppIcon.vue';
import WordListExport from '@/components/WordListExport.vue';
import { primaryButtonClass } from '@/lib/buttons';

/**
 * "Export for Skribbl.io" button, opening the words ready to paste into Skribbl.io in a panel that slides down under
 * it. Emits `open` on each opening, so that the parent can (re)load the words. The default slot adds buttons next to
 * it; the `below` slot, a line between the buttons and the panel.
 */
withDefaults(
    defineProps<{
        panelId: string;
        words: ExportedWord[];
        mayContainDuplicates?: boolean;
        isLoading?: boolean;
        hasFailed?: boolean;
    }>(),
    { mayContainDuplicates: true, isLoading: false, hasFailed: false },
);

const emit = defineEmits<{
    open: [];
    retry: [];
}>();

const isOpen = ref(false);

function toggle(): void {
    isOpen.value = !isOpen.value;
    if (isOpen.value) {
        emit('open');
    }
}
</script>

<template>
    <div>
        <div class="flex flex-wrap gap-2">
            <button type="button" :class="primaryButtonClass" :aria-expanded="isOpen" :aria-controls="panelId" @click="toggle">
                <AppIcon name="export" />
                {{ $t('games.prepare.export') }}
                <!-- Points down while the panel is closed, up once it is open under the button. -->
                <svg
                    aria-hidden="true"
                    viewBox="0 0 20 20"
                    fill="currentColor"
                    class="size-4 transition-transform motion-reduce:transition-none"
                    :class="{ 'rotate-180': isOpen }"
                >
                    <path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                </svg>
            </button>
            <slot />
        </div>
        <slot name="below" />

        <!-- The panel slides down from the button. -->
        <Transition
            enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
            enter-from-class="-translate-y-2 opacity-0"
            leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
            leave-to-class="-translate-y-2 opacity-0"
        >
            <div v-if="isOpen" :id="panelId" class="mt-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4 shadow-sm">
                <p v-if="hasFailed" role="alert" class="text-sm text-red-600 dark:text-red-400">
                    {{ $t('exports.panel.loadFailed') }}
                    <button type="button" class="underline" @click="$emit('retry')">{{ $t('common.retry') }}</button>
                </p>
                <p v-else-if="isLoading && words.length === 0" class="text-sm text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>
                <WordListExport v-else :words="words" :is-loading="isLoading" :may-contain-duplicates="mayContainDuplicates" />
            </div>
        </Transition>
    </div>
</template>
