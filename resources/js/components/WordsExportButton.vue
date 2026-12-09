<script setup lang="ts">
import { ref } from 'vue';
import type { ExportedWord } from '@/api/exports';
import AppIcon from '@/components/AppIcon.vue';
import LoadError from '@/components/LoadError.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import WordListExport from '@/components/WordListExport.vue';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import type { GameExportSettings, GameLocation } from '@/types/models';

/**
 * "Export the words" button of a game, opening in a modal its words ready to paste into its room, as its export
 * settings say, so that the buttons placed next to it stay where they are. Emits `open` on each opening, so that the
 * parent can (re)load the words.
 */
withDefaults(
    defineProps<{
        words: ExportedWord[];
        settings: GameExportSettings;
        location: GameLocation;
        isLoading?: boolean;
        hasFailed?: boolean;
    }>(),
    { isLoading: false, hasFailed: false },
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
        <LoadError v-if="hasFailed" :message="$t('exports.panel.loadFailed')" @retry="$emit('retry')" />
        <p v-else-if="isLoading && words.length === 0" class="text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>
        <WordListExport
            v-else
            class="mt-2 text-zinc-900 dark:text-zinc-100" :words="words"
            :settings="settings"
            :location="location"
            :is-loading="isLoading"
            is-copy-autofocused
        />

        <template #actions>
            <button type="button" :class="secondaryButtonClass" @click="isOpen = false">{{ $t('common.close') }}</button>
        </template>
    </ModalDialog>
</template>
