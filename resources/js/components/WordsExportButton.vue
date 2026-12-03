<script setup lang="ts">
import { ref } from 'vue';
import type { ExportedWord } from '@/api/exports';
import AppIcon from '@/components/AppIcon.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import WordListExport from '@/components/WordListExport.vue';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';

/**
 * "Export for Skribbl.io" button, opening the words ready to paste into Skribbl.io in a modal, so that the buttons
 * placed next to it stay where they are. Emits `open` on each opening, so that the parent can (re)load the words.
 */
withDefaults(
    defineProps<{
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

function open(): void {
    isOpen.value = true;
    emit('open');
}
</script>

<template>
    <button type="button" :class="primaryButtonClass" aria-haspopup="dialog" @click="open">
        <AppIcon name="export" />
        {{ $t('games.prepare.export') }}
    </button>

    <ModalDialog v-model:open="isOpen" :title="$t('games.prepare.export')" is-wide>
        <p v-if="hasFailed" role="alert" class="text-red-600 dark:text-red-400">
            {{ $t('exports.panel.loadFailed') }}
            <button type="button" class="underline" @click="$emit('retry')">{{ $t('common.retry') }}</button>
        </p>
        <p v-else-if="isLoading && words.length === 0" class="text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>
        <WordListExport v-else class="mt-2 text-zinc-900 dark:text-zinc-100" :words="words" :is-loading="isLoading" :may-contain-duplicates="mayContainDuplicates" is-copy-autofocused />

        <template #actions>
            <button type="button" :class="secondaryButtonClass" @click="isOpen = false">{{ $t('common.close') }}</button>
        </template>
    </ModalDialog>
</template>
