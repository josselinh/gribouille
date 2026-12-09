<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import AppIcon from '@/components/AppIcon.vue';
import GameStatusBadge from '@/components/GameStatusBadge.vue';
import { intlLocale } from '@/lib/i18n';
import type { Game } from '@/types/models';

/**
 * A game on one line (two on phones: the time under the date, the seats and badges under the title), leading to its
 * page: when it starts on the device (its time, or its date too with `withDate`), its title, seats and state, a moved
 * game being told apart from a cancelled one, and whether the user organizes it or is registered unless
 * `hideRegistered`. Past and cancelled games are faded.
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
        <!-- Phones: the date over the time, then the title over the seats and badges, on every row. Larger screens: one line. -->
        <span class="flex shrink-0 flex-col sm:w-auto sm:flex-row sm:items-center sm:gap-3" :class="start.date ? 'w-24' : 'w-12'">
            <span v-if="start.date" class="text-zinc-600 dark:text-zinc-400 first-letter:uppercase sm:w-28">{{ start.date }}</span>
            <span class="font-medium tabular-nums sm:w-12">{{ start.time }}</span>
        </span>
        <span class="flex min-w-0 flex-1 flex-col gap-1 sm:flex-row sm:items-center sm:gap-3">
            <span class="min-w-0 truncate sm:flex-1">{{ game.title }}</span>
            <span class="flex flex-wrap items-center gap-1.5 sm:shrink-0">
                <span class="whitespace-nowrap text-zinc-500 dark:text-zinc-400 tabular-nums">{{ $t('games.seats', { taken: game.players_count, capacity: game.capacity }) }}</span>
                <span
                    v-if="game.rescheduled_to_id"
                    class="inline-flex shrink-0 items-center rounded-md bg-amber-50 dark:bg-amber-950/60 px-2 py-0.5 text-xs font-medium text-amber-700 dark:text-amber-400"
                >
                    {{ $t('games.moved') }}
                </span>
                <GameStatusBadge v-else :status="game.status" />
                <template v-if="!hideRegistered">
                    <span
                        v-if="game.is_organizer"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-brand-50 dark:bg-brand-950 px-2 py-0.5 text-xs font-medium text-brand-700 dark:text-brand-300"
                    >
                        <span aria-hidden="true" class="size-1.5 shrink-0 rounded-full bg-brand-600 dark:bg-brand-400" />
                        {{ $t('games.organizer') }}
                    </span>
                    <span
                        v-else-if="game.is_registered"
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-zinc-100 dark:bg-zinc-800 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:text-zinc-300"
                    >
                        <span aria-hidden="true" class="size-1.5 shrink-0 rounded-full bg-brand-600 dark:bg-brand-400" />
                        {{ $t('games.registered') }}
                    </span>
                </template>
            </span>
        </span>
        <AppIcon name="arrow-down" class="shrink-0 -rotate-90 text-zinc-400 dark:text-zinc-500" />
    </RouterLink>
</template>
