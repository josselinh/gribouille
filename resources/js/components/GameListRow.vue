<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import GameModeIcon from '@/components/GameModeIcon.vue';
import GameStatusBadge from '@/components/GameStatusBadge.vue';
import UserLink from '@/components/UserLink.vue';
import { formatDuration } from '@/lib/games';
import { intlLocale } from '@/lib/i18n';
import type { Game } from '@/types/models';

/**
 * A game card in a list, leading to its page: mode icon and label with status at the top, title, date/time and
 * duration, then seats and whether the user organizes it or is registered (unless `hideRegistered`). Past and cancelled
 * games are slightly faded.
 */
const props = defineProps<{
    game: Game;
    withDate?: boolean;
    hideRegistered?: boolean;
}>();

const schedule = computed(() => {
    const start = new Date(props.game.scheduled_at);
    const timeFormat = new Intl.DateTimeFormat(intlLocale(), { hour: '2-digit', minute: '2-digit' });

    // Not `formatRange`: it adds the dates when the game ends after midnight.
    return {
        date: props.withDate ? new Intl.DateTimeFormat(intlLocale(), { weekday: 'short', day: 'numeric', month: 'short' }).format(start) : null,
        startTime: timeFormat.format(start),
        endTime: timeFormat.format(new Date(props.game.ends_at)),
    };
});
const isFaded = computed(() => props.game.status === 'past' || props.game.status === 'cancelled');
</script>

<template>
    <article
        class="relative flex h-full flex-col gap-2.5 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4 shadow-xs transition-[border-color,box-shadow] hover:border-brand-300 dark:hover:border-brand-700 hover:shadow-sm has-[a:focus-visible]:outline-2 has-[a:focus-visible]:outline-brand-600 dark:has-[a:focus-visible]:outline-brand-400"
        :class="{ 'opacity-65': isFaded }"
    >
        <div class="flex items-center justify-between gap-2">
            <span class="inline-flex min-w-0 items-center gap-1.5 text-xs font-medium text-zinc-600 dark:text-zinc-400">
                <GameModeIcon :mode="game.room.mode" class="size-5 shrink-0" />
                <span class="truncate">{{ $t(`games.modes.${game.room.mode}`) }}</span>
            </span>
            <span
                v-if="game.rescheduled_to_id"
                class="inline-flex shrink-0 items-center rounded-md bg-amber-50 dark:bg-amber-950/60 px-2 py-0.5 text-xs font-medium text-amber-700 dark:text-amber-400"
            >
                {{ $t('games.moved') }}
            </span>
            <GameStatusBadge v-else :status="game.status" />
        </div>

        <h3 class="font-semibold text-zinc-900 dark:text-zinc-100">
            <RouterLink
                :to="{ name: 'games.show', params: { id: game.id } }"
                class="line-clamp-2 after:absolute after:inset-0 after:rounded-xl focus-visible:outline-none"
            >
                {{ game.title }}
            </RouterLink>
        </h3>

        <p class="text-sm text-zinc-600 dark:text-zinc-400 tabular-nums">
            <span v-if="schedule.date" class="first-letter:uppercase">{{ schedule.date }} · </span>
            <span class="whitespace-nowrap">{{ schedule.startTime }} – {{ schedule.endTime }}</span>
            <span class="whitespace-nowrap text-zinc-500 dark:text-zinc-400"> ({{ formatDuration(game.duration_minutes) }})</span>
        </p>

        <p v-if="game.organizer" class="text-xs text-zinc-500 dark:text-zinc-400">
            <i18n-t keypath="games.find.filters.organizerIdChip" scope="global">
                <template #name><UserLink :user="game.organizer" class="relative z-10 font-medium text-zinc-700 dark:text-zinc-300" /></template>
            </i18n-t>
        </p>

        <div class="mt-auto flex flex-wrap items-center justify-between gap-2 pt-1 text-xs">
            <span class="flex flex-wrap items-center gap-x-2 gap-y-1 text-zinc-500 dark:text-zinc-400">
                <span class="whitespace-nowrap tabular-nums">{{ $t('games.seats', { taken: game.players_count, capacity: game.capacity }) }}</span>
                <span v-if="game.room.mode === 'guessing' && game.room.only_organizer_draws" class="whitespace-nowrap">
                    · {{ $t('games.onlyOrganizerDraws') }}
                </span>
            </span>
            <template v-if="!hideRegistered">
                <span
                    v-if="game.is_organizer"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-brand-50 dark:bg-brand-950 px-2 py-0.5 font-medium text-brand-700 dark:text-brand-300"
                >
                    <span aria-hidden="true" class="size-1.5 shrink-0 rounded-full bg-brand-600 dark:bg-brand-400" />
                    {{ $t('games.organizer') }}
                </span>
                <span
                    v-else-if="game.is_registered"
                    class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-zinc-100 dark:bg-zinc-800 px-2 py-0.5 font-medium text-zinc-700 dark:text-zinc-300"
                >
                    <span aria-hidden="true" class="size-1.5 shrink-0 rounded-full bg-brand-600 dark:bg-brand-400" />
                    {{ $t('games.registered') }}
                </span>
            </template>
        </div>
    </article>
</template>
