<script setup lang="ts">
import { isAxiosError } from 'axios';
import { nextTick, onMounted, onUnmounted, ref, useId, watch } from 'vue';
import AppIcon from '@/components/AppIcon.vue';
import { newRoomLines, type RoomLine } from '@/composables/useGameRoom';
import { focusRingClass } from '@/lib/buttons';
import type { GamePlayParticipant } from '@/types/models';

/**
 * The chat of the room, where the players guess: its messages and what happens (a player drawing, finding the word,
 * the word of the turn, a drawing reported, the votes to exclude a player and their exclusion, the pauses), then the
 * field to write in, which stays above the on-screen keyboard. When it floats over the canvas (`floats`, on a wider
 * screen), it is minimized to its last lines and its field, with the number of lines arrived meanwhile, and expanded
 * on demand. In portrait, its lines may make way for the field while the player types (`hidesLinesInPortrait`), which
 * then becomes a bar on the whole width of the room, right above the on-screen keyboard. The
 * messages of the spectators are told apart, named after their author as they are not among the players.
 */
const props = defineProps<{
    lines: RoomLine[];
    participants: GamePlayParticipant[];
    myId: string;
    /** Label of the field: a guess while the player guesses, a message otherwise. */
    fieldLabel: string;
    send: (text: string) => Promise<unknown>;
    /** Floats over the canvas on a wider screen (`wide-landscape`), minimized until expanded. */
    floats?: boolean;
    /** In portrait, only the field shows (while the player types in it). */
    hidesLinesInPortrait?: boolean;
    /** Fills the bottom of a bottom sheet on phones, its field a bar on the whole width, right above the keyboard. */
    fillsSheet?: boolean;
    /** Only reads: no field to write in (a spectator watching from a TV). */
    readOnly?: boolean;
    /** Its field takes the focus when the dialog holding the chat opens (`autofocus`). */
    focusesField?: boolean;
}>();

const fieldId = useId();

const MAX_LENGTH = 100;

const text = ref('');
const error = ref<string | null>(null);
const isSending = ref(false);
const list = ref<HTMLOListElement | null>(null);
const field = ref<HTMLInputElement | null>(null);

/** Expanded on a wider screen (elsewhere, the chat is always whole). */
const isExpanded = ref(false);
/** The lines arrived while the chat is minimized. */
const unreadCount = ref(0);

/** Whether the latest line is in view, so that it stays there when the list gets smaller. */
let isAtEnd = true;

function updateIsAtEnd(): void {
    if (list.value) {
        isAtEnd = list.value.scrollHeight - list.value.scrollTop - list.value.clientHeight < 8;
    }
}

async function scrollToEnd(): Promise<void> {
    await nextTick();
    list.value?.scrollTo({ top: list.value.scrollHeight });
    isAtEnd = true;
}

/**
 * When the list gets smaller (the on-screen keyboard opening, for example), its latest line stays in view, unless the
 * player had scrolled up to read the former ones.
 */
const resizeObserver = new ResizeObserver(() => {
    if (isAtEnd) {
        list.value?.scrollTo({ top: list.value.scrollHeight });
    }
});

onMounted(() => {
    void scrollToEnd();
    if (list.value) {
        resizeObserver.observe(list.value);
    }
});

onUnmounted(() => resizeObserver.disconnect());

/** Its lines come back at the latest one once the player stops typing. */
watch(
    () => props.hidesLinesInPortrait,
    (hides) => {
        if (!hides) {
            void scrollToEnd();
        }
    },
);

function toggle(): void {
    isExpanded.value = !isExpanded.value;
    unreadCount.value = 0;
    void scrollToEnd();
}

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
    () => props.lines,
    (lines, previous) => {
        const added = newRoomLines(lines, previous).length;
        if (props.floats && !isExpanded.value) {
            unreadCount.value += added;
        }
        void scrollToEnd();
    },
);

</script>

