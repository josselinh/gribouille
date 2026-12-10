<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue';
import { focusRingClass } from '@/lib/buttons';
import { areRoomSoundsMuted, setRoomSoundsMuted } from '@/lib/roomSounds';

/**
 * The controls of the room of a game, at the end of the line about the turn (or of the waiting room's title): the time
 * left in the turn, the ranking (opened in a dialog where the screen has no room for its column), the sounds and the full
 * screen.
 */
defineProps<{
    timer?: string | null;
    isLastSeconds?: boolean;
    showsRanking?: boolean;
    canGoFullscreen: boolean;
    isFullscreen: boolean;
}>();

const emit = defineEmits<{
    openRanking: [];
    toggleFullscreen: [];
}>();

const buttonClass = 'flex size-9 items-center justify-center rounded-lg text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-zinc-100';
</script>

<template>
    <div class="flex shrink-0 items-center gap-1">
        <span
            v-if="timer"
            class="mr-1 rounded-md px-2 py-1 text-sm font-semibold tabular-nums"
            :class="isLastSeconds ? 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300' : 'bg-zinc-100 dark:bg-zinc-800'"
            role="timer"
        >
            {{ timer }}
        </span>
        <button v-if="showsRanking" type="button" :class="[buttonClass, focusRingClass]" class="landscape:xl:hidden" aria-haspopup="dialog" @click="emit('openRanking')">
            <AppIcon name="ranking" />
            <span class="sr-only">{{ $t('room.players.ranking') }}</span>
        </button>
        <button type="button" :class="[buttonClass, focusRingClass]" :aria-pressed="!areRoomSoundsMuted" @click="setRoomSoundsMuted(!areRoomSoundsMuted)">
            <AppIcon :name="areRoomSoundsMuted ? 'muted' : 'sound'" />
            <span class="sr-only">{{ $t('room.sounds') }}</span>
        </button>
        <button v-if="canGoFullscreen" type="button" :class="[buttonClass, focusRingClass]" :aria-pressed="isFullscreen" @click="emit('toggleFullscreen')">
            <AppIcon name="fullscreen" />
            <span class="sr-only">{{ $t('room.fullscreen') }}</span>
        </button>
    </div>
</template>
