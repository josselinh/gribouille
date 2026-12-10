<script setup lang="ts">
import { isAxiosError } from 'axios';
import { nextTick, ref, watch } from 'vue';
import AppIcon from '@/components/AppIcon.vue';
import type { RoomLine } from '@/composables/useGameRoom';
import { focusRingClass } from '@/lib/buttons';
import type { GamePlayParticipant } from '@/types/models';

/**
 * The chat of the room, where the players guess: its messages and what happens (a player drawing, finding the word,
 * the word of the turn, a drawing reported, the votes to exclude a player and their exclusion), then the field to write in, which stays above the on-screen keyboard.
 */
const props = defineProps<{
    lines: RoomLine[];
    participants: GamePlayParticipant[];
    myId: string;
    /** Label of the field: a guess while the player guesses, a message otherwise. */
    fieldLabel: string;
    send: (text: string) => Promise<unknown>;
}>();

const MAX_LENGTH = 100;

const text = ref('');
const error = ref<string | null>(null);
const isSending = ref(false);
const list = ref<HTMLOListElement | null>(null);
const field = ref<HTMLInputElement | null>(null);

function displayName(userId: string | null): string {
    return props.participants.find((candidate) => candidate.id === userId)?.name ?? '';
}

async function submit(): Promise<void> {
    const message = text.value.trim();
    if (message === '' || isSending.value) {
        return;
    }
    isSending.value = true;
    error.value = null;
    try {
        await props.send(message);
        text.value = '';
    } catch (caught) {
        error.value = isAxiosError(caught) ? (caught.response?.data?.errors?.text?.[0] ?? caught.response?.data?.message ?? null) : null;
    } finally {
        isSending.value = false;
        await nextTick();
        field.value?.focus();
    }
}

watch(
    () => props.lines.length,
    async () => {
        await nextTick();
        list.value?.scrollTo({ top: list.value.scrollHeight });
    },
);

</script>

<template>
    <div class="flex min-h-0 flex-1 flex-col rounded-lg border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <ol ref="list" class="min-h-0 flex-1 space-y-1 overflow-y-auto px-3 py-2 text-sm" aria-live="polite">
            <li v-for="line in lines" :key="line.id" class="break-words">
                <template v-if="line.kind === 'message'">
                    <span class="font-medium">{{ displayName(line.userId) }}</span>
                    {{ ' ' }}<span>{{ line.text }}</span>
                </template>
                <span v-else-if="line.kind === 'found'" class="font-medium text-emerald-700 dark:text-emerald-400">
                    {{ $t('room.chat.found', { name: displayName(line.userId), points: line.points }) }}
                </span>
                <span v-else-if="line.kind === 'close'" class="text-amber-700 dark:text-amber-400">
                    {{ $t('room.chat.close', { text: line.text }) }}
                </span>
                <span v-else-if="line.kind === 'withheld'" class="text-zinc-500 dark:text-zinc-400">{{ $t('room.chat.withheld') }}</span>
                <span v-else-if="line.kind === 'word'" class="font-medium text-brand-700 dark:text-brand-300">{{ $t('room.chat.word', { word: line.word }) }}</span>
                <span v-else-if="line.kind === 'reported'" class="font-medium text-red-700 dark:text-red-400">{{ $t('room.chat.reported', { name: displayName(line.drawerId) }) }}</span>
                <span v-else-if="line.kind === 'vote'" class="text-zinc-500 dark:text-zinc-400">
                    {{ $t('room.chat.vote', { name: displayName(line.userId), votes: line.votes, needed: line.needed }) }}
                </span>
                <span v-else-if="line.kind === 'excluded'" class="font-medium text-red-700 dark:text-red-400">{{ $t('room.chat.excluded', { name: displayName(line.userId) }) }}</span>
                <span v-else-if="line.kind === 'drawing'" class="text-zinc-500 dark:text-zinc-400">{{ $t('room.chat.drawing', { name: displayName(line.drawerId) }) }}</span>
            </li>
        </ol>
        <form class="flex items-center gap-2 border-t border-zinc-200 p-2 dark:border-zinc-800" @submit.prevent="submit">
            <label class="sr-only" for="room-message">{{ fieldLabel }}</label>
            <input
                id="room-message"
                ref="field"
                v-model="text"
                type="text"
                :maxlength="MAX_LENGTH"
                :placeholder="fieldLabel"
                autocomplete="off"
                autocapitalize="off"
                enterkeyhint="send"
                class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-base dark:border-zinc-700 dark:bg-zinc-950"
                :class="focusRingClass"
                :aria-invalid="error !== null"
                :aria-describedby="error ? 'room-message-error' : undefined"
            />
            <button
                type="submit"
                class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand-600 text-white disabled:opacity-50 dark:bg-brand-500"
                :class="focusRingClass"
                :disabled="isSending || text.trim() === ''"
            >
                <AppIcon name="send" />
                <span class="sr-only">{{ $t('room.chat.send') }}</span>
            </button>
        </form>
        <p v-if="error" id="room-message-error" class="px-3 pb-2 text-sm text-red-600 dark:text-red-400">{{ error }}</p>
    </div>
</template>
