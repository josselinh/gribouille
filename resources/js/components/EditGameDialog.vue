<script setup lang="ts">
import { ref, watch } from 'vue';
import GameForm from '@/components/GameForm.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import type { Game } from '@/types/models';

/**
 * Dialog editing a game: its details are saved on it, or, when its start or duration changes, it is rescheduled (the
 * new one replaces it, its players being told, as the dialog warns). The form starts afresh on each opening. Emits the
 * game saved, and whether it was rescheduled.
 */
const isOpen = defineModel<boolean>('open', { required: true });

defineProps<{ game: Game }>();

const emit = defineEmits<{ saved: [game: Game, wasRescheduled: boolean] }>();

const isProcessing = ref(false);
const isRescheduling = ref(false);
/** Changed on each opening, so that the form is mounted again with its defaults. */
const formKey = ref(0);

watch(isOpen, (open) => {
    if (open) {
        formKey.value++;
    }
});

function onSaved(game: Game, wasRescheduled: boolean): void {
    isOpen.value = false;
    emit('saved', game, wasRescheduled);
}
</script>

<template>
    <ModalDialog v-model:open="isOpen" :title="$t('games.form.title.edit')" :is-dismissible="!isProcessing">
        <GameForm
            :key="formKey"
            v-model:processing="isProcessing"
            v-model:rescheduling="isRescheduling"
            form-id="edit-game-form"
            :game="game"
            @saved="onSaved"
        />
        <p v-if="isRescheduling" role="status" class="mt-4 rounded-lg bg-amber-50 dark:bg-amber-950/40 px-3 py-2 text-amber-800 dark:text-amber-200">
            {{ $t('games.form.rescheduleNotice') }}
        </p>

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
                form="edit-game-form"
                :disabled="isProcessing"
                class="w-full rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-brand-700 disabled:opacity-60 sm:w-auto sm:py-2"
            >
                {{ isProcessing ? $t('games.form.processing') : isRescheduling ? $t('games.form.submit.reschedule') : $t('games.form.submit.edit') }}
            </button>
        </template>
    </ModalDialog>
</template>
