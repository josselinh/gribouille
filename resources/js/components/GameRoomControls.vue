<script setup lang="ts">
import { computed, ref } from 'vue';
import AppIcon from '@/components/AppIcon.vue';
import MenuBackdrop from '@/components/MenuBackdrop.vue';
import { focusRingClass } from '@/lib/buttons';
import { areRoomSoundsMuted, setRoomSoundsMuted } from '@/lib/roomSounds';

/**
 * The controls of the room of a game, at the end of the line about the turn (or of the waiting room's title): the time
 * left in the turn, the rules dialog button, the ranking (opened in a dialog), the players of the waiting room (opened
 * in a dialog on phones, `playersLabel`), the pause of the play (its organizer), the sounds and the end of the game
 * (its organizer). On phones (`< sm`), secondary actions collapse into a `⋯` dropdown so the round title stays readable.
 */
const props = withDefaults(
    defineProps<{
        timer?: string | null;
        isLastSeconds?: boolean;
        showsRules?: boolean;
        showsRanking?: boolean;
        showsPlayers?: boolean;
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
        showsFullscreen?: boolean;
        isFullscreen?: boolean;
        /** Button leaving the room (confirmed by the page). */
        canLeave?: boolean;
    }>(),
    {
        canDownload: true,
        showsSounds: true,
    },
);

const emit = defineEmits<{
    openRules: [];
    openRanking: [];
    openPlayers: [];
    togglePause: [];
    end: [];
    download: [];
    toggleFullscreen: [];
    leave: [];
}>();

const isMenuOpen = ref(false);

const hasMobileMenuItems = computed(() =>
    Boolean(props.showsRules || props.playersLabel || props.canPause || props.showsSounds || props.showsDownload || props.showsFullscreen || props.canEnd || props.canLeave),
);

function runFromMenu(action: () => void): void {
    isMenuOpen.value = false;
    action();
}

