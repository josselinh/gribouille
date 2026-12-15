<script setup lang="ts">
import AppIcon, { type IconName } from '@/components/AppIcon.vue';
import { focusRingClass } from '@/lib/buttons';
import { areRoomSoundsMuted, setRoomSoundsMuted } from '@/lib/roomSounds';
import type { DrawingToolsPosition } from '@/types/models';

/**
 * The controls of the room of a game, at the end of the line about the turn (or of the waiting room's title): the time
 * left in the turn, the ranking (opened in a dialog), the players of the waiting room (opened in a dialog on phones,
 * `playersLabel`), the pause of the play (its organizer), the sounds and the end of the game (its organizer).
 */
withDefaults(
    defineProps<{
        timer?: string | null;
        isLastSeconds?: boolean;
        showsRanking?: boolean;
        /** In the waiting room: the label of the button opening its players, shown on phones only. */
        playersLabel?: string;
        /** During the play, for the organizer: the button pausing or resuming it. */
        canPause?: boolean;
        isPaused?: boolean;
        /** During the play, for the organizer: the button ending the game (confirmed by the page). */
        canEnd?: boolean;
        showsDownload?: boolean;
        canDownload?: boolean;
        showsSounds?: boolean;
        showsToolsPosition?: boolean;
        toolsPosition?: DrawingToolsPosition;
        showsFullscreen?: boolean;
        isFullscreen?: boolean;
    }>(),
    {
        canDownload: true,
        showsSounds: true,
        toolsPosition: 'right',
    },
);

const emit = defineEmits<{
    openRanking: [];
    openPlayers: [];
    togglePause: [];
    end: [];
    download: [];
    toggleToolsPosition: [];
    toggleFullscreen: [];
}>();

const buttonBaseClass = 'flex size-9 items-center justify-center rounded-lg disabled:opacity-40';
const buttonToneClass = 'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-zinc-100';
const buttonClass = `${buttonBaseClass} ${buttonToneClass}`;

const TOOLS_POSITION_LABEL_KEYS: Record<DrawingToolsPosition, string> = {
    right: 'room.tools.moveLeft',
    left: 'room.tools.splitSides',
    split: 'room.tools.moveRight',
};

const TOOLS_POSITION_ICONS: Record<DrawingToolsPosition, IconName> = {
    right: 'tools-right',
    left: 'tools-left',
    split: 'tools-split',
};
</script>

<template>
    <div class="flex shrink-0 items-center gap-1">
        <span
            v-if="timer || isPaused"
            class="mr-1 inline-flex items-center gap-1.5 rounded-md px-2 py-1 text-sm font-semibold tabular-nums"
            :class="
                isPaused
                    ? 'bg-amber-100 text-amber-800 ring-1 ring-inset ring-amber-300/70 dark:bg-amber-950 dark:text-amber-300 dark:ring-amber-800'
                    : isLastSeconds
                      ? 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300'
                      : 'bg-zinc-100 dark:bg-zinc-800'
            "
            :title="isPaused ? $t('room.pause.veil') : undefined"
            role="timer"
        >
            <template v-if="isPaused">
                <AppIcon name="pause" class="size-3.5! shrink-0" />
                <span :class="timer ? 'hidden sm:inline' : undefined">{{ $t('room.pause.paused') }}</span>
                <span v-if="timer" class="hidden sm:inline" aria-hidden="true">·</span>
            </template>
            <span v-if="timer">{{ timer }}</span>
            <span v-if="isPaused" class="sr-only">{{ $t('room.pause.veil') }}</span>
        </span>
        <button v-if="showsRanking" type="button" :class="[buttonClass, focusRingClass]" aria-haspopup="dialog" @click="emit('openRanking')">
            <AppIcon name="ranking" />
            <span class="sr-only">{{ $t('room.players.ranking') }}</span>
        </button>
        <button
            v-if="canPause"
            type="button"
            :class="[
                buttonBaseClass,
                focusRingClass,
                isPaused
                    ? 'bg-amber-100 text-amber-800 hover:bg-amber-200 hover:text-amber-900 dark:bg-amber-950 dark:text-amber-300 dark:hover:bg-amber-900 dark:hover:text-amber-200'
                    : buttonToneClass,
            ]"
            :aria-pressed="isPaused"
            :title="isPaused ? $t('room.pause.resume') : $t('room.pause.button')"
            @click="emit('togglePause')"
        >
            <AppIcon :name="isPaused ? 'play' : 'pause'" />
            <span class="sr-only">{{ isPaused ? $t('room.pause.resume') : $t('room.pause.button') }}</span>
        </button>
        <button v-if="playersLabel" type="button" :class="[buttonClass, focusRingClass]" class="sm:hidden" aria-haspopup="dialog" @click="emit('openPlayers')">
            <AppIcon name="players" />
            <span class="sr-only">{{ playersLabel }}</span>
        </button>
        <button
            v-if="showsSounds"
            type="button"
            :class="[buttonClass, focusRingClass]"
            :aria-pressed="!areRoomSoundsMuted"
            @click="setRoomSoundsMuted(!areRoomSoundsMuted)"
        >
            <AppIcon :name="areRoomSoundsMuted ? 'muted' : 'sound'" />
            <span class="sr-only">{{ $t('room.sounds') }}</span>
        </button>
        <button
            v-if="showsToolsPosition"
            type="button"
            :class="[buttonClass, focusRingClass]"
            :aria-pressed="toolsPosition !== 'right'"
            :title="$t(TOOLS_POSITION_LABEL_KEYS[toolsPosition])"
            @click="emit('toggleToolsPosition')"
        >
            <AppIcon :name="TOOLS_POSITION_ICONS[toolsPosition]" />
            <span class="sr-only">{{ $t(TOOLS_POSITION_LABEL_KEYS[toolsPosition]) }}</span>
        </button>
        <button
            v-if="showsDownload"
            type="button"
            :class="[buttonClass, focusRingClass]"
            :disabled="!canDownload"
            :title="$t('draw.download')"
            @click="emit('download')"
        >
            <AppIcon name="download" />
            <span class="sr-only">{{ $t('draw.download') }}</span>
        </button>
        <button
            v-if="showsFullscreen"
            type="button"
            :class="[buttonClass, focusRingClass]"
            :aria-pressed="isFullscreen"
            :title="isFullscreen ? $t('room.fullscreen.exit') : $t('room.fullscreen.enter')"
            @click="emit('toggleFullscreen')"
        >
            <AppIcon :name="isFullscreen ? 'exit-fullscreen' : 'fullscreen'" />
            <span class="sr-only">{{ isFullscreen ? $t('room.fullscreen.exit') : $t('room.fullscreen.enter') }}</span>
        </button>
        <button v-if="canEnd" type="button" :class="[buttonClass, focusRingClass]" aria-haspopup="dialog" :title="$t('room.end.button')" @click="emit('end')">
            <AppIcon name="stop" />
            <span class="sr-only">{{ $t('room.end.button') }}</span>
        </button>
    </div>
</template>
