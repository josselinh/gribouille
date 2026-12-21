<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import RelativeTime from '@/components/RelativeTime.vue';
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
        class="relative flex flex-col gap-2 rounded-xl border border-emerald-200 dark:border-emerald-900 bg-white dark:bg-zinc-900 p-4 shadow-sm transition-colors hover:border-emerald-400 dark:hover:border-emerald-700"
    >
        <h3 class="flex items-center gap-2 font-semibold">
            <span aria-hidden="true" class="relative flex size-2.5 shrink-0">
                <span class="absolute inline-flex size-full rounded-full bg-emerald-400 opacity-75 motion-safe:animate-ping" />
                <span class="relative inline-flex size-2.5 rounded-full bg-emerald-500" />
            </span>
            <RouterLink :to="{ name: 'games.show', params: { id: game.id } }" class="min-w-0 truncate after:absolute after:inset-0 after:rounded-xl">
                {{ game.title }}
            </RouterLink>
        </h3>
        <p class="text-sm text-emerald-700 dark:text-emerald-400">
            <i18n-t keypath="games.find.ongoing.started" scope="global">
                <template #date><RelativeTime :date="game.scheduled_at" /></template>
            </i18n-t>
            · {{ $t('games.find.ongoing.until', { time: endTime }) }}
        </p>
        <p class="flex flex-wrap items-center gap-x-3 gap-y-1 text-sm text-zinc-500 dark:text-zinc-400">
            <span class="tabular-nums">{{ $t('games.seats', { taken: game.players_count, capacity: game.capacity }) }}</span>
            <span>{{ formatDuration(game.duration_minutes) }}</span>
            <span v-if="game.room?.mode === 'telephone'" class="font-medium text-violet-700 dark:text-violet-300">{{ $t('games.modes.telephone') }}</span>
            <span v-else-if="game.room?.mode === 'impostor'" class="font-medium text-rose-700 dark:text-rose-300">{{ $t('games.modes.impostor') }}</span>
            <span v-else-if="game.room?.only_organizer_draws">{{ $t('games.onlyOrganizerDraws') }}</span>
            <span v-if="game.is_organizer" class="font-medium text-brand-700 dark:text-brand-300">{{ $t('games.organizer') }}</span>
            <span v-else-if="game.is_registered" class="font-medium text-brand-700 dark:text-brand-300">{{ $t('games.registered') }}</span>
            <span v-else-if="seatsLeft > 0" class="font-medium text-emerald-700 dark:text-emerald-400">
                {{ $t('games.find.ongoing.seatsLeft', { n: seatsLeft }, seatsLeft) }}
            </span>
        </p>
    </article>
</template>
