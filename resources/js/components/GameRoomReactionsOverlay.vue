<script setup lang="ts">
import { ROOM_REACTIONS, type RoomReactionBubble, type RoomReactionKind } from '@/composables/useGameRoom';

/**
 * Floating quick reactions shown discreetly in the bottom-left corner of the canvas (`pointer-events-none`) so that
 * players who already found the word and spectators can react without cluttering or spoiling the chat.
 */
defineProps<{
    reactions: RoomReactionBubble[];
}>();

const EMOJIS: Record<RoomReactionKind, string> = {
    clap: '👏',
    heart: '❤️',
    laugh: '😂',
    wow: '😮',
};

void ROOM_REACTIONS;
</script>

<template>
    <TransitionGroup
        tag="ul"
        class="pointer-events-none absolute bottom-2 left-2 z-20 flex flex-col items-start gap-1"
        enter-from-class="opacity-0 translate-y-2 scale-90"
        leave-to-class="opacity-0 -translate-y-2 scale-95"
        enter-active-class="transition duration-200 ease-out"
        leave-active-class="transition duration-300 ease-in"
    >
        <li
            v-for="reaction in reactions"
            :key="reaction.id"
            class="inline-flex items-center gap-1.5 rounded-full bg-white/90 px-2.5 py-1 text-sm shadow-sm ring-1 ring-zinc-200/80 backdrop-blur-xs dark:bg-zinc-900/90 dark:ring-zinc-700/80"
        >
            <span aria-hidden="true">{{ EMOJIS[reaction.kind] }}</span>
            <span v-if="reaction.senderName" class="max-w-28 truncate text-xs font-medium text-zinc-700 dark:text-zinc-200">
                {{ reaction.senderName }}
            </span>
        </li>
    </TransitionGroup>
</template>
