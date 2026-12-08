<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import AppIcon from '@/components/AppIcon.vue';
import GameStatusBadge from '@/components/GameStatusBadge.vue';
import { intlLocale } from '@/lib/i18n';
import type { Game } from '@/types/models';

/**
 * A game on one line, leading to its page: when it starts on the device (its time, or its date too with `withDate`),
 * its title, seats (from `sm`) and state, a moved game being told apart from a cancelled one, and whether the
 * user is registered unless `hideRegistered`. Past and cancelled games are faded.
 */
const props = defineProps<{
    game: Game;
    withDate?: boolean;
    hideRegistered?: boolean;
}>();

const start = computed(() => {
    const date = new Date(props.game.scheduled_at);
    const time = new Intl.DateTimeFormat(intlLocale(), { hour: '2-digit', minute: '2-digit' }).format(date);

    return props.withDate ? { date: new Intl.DateTimeFormat(intlLocale(), { weekday: 'short', day: 'numeric', month: 'short' }).format(date), time } : { date: null, time };
});
const isFaded = computed(() => props.game.status === 'past' || props.game.status === 'cancelled');
</script>

<template>
    <RouterLink
        :to="{ name: 'games.show', params: { id: game.id } }"
        class="-mx-2 flex items-center gap-3 rounded-lg px-2 py-2 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-800/60"
        :class="{ 'opacity-60': isFaded }"
    >
        <span v-if="start.date" class="w-24 shrink-0 text-zinc-600 dark:text-zinc-400 first-letter:uppercase sm:w-28">{{ start.date }}</span>
        <span class="w-12 shrink-0 font-medium tabular-nums">{{ start.time }}</span>
        <span class="min-w-0 flex-1 truncate">{{ game.title }}</span>
        <span class="flex shrink-0 items-center gap-1.5">
            <span class="hidden text-zinc-500 dark:text-zinc-400 sm:inline">{{ $t('games.seats', { taken: game.players_count, capacity: game.capacity }) }}</span>
            <span
                v-if="game.rescheduled_to_id"
                class="inline-flex shrink-0 items-center rounded-full bg-amber-50 dark:bg-amber-950/60 px-2 py-0.5 text-xs font-medium text-amber-700 dark:text-amber-400"
            >
                {{ $t('games.moved') }}
            </span>
            <GameStatusBadge v-else :status="game.status" />
            <span
                v-if="game.is_registered && !hideRegistered"
                class="inline-flex items-center gap-1.5 rounded-md bg-zinc-100 dark:bg-zinc-800 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:text-zinc-300"
            >
                <span aria-hidden="true" class="size-1.5 shrink-0 rounded-full bg-brand-600 dark:bg-brand-400" />
                {{ $t('games.registered') }}
            </span>
            <AppIcon name="arrow-down" class="-rotate-90 text-zinc-400 dark:text-zinc-500" />
        </span>
    </RouterLink>
</template>
