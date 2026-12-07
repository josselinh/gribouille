<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import CountBadge from '@/components/CountBadge.vue';
import GameDateTime from '@/components/GameDateTime.vue';
import GameStatusBadge from '@/components/GameStatusBadge.vue';
import UserLink from '@/components/UserLink.vue';
import VisibilityBadge from '@/components/VisibilityBadge.vue';
import { formatDuration } from '@/lib/games';
import { useAuthStore } from '@/stores/auth';
import type { Game } from '@/types/models';

/**
 * Card of a game, a compact take on the title card of its page: the title in a tinted header, when it starts and how
 * long it lasts, the badges (visibility, seats, state, to come included, a moved game being told apart from a cancelled one), then
 * "Organized by X" unless `hideOrganizer` (the user's own games). With `withRole` (a list mixing the user's games with
 * others'), a badge tells the games they organize or registered for. Built like `ItemCard`: in a card grid
 * (`cardGridItemClass` on the `<li>`), its four parts are the rows of a subgrid, lined up across a grid row, and
 * the title's link is stretched over the whole card while the organizer's link stays usable on top of it.
 */
const props = defineProps<{
    game: Game;
    hideOrganizer?: boolean;
    withRole?: boolean;
}>();

const auth = useAuthStore();
/** The user's part in the game, for `withRole`. */
const role = computed(() => {
    if (!props.withRole) {
        return null;
    }
    if (props.game.organizer && props.game.organizer.id === auth.user?.id) {
        return 'organizer';
    }

    return props.game.is_registered ? 'registered' : null;
});
</script>

<template>
    <article
        class="relative row-span-4 grid grid-rows-subgrid overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-xs transition hover:border-brand-300 dark:hover:border-brand-700 hover:shadow-sm has-[h3_a:focus-visible]:outline-2 has-[h3_a:focus-visible]:outline-brand-600 dark:has-[h3_a:focus-visible]:outline-brand-400"
    >
        <!-- `card-strip`: tinted in turn by the "Colourful" style (app.css). -->
        <header class="card-strip flex min-w-0 items-center gap-2 border-b border-zinc-200 dark:border-zinc-800 bg-zinc-100 dark:bg-zinc-800/70 px-4 py-3">
            <h3 class="min-w-0 truncate font-medium" :title="game.title">
                <RouterLink :to="{ name: 'games.show', params: { id: game.id } }" class="after:absolute after:inset-0 after:rounded-xl focus-visible:outline-none">
                    {{ game.title }}
                </RouterLink>
            </h3>
        </header>
        <p class="px-4 pt-3 text-sm font-medium">
            <GameDateTime :scheduled-at="game.scheduled_at" :timezone="game.timezone" />
            <span class="font-normal text-zinc-500 dark:text-zinc-400">
                · {{ $t('games.show.duration', { duration: formatDuration(game.duration_minutes) }) }}
            </span>
        </p>
        <div class="flex flex-wrap content-start items-center gap-1.5 px-4 pt-2" :class="{ 'pb-4': hideOrganizer || !game.organizer }">
            <VisibilityBadge :visibility="game.visibility" />
            <CountBadge :label="$t('games.seats', { taken: game.players_count, capacity: game.capacity })" />
            <span
                v-if="game.rescheduled_to_id"
                class="inline-flex shrink-0 items-center rounded-full bg-amber-50 dark:bg-amber-950/60 px-2 py-0.5 text-xs font-medium text-amber-700 dark:text-amber-400"
            >
                {{ $t('games.moved') }}
            </span>
            <GameStatusBadge v-else :status="game.status" with-upcoming />
            <span
                v-if="role"
                class="inline-flex shrink-0 items-center rounded-full bg-brand-50 dark:bg-brand-950/60 px-2 py-0.5 text-xs font-medium text-brand-700 dark:text-brand-300"
            >
                {{ role === 'organizer' ? $t('games.index.roles.organizer') : $t('games.registered') }}
            </span>
        </div>
        <p v-if="!hideOrganizer && game.organizer" class="px-4 pt-2 pb-4 text-sm text-zinc-600 dark:text-zinc-400">
            <i18n-t keypath="games.organizedBy" scope="global">
                <template #user><UserLink :user="game.organizer" class="relative z-10" /></template>
            </i18n-t>
        </p>
        <div v-else aria-hidden="true"></div>
    </article>
</template>