const buttonBaseClass = 'flex size-9 items-center justify-center rounded-lg disabled:opacity-40';
const buttonToneClass = 'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-zinc-100';
const buttonClass = `${buttonBaseClass} ${buttonToneClass}`;
const menuItemClass =
    'flex w-full items-center gap-2.5 px-3 py-2 text-left text-sm text-zinc-700 hover:bg-zinc-100 disabled:opacity-40 dark:text-zinc-200 dark:hover:bg-zinc-800';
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
        <button
            v-if="showsRules"
            type="button"
            class="hidden sm:inline-flex h-9 shrink-0 items-center justify-center gap-1.5 rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 text-xs font-medium text-zinc-700 transition-colors hover:bg-zinc-100 hover:text-zinc-900 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700 dark:hover:text-zinc-100"
            :class="focusRingClass"
            aria-haspopup="dialog"
            :aria-label="$t('games.rules.title')"
            :title="$t('games.rules.title')"
            @click="emit('openRules')"
        >
            <AppIcon name="info" class="size-4!" />
            <span>{{ $t('room.rules.button') }}</span>
        </button>
        <button v-if="showsRanking" type="button" :class="[buttonClass, focusRingClass]" aria-haspopup="dialog" @click="emit('openRanking')">
            <AppIcon name="ranking" />
            <span class="sr-only">{{ $t('room.players.ranking') }}</span>
        </button>
        <button
            v-if="showsPlayers"
            type="button"
            :class="[buttonClass, focusRingClass]"
            aria-haspopup="dialog"
            :title="$t('room.players.title')"
            @click="emit('openPlayers')"
        >
            <AppIcon name="players" />
            <span class="sr-only">{{ $t('room.players.title') }}</span>
        </button>
        <button
            v-if="canPause"
            type="button"
            class="hidden sm:flex"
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
        <button
            v-if="showsSounds"
            type="button"
            class="hidden sm:flex"
            :class="[buttonClass, focusRingClass]"
            :aria-pressed="!areRoomSoundsMuted"
            @click="setRoomSoundsMuted(!areRoomSoundsMuted)"
        >
            <AppIcon :name="areRoomSoundsMuted ? 'muted' : 'sound'" />
            <span class="sr-only">{{ $t('room.sounds') }}</span>
        </button>
        <button
            v-if="showsDownload"
            type="button"
            class="hidden sm:flex"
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
            class="hidden sm:flex"
            :class="[buttonClass, focusRingClass]"
            :aria-pressed="isFullscreen"
            :title="isFullscreen ? $t('room.fullscreen.exit') : $t('room.fullscreen.enter')"
            @click="emit('toggleFullscreen')"
        >
            <AppIcon :name="isFullscreen ? 'exit-fullscreen' : 'fullscreen'" />
            <span class="sr-only">{{ isFullscreen ? $t('room.fullscreen.exit') : $t('room.fullscreen.enter') }}</span>
        </button>
        <button v-if="canEnd" type="button" class="hidden sm:flex" :class="[buttonClass, focusRingClass]" aria-haspopup="dialog" :title="$t('room.end.button')" @click="emit('end')">
            <AppIcon name="stop" />
            <span class="sr-only">{{ $t('room.end.button') }}</span>
        </button>
        <button
            v-if="canLeave"
            type="button"
            class="hidden sm:flex"
            :class="[buttonClass, focusRingClass]"
            :aria-label="$t('room.leave.button')"
            :title="$t('room.leave.button')"
            @click="emit('leave')"
        >
            <AppIcon name="close" />
        </button>

        <!-- Mobile overflow menu -->
        <div v-if="hasMobileMenuItems" class="relative sm:hidden" :class="isMenuOpen && 'z-40'">
            <MenuBackdrop :is-shown="isMenuOpen" @close="isMenuOpen = false" />
            <button
                type="button"
                class="relative z-20"
                :class="[buttonClass, focusRingClass]"
                aria-haspopup="menu"
                :aria-expanded="isMenuOpen"
                :aria-label="$t('common.actions')"
                @click="isMenuOpen = !isMenuOpen"
            >
                <AppIcon name="more" />
            </button>
            <div
                v-if="isMenuOpen"
                role="menu"
                class="absolute right-0 z-20 mt-1.5 min-w-52 overflow-hidden rounded-xl border border-zinc-200 bg-white py-1 shadow-lg dark:border-zinc-700 dark:bg-zinc-900"
            >
                <button v-if="showsRules" type="button" role="menuitem" :class="[menuItemClass, focusRingClass]" @click="runFromMenu(() => emit('openRules'))">
                    <AppIcon name="info" class="size-4! text-zinc-500 dark:text-zinc-400" />
                    <span>{{ $t('games.rules.title') }}</span>
                </button>
                <button v-if="playersLabel" type="button" role="menuitem" :class="[menuItemClass, focusRingClass]" @click="runFromMenu(() => emit('openPlayers'))">
                    <AppIcon name="players" class="size-4! text-zinc-500 dark:text-zinc-400" />
                    <span>{{ playersLabel }}</span>
                </button>
                <button v-if="showsSounds" type="button" role="menuitem" :class="[menuItemClass, focusRingClass]" @click="runFromMenu(() => setRoomSoundsMuted(!areRoomSoundsMuted))">
                    <AppIcon :name="areRoomSoundsMuted ? 'muted' : 'sound'" class="size-4! text-zinc-500 dark:text-zinc-400" />
                    <span>{{ $t('room.sounds') }}</span>
                </button>
                <button v-if="showsDownload" type="button" role="menuitem" :disabled="!canDownload" :class="[menuItemClass, focusRingClass]" @click="runFromMenu(() => emit('download'))">
                    <AppIcon name="download" class="size-4! text-zinc-500 dark:text-zinc-400" />
                    <span>{{ $t('draw.download') }}</span>
                </button>
                <button v-if="showsFullscreen" type="button" role="menuitem" :class="[menuItemClass, focusRingClass]" @click="runFromMenu(() => emit('toggleFullscreen'))">
                    <AppIcon :name="isFullscreen ? 'exit-fullscreen' : 'fullscreen'" class="size-4! text-zinc-500 dark:text-zinc-400" />
                    <span>{{ isFullscreen ? $t('room.fullscreen.exit') : $t('room.fullscreen.enter') }}</span>
                </button>
                <button
                    v-if="canPause"
                    type="button"
                    role="menuitem"
                    class="border-t border-zinc-100 dark:border-zinc-800"
                    :class="[menuItemClass, focusRingClass, isPaused && 'text-amber-700 dark:text-amber-300']"
                    @click="runFromMenu(() => emit('togglePause'))"
                >
                    <AppIcon :name="isPaused ? 'play' : 'pause'" class="size-4!" />
                    <span>{{ isPaused ? $t('room.pause.resume') : $t('room.pause.button') }}</span>
                </button>
                <button
                    v-if="canEnd"
                    type="button"
                    role="menuitem"
                    class="text-red-600 hover:bg-red-50 dark:text-red-400 dark:hover:bg-red-950/40"
                    :class="[menuItemClass, focusRingClass]"
                    @click="runFromMenu(() => emit('end'))"
                >
                    <AppIcon name="stop" class="size-4!" />
                    <span>{{ $t('room.end.button') }}</span>
                </button>
                <button
                    v-if="canLeave"
                    type="button"
                    role="menuitem"
                    class="border-t border-zinc-100 dark:border-zinc-800"
                    :class="[menuItemClass, focusRingClass]"
                    @click="runFromMenu(() => emit('leave'))"
                >
                    <AppIcon name="close" class="size-4! text-zinc-500 dark:text-zinc-400" />
                    <span>{{ $t('room.leave.button') }}</span>
                </button>
            </div>
        </div>
    </div>
</template>
