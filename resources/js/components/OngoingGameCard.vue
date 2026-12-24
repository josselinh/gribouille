<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import GameModeIcon from '@/components/GameModeIcon.vue';
import RelativeTime from '@/components/RelativeTime.vue';
import UserLink from '@/components/UserLink.vue';
import { formatDuration } from '@/lib/games';
import { intlLocale } from '@/lib/i18n';
import type { Game } from '@/types/models';

/**
 * A game being played, on a card of "Right now" in "Find a game": a green dot pulsing (still without reduced motion),
 * its title, since when it started and until when it lasts on the device, its seats and length, whether the user
 * organizes it or plays it; the whole card leads to its page.
 */
const props = defineProps<{
    game: Game;
}>();

const endTime = computed(() => new Intl.DateTimeFormat(intlLocale(), { hour: '2-digit', minute: '2-digit' }).format(new Date(props.game.ends_at)));
const seatsLeft = computed(() => Math.max(0, props.game.capacity - props.game.players_count));
</script>

<template>
    <article
        class="relative flex h-full flex-col gap-2.5 rounded-xl border border-emerald-200 dark:border-emerald-900 bg-white dark:bg-zinc-900 p-4 shadow-xs transition-[border-color,box-shadow] hover:border-emerald-400 dark:hover:border-emerald-700 hover:shadow-sm has-[a:focus-visible]:outline-2 has-[a:focus-visible]:outline-emerald-600 dark:has-[a:focus-visible]:outline-emerald-400"
    >
        <div class="flex items-center justify-between gap-2">
            <span class="inline-flex min-w-0 items-center gap-1.5 text-xs font-medium text-zinc-600 dark:text-zinc-400">
                <GameModeIcon :mode="game.room.mode" class="size-5 shrink-0" />
                <span class="truncate">{{ $t(`games.modes.${game.room.mode}`) }}</span>
            </span>
            <span class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-emerald-50 dark:bg-emerald-950/60 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-400">
                <span aria-hidden="true" class="relative flex size-2 shrink-0">
                    <span class="absolute inline-flex size-full rounded-full bg-emerald-400 opacity-75 motion-safe:animate-ping" />
                    <span class="relative inline-flex size-2 rounded-full bg-emerald-500" />
                </span>
                {{ $t('games.status.ongoing') }}
            </span>
        </div>

        <h3 class="font-semibold text-zinc-900 dark:text-zinc-100">
            <RouterLink
                :to="{ name: 'games.show', params: { id: game.id } }"
                class="line-clamp-2 after:absolute after:inset-0 after:rounded-xl focus-visible:outline-none"
            >
                {{ game.title }}
            </RouterLink>
        </h3>

        <p class="text-sm text-emerald-700 dark:text-emerald-400 tabular-nums">
            <i18n-t keypath="games.find.ongoing.started" scope="global">
                <template #date><RelativeTime :date="game.scheduled_at" /></template>
            </i18n-t>
            · {{ $t('games.find.ongoing.until', { time: endTime }) }}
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
            <span
                v-else-if="seatsLeft > 0"
                class="inline-flex shrink-0 items-center rounded-md bg-emerald-50 dark:bg-emerald-950/60 px-2 py-0.5 font-medium text-emerald-700 dark:text-emerald-400"
            >
                {{ $t('games.find.ongoing.seatsLeft', { n: seatsLeft }, seatsLeft) }}
            </span>
        </div>
    </article>
</template>
