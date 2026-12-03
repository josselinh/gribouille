<script setup lang="ts">
import { ref, watch } from 'vue';
import GameForm from '@/components/GameForm.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import type { Game } from '@/types/models';

/**
 * Dialog rescheduling a game: the new one replaces it, its players being told. The form starts afresh on each opening.
 * Emits the new game.
 */
const isOpen = defineModel<boolean>('open', { required: true });

defineProps<{ game: Game }>();

const emit = defineEmits<{ saved: [game: Game] }>();

const isProcessing = ref(false);
/** Changed on each opening, so that the form is mounted again with its defaults. */
const formKey = ref(0);

watch(isOpen, (open) => {
    if (open) {
        formKey.value++;
    }
});

function onSaved(game: Game): void {
    isOpen.value = false;
    emit('saved', game);
}
</script>

<template>
    <ModalDialog v-model:open="isOpen" :title="$t('games.form.title.reschedule')" :is-dismissible="!isProcessing">
        <GameForm :key="formKey" v-model:processing="isProcessing" form-id="reschedule-game-form" :game="game" @saved="onSaved" />

        <template #actions>
            <button
                type="button"
                :disabled="isProcessing"
                class="w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-4 py-2.5 text-sm font-medium text-zinc-900 dark:text-zinc-100 hover:bg-zinc-50 dark:hover:bg-zinc-800 disabled:opacity-60 sm:w-auto sm:py-2"
                @click="isOpen = false"
            >
                {{ $t('common.cancel') }}
            </button>
            <button
                type="submit"
                form="reschedule-game-form"
                :disabled="isProcessing"
                class="w-full rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-brand-700 disabled:opacity-60 sm:w-auto sm:py-2"
            >
                {{ isProcessing ? $t('games.form.processing') : $t('games.form.submit.reschedule') }}
            </button>
        </template>
    </ModalDialog>
</template>
