<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue';
import { focusRingClass } from '@/lib/buttons';
import { areRoomSoundsMuted, setRoomSoundsMuted } from '@/lib/roomSounds';

/**
 * The controls of the room of a game, at the end of the line about the turn (or of the waiting room's title): the time
 * left in the turn, the ranking (opened in a dialog), the players of the waiting room (opened in a dialog on phones,
 * `playersLabel`), the pause of the play (its organizer), the freeze of its time (in development), the sounds and the end
 * of the game (its organizer).
 */
defineProps<{
    timer?: string | null;
    isLastSeconds?: boolean;
    showsRanking?: boolean;
    /** In the waiting room: the label of the button opening its players, shown on phones only. */
    playersLabel?: string;
    /** During the play, for the organizer: the button pausing or resuming it. */
    canPause?: boolean;
    isPaused?: boolean;
    /** During the play, in development: the button freezing or unfreezing its time. */
    canFreeze?: boolean;
    isFrozen?: boolean;
    /** During the play, for the organizer: the button ending the game (confirmed by the page). */
    canEnd?: boolean;
}>();

const emit = defineEmits<{
    openRanking: [];
    openPlayers: [];
    togglePause: [];
    toggleFreeze: [];
    end: [];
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
        <button v-if="showsRanking" type="button" :class="[buttonClass, focusRingClass]" aria-haspopup="dialog" @click="emit('openRanking')">
            <AppIcon name="ranking" />
            <span class="sr-only">{{ $t('room.players.ranking') }}</span>
        </button>
        <button
            v-if="canFreeze"
            type="button"
            :class="[buttonClass, focusRingClass, { 'bg-sky-100 text-sky-700 dark:bg-sky-950 dark:text-sky-300': isFrozen }]"
            :aria-pressed="isFrozen"
            :title="isFrozen ? $t('room.freeze.unfreeze') : $t('room.freeze.button')"
            @click="emit('toggleFreeze')"
        >
            <AppIcon name="freeze" />
            <span class="sr-only">{{ isFrozen ? $t('room.freeze.unfreeze') : $t('room.freeze.button') }}</span>
        </button>
        <button v-if="canPause" type="button" :class="[buttonClass, focusRingClass]" :aria-pressed="isPaused" @click="emit('togglePause')">
            <AppIcon :name="isPaused ? 'play' : 'pause'" />
            <span class="sr-only">{{ isPaused ? $t('room.pause.resume') : $t('room.pause.button') }}</span>
        </button>
        <button v-if="playersLabel" type="button" :class="[buttonClass, focusRingClass]" class="sm:hidden" aria-haspopup="dialog" @click="emit('openPlayers')">
            <AppIcon name="players" />
            <span class="sr-only">{{ playersLabel }}</span>
        </button>
        <button type="button" :class="[buttonClass, focusRingClass]" :aria-pressed="!areRoomSoundsMuted" @click="setRoomSoundsMuted(!areRoomSoundsMuted)">
            <AppIcon :name="areRoomSoundsMuted ? 'muted' : 'sound'" />
            <span class="sr-only">{{ $t('room.sounds') }}</span>
        </button>
        <button v-if="canEnd" type="button" :class="[buttonClass, focusRingClass]" aria-haspopup="dialog" :title="$t('room.end.button')" @click="emit('end')">
            <AppIcon name="stop" />
            <span class="sr-only">{{ $t('room.end.button') }}</span>
        </button>
    </div>
</template>