<template>
    <div
        class="flex min-h-0 flex-1 flex-col rounded-lg border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900"
        :class="{
            'wide-landscape:shadow-lg': floats,
            'portrait:rounded-none portrait:border-x-0 portrait:border-b-0': hidesLinesInPortrait,
            'max-sm:rounded-none max-sm:border-x-0 max-sm:border-b-0 phone-landscape:rounded-none phone-landscape:border-x-0 phone-landscape:border-b-0': fillsSheet,
        }"
    >
        <button
            v-if="floats"
            type="button"
            class="hidden items-center gap-2 rounded-t-lg border-b border-zinc-200 px-3 py-1.5 text-sm font-medium hover:bg-zinc-50 wide-landscape:flex dark:border-zinc-800 dark:hover:bg-zinc-800"
            :class="focusRingClass"
            :aria-expanded="isExpanded"
            @click="toggle"
        >
            {{ $t('room.chat.title') }}
            <span v-if="unreadCount > 0" class="rounded-full bg-brand-600 px-1.5 text-xs text-white dark:bg-brand-500">{{ unreadCount }}</span>
            <AppIcon name="chevron-down" class="ml-auto transition-transform" :class="{ 'rotate-180': !isExpanded }" />
            <span class="sr-only">{{ isExpanded ? $t('room.chat.minimize') : $t('room.chat.expand') }}</span>
        </button>
        <ol
            ref="list"
            class="min-h-0 flex-1 space-y-1 overflow-y-auto px-3 py-2 text-sm"
            :class="[
                floats && (isExpanded ? 'wide-landscape:h-[min(24rem,55vh)] wide-landscape:flex-none' : 'wide-landscape:max-h-14 wide-landscape:flex-none'),
                { 'portrait:hidden': hidesLinesInPortrait },
            ]"
            aria-live="polite"
            @scroll.passive="updateIsAtEnd"
        >
            <li v-for="line in lines" :key="line.id" class="break-words">
                <template v-if="line.kind === 'message'">
                    <span class="font-medium">{{ displayName(line.userId) || line.userName }}</span>
                    <span v-if="line.isSpectator" class="ml-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $t('room.chat.spectator') }}</span>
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
                <span v-else-if="line.kind === 'paused'" class="font-medium text-amber-700 dark:text-amber-400">{{ $t('room.chat.paused') }}</span>
                <span v-else-if="line.kind === 'resumed'" class="font-medium text-amber-700 dark:text-amber-400">{{ $t('room.chat.resumed') }}</span>
                <span v-else-if="line.kind === 'drawing'" class="text-zinc-500 dark:text-zinc-400">{{ $t('room.chat.drawing', { name: displayName(line.drawerId) }) }}</span>
            </li>
        </ol>
        <slot name="above-field" />
        <form v-if="!readOnly" class="flex items-center gap-2 border-zinc-200 p-2 dark:border-zinc-800" :class="{
                'border-t': !hidesLinesInPortrait,
                'portrait:border-t-0 portrait:py-1': hidesLinesInPortrait,
                'max-sm:pt-1 max-sm:pb-[max(0.25rem,env(safe-area-inset-bottom))] phone-landscape:py-1': fillsSheet,
            }" @submit.prevent="submit">
            <label class="sr-only" :for="fieldId">{{ fieldLabel }}</label>
            <input
                :id="fieldId"
                ref="field"
                v-model="text"
                :autofocus="focusesField"
                type="text"
                :maxlength="MAX_LENGTH"
                :placeholder="fieldLabel"
                autocomplete="off"
                autocapitalize="off"
                enterkeyhint="send"
                class="min-w-0 flex-1 rounded-lg border border-zinc-300 bg-white px-3 py-2 text-base dark:border-zinc-700 dark:bg-zinc-950"
                :class="focusRingClass"
                :aria-invalid="error !== null"
                :aria-describedby="error ? `${fieldId}-error` : undefined"
            />
            <button
                type="submit"
                class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-brand-600 text-white disabled:opacity-50 dark:bg-brand-500"
                :class="focusRingClass"
                :disabled="isSending || text.trim() === ''"
                @pointerdown.prevent
            >
                <AppIcon name="send" />
                <span class="sr-only">{{ $t('room.chat.send') }}</span>
            </button>
        </form>
        <p v-if="error && !readOnly" :id="`${fieldId}-error`" class="px-3 pb-2 text-sm text-red-600 dark:text-red-400">{{ error }}</p>
    </div>
</template>
