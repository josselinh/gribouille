<script setup lang="ts">
import { RouterLink } from 'vue-router';
import AppIcon from '@/components/AppIcon.vue';
import CountBadge from '@/components/CountBadge.vue';
import FavoriteButton from '@/components/FavoriteButton.vue';
import GameDateTime from '@/components/GameDateTime.vue';
import GameStatusBadge from '@/components/GameStatusBadge.vue';
import LanguageBadge from '@/components/LanguageBadge.vue';
import UserLink from '@/components/UserLink.vue';
import { formatGameStart } from '@/lib/games';
import type { Game } from '@/types/models';

/**
 * Card of a game, laid out like `ItemCard` (four rows of a card grid's subgrid, see `@/lib/cards`): the language and
 * the date in the tinted header, whose link covers the card; the group or collection it is played on; the badges
 * (seats taken, status, whether the user is registered); then its organizer, for logged-in users. The favorite star
 * sits in the corner, outside the link.
 */
const props = defineProps<{
    game: Game;
}>();

function updateFavorite(isFavorite: boolean): void {
    // The card's parent owns the data; it is kept in sync here so that the star reflects the change at once.
    props.game.is_favorite = isFavorite;
}
</script>

<template>
    <div class="relative row-span-4 grid grid-rows-subgrid">
        <article
            class="relative row-span-4 grid grid-rows-subgrid overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-xs transition hover:border-brand-300 dark:hover:border-brand-700 hover:shadow-sm has-[h3_a:focus-visible]:outline-2 has-[h3_a:focus-visible]:outline-brand-600 dark:has-[h3_a:focus-visible]:outline-brand-400"
            :class="{ 'opacity-70': game.status === 'cancelled' || game.status === 'past' }"
        >
            <header class="card-strip flex min-w-0 items-start gap-2 border-b border-zinc-200 dark:border-zinc-800 bg-zinc-100 dark:bg-zinc-800/70 py-3 pl-4" :class="game.is_favorite === undefined ? 'pr-4' : 'pr-12'">
                <LanguageBadge class="mt-0.5" :language="game.language" />
                <h3 class="min-w-0 font-medium">
                    <RouterLink
                        :to="{ name: 'games.show', params: { id: game.id } }"
                        class="after:absolute after:inset-0 after:rounded-xl focus-visible:outline-none"
                    >
                        <GameDateTime :scheduled-at="game.scheduled_at" :timezone="game.timezone" />
                    </RouterLink>
                </h3>
            </header>
            <p class="flex min-w-0 items-center gap-1.5 px-4 pt-3 text-sm">
                <AppIcon :name="game.resource.kind" class="text-zinc-500 dark:text-zinc-400" />
                <span class="sr-only">{{ $t(`games.playedOn.${game.resource.kind === 'word-groups' ? 'wordGroup' : 'groupCollection'}Label`) }}</span>
                <span class="truncate" :title="game.resource.name">{{ game.resource.name }}</span>
            </p>
            <div class="flex flex-wrap content-start items-center gap-1.5 px-4 pt-2">
                <CountBadge :label="$t('games.seats', { taken: game.players_count, capacity: game.capacity })" />
                <GameStatusBadge :status="game.status" />
                <span
                    v-if="game.is_registered"
                    class="inline-flex shrink-0 items-center rounded-full bg-brand-50 dark:bg-brand-950 px-2 py-0.5 text-xs font-medium text-brand-700 dark:text-brand-300"
                >
                    {{ $t('games.registered') }}
                </span>
            </div>
            <p class="px-4 pt-2 pb-4 text-sm text-zinc-600 dark:text-zinc-400">
                <i18n-t v-if="game.organizer" keypath="games.organizedBy" scope="global">
                    <template #user><UserLink :user="game.organizer" class="relative z-10" /></template>
                </i18n-t>
            </p>
        </article>
        <div v-if="game.is_favorite !== undefined" class="absolute top-3 right-3 z-10">
            <FavoriteButton
                kind="games"
                :id="game.id"
                :name="game.resource.name"
                :date="formatGameStart(game.scheduled_at, game.timezone)"
                :model-value="game.is_favorite"
                @update:model-value="updateFavorite"
            />
        </div>
    </div>
</template>
