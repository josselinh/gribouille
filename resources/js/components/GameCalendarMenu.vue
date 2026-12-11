<script setup lang="ts">
import { nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { gameCalendarFileUrl } from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import { useDropdownMenu } from '@/composables/useDropdownMenu';
import { menuItemClass, secondaryButtonClass } from '@/lib/buttons';
import { googleCalendarUrl } from '@/lib/games';
import type { Game } from '@/types/models';

/**
 * "Calendar" button of the actions of a game, opening a menu: the event in Google Calendar, or the `.ics` file for the
 * other calendars. The menu is a manual popover placed under the button, so that the scrolling row of the actions
 * (`ScrollingRow`) does not clip it; it closes when the page scrolls or its size changes.
 */
const props = defineProps<{
    game: Game;
    /** Address of the page of the game, written in the event. */
    pageUrl: string;
}>();

const { isOpen, close, toggle, onFocusOut, onKeydown } = useDropdownMenu();

const button = ref<HTMLButtonElement | null>(null);
const menu = ref<HTMLElement | null>(null);
const position = ref({ top: 0, left: 0 });

const MENU_WIDTH = 224;
const MARGIN = 8;

function place(): void {
    const rect = button.value?.getBoundingClientRect();
    if (!rect) {
        return;
    }
    position.value = {
        top: rect.bottom + MARGIN,
        left: Math.max(MARGIN, Math.min(rect.left, window.innerWidth - MENU_WIDTH - MARGIN)),
    };
}

watch(isOpen, async (open) => {
    if (open) {
        place();
        await nextTick();
        menu.value?.showPopover();
        window.addEventListener('scroll', close, { capture: true, passive: true });
        window.addEventListener('resize', close);
    } else {
        if (menu.value?.matches(':popover-open')) {
            menu.value.hidePopover();
        }
        window.removeEventListener('scroll', close, { capture: true });
        window.removeEventListener('resize', close);
    }
});

onBeforeUnmount(close);
</script>

<template>
    <div class="relative" @focusout="onFocusOut" @keydown="onKeydown">
        <button
            ref="button"
            type="button"
            :class="secondaryButtonClass"
            aria-haspopup="menu"
            :aria-expanded="isOpen"
            :aria-controls="`calendar-menu-${props.game.id}`"
            @click="toggle"
        >
            <AppIcon name="calendar" />
            {{ $t('games.calendar.button') }}
        </button>
        <div
            :id="`calendar-menu-${props.game.id}`"
            ref="menu"
            popover="manual"
            role="menu"
            class="fixed inset-auto m-0 w-56 rounded-xl px-0 border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 py-1 text-zinc-900 dark:text-zinc-100 shadow-lg"
            :style="{ top: `${position.top}px`, left: `${position.left}px` }"
        >
            <a :href="googleCalendarUrl(props.game, props.pageUrl)" target="_blank" rel="noopener noreferrer" role="menuitem" :class="menuItemClass" @click="close">
                <AppIcon name="calendar" class="text-zinc-500 dark:text-zinc-400" />
                {{ $t('games.calendar.google') }}
            </a>
            <a :href="gameCalendarFileUrl(props.game.id)" download role="menuitem" :class="menuItemClass" @click="close">
                <AppIcon name="export" class="text-zinc-500 dark:text-zinc-400" />
                {{ $t('games.calendar.ics') }}
            </a>
        </div>
    </div>
</template>
