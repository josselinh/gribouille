<script setup lang="ts">
import { ROOM_REACTIONS, type RoomReactionKind } from '@/composables/useGameRoom';
import { focusRingClass } from '@/lib/buttons';

/**
 * Compact bar of quick reactions placed above the chat input for spectators and players who have already found the
 * word.
 */
defineEmits<{
    react: [kind: RoomReactionKind];
}>();

const EMOJIS: Record<RoomReactionKind, string> = {
    clap: '👏',
    heart: '❤️',
    laugh: '😂',
    wow: '😮',
};
</script>

<template>
    <div
        class="flex items-center gap-1 border-t border-zinc-100 px-2 py-1 dark:border-zinc-800/80"
        role="group"
        :aria-label="$t('room.reactions.label')"
    >
        <button
            v-for="kind in ROOM_REACTIONS"
            :key="kind"
            type="button"
            class="flex h-7 flex-1 items-center justify-center rounded-md text-base transition-colors hover:bg-zinc-100 active:scale-95 dark:hover:bg-zinc-800"
            :class="focusRingClass"
            :title="$t(`room.reactions.${kind}`)"
            :aria-label="$t(`room.reactions.${kind}`)"
            @click="$emit('react', kind)"
        >
            <span aria-hidden="true">{{ EMOJIS[kind] }}</span>
        </button>
    </div>
</template>
