<script setup lang="ts">
import { onUnmounted, ref, watch } from 'vue';
import { newRoomLines, type RoomLine } from '@/composables/useGameRoom';
import type { GamePlayParticipant } from '@/types/models';

/**
 * The messages of the others (players and spectators) and the words found, shown for a few seconds over the room while
 * the chat is out of view (to the drawer while it is closed, to a guesser or a spectator while their chat makes way for
 * the field they type in), with what is told about the player's own close guesses; the latest at the bottom, a few at
 * most; the clicks go through them, so that they never hinder the drawing. To a guesser whose chat is in view
 * (`ownGuesses`), only what is told about their own guesses: close, or found.
 */
const props = defineProps<{
    lines: RoomLine[];
    participants: GamePlayParticipant[];
    myId: string;
    ownGuesses?: boolean;
}>();

const SHOWN_MS = 4000;
const MAX_BUBBLES = 3;

type Bubble = Extract<RoomLine, { kind: 'message' } | { kind: 'found' } | { kind: 'close' }>;

function isShown(line: RoomLine): line is Bubble {
    if (props.ownGuesses) {
        return line.kind === 'close' || (line.kind === 'found' && line.userId === props.myId);
    }

    return (line.kind === 'message' && line.userId !== props.myId) || line.kind === 'found' || line.kind === 'close';
}

const bubbles = ref<Bubble[]>([]);
const timers = new Set<number>();

function displayName(userId: string): string {
    return props.participants.find((candidate) => candidate.id === userId)?.name ?? '';
}

function show(line: Bubble): void {
    bubbles.value = [...bubbles.value, line].slice(-MAX_BUBBLES);
    const timer = window.setTimeout(() => {
        timers.delete(timer);
        bubbles.value = bubbles.value.filter((bubble) => bubble.id !== line.id);
    }, SHOWN_MS);
    timers.add(timer);
}

watch(
    () => props.lines,
    (lines, previous) => {
        for (const line of newRoomLines(lines, previous)) {
            if (isShown(line)) {
                show(line);
            }
        }
    },
);

onUnmounted(() => timers.forEach((timer) => window.clearTimeout(timer)));
</script>

<template>
    <TransitionGroup
        tag="ol"
        class="pointer-events-none flex flex-col items-end gap-1"
        enter-from-class="opacity-0 translate-y-1"
        leave-to-class="opacity-0"
        enter-active-class="transition duration-200"
        leave-active-class="transition duration-300"
    >
        <li
            v-for="bubble in bubbles"
            :key="bubble.id"
            class="max-w-72 rounded-lg bg-white/90 px-3 py-1.5 text-sm break-words shadow-md ring-1 ring-zinc-200 dark:bg-zinc-900/90 dark:ring-zinc-700"
        >
            <template v-if="bubble.kind === 'message'">
                <span class="font-medium">{{ displayName(bubble.userId) || bubble.userName }}</span>
                {{ ' ' }}<span>{{ bubble.text }}</span>
            </template>
            <span v-else-if="bubble.kind === 'close'" class="font-medium text-amber-700 dark:text-amber-400">{{ $t('room.chat.close', { text: bubble.text }) }}</span>
            <span v-else class="font-medium text-emerald-700 dark:text-emerald-400">
                {{ $t('room.chat.found', { name: displayName(bubble.userId), points: bubble.points }) }}
            </span>
        </li>
    </TransitionGroup>
</template>
