<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import { fetchGames } from '@/api/games';
import GameCard from '@/components/GameCard.vue';
import { cardGridItemClass } from '@/lib/cards';
import { listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import type { Game } from '@/types/models';

/**
 * The ongoing games and those to come using a group, or a group of a collection, on the page of that item: the soonest
 * first, as cards, with a link to all its games on the Games page when there are more. Shown only when there is a game
 * to come, so that the page stays as it was otherwise; a failure to load shows nothing either.
 */
const props = defineProps<{
    kind: 'word-groups' | 'group-collections';
    id: string;
}>();

const PREVIEW_SIZE = 3;

const games = ref<Game[]>([]);
const total = ref(0);

const filter = computed(() => (props.kind === 'word-groups' ? { wordGroup: props.id } : { groupCollection: props.id }));
const allGamesLink = computed(() => ({
    name: 'games.index',
    query: props.kind === 'word-groups' ? { word_group: props.id } : { group_collection: props.id },
}));

watch(
    () => props.id,
    async (id) => {
        games.value = [];
        total.value = 0;
        try {
            const result = await fetchGames({ status: ['ongoing', 'upcoming'], ...filter.value, page: 1, perPage: PREVIEW_SIZE });
            if (id === props.id) {
                games.value = result.data;
                total.value = result.meta.total;
            }
        } catch {
            /* Nothing to show. */
        }
    },
    { immediate: true },
);
</script>

<template>
    <section v-if="games.length" :class="listPanelClass" :aria-labelledby="`${kind}-games-title`">
        <div :class="listPanelHeaderClass">
            <h2 :id="`${kind}-games-title`" class="text-lg font-semibold">
                {{ $t(`games.related.title.${kind}`) }}
                <span class="font-normal text-zinc-500 dark:text-zinc-400">({{ total }})</span>
            </h2>
            <RouterLink :to="allGamesLink" class="text-sm font-medium text-brand-700 dark:text-brand-300 hover:underline">
                {{ $t('games.related.all') }}
            </RouterLink>
        </div>
        <ul class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="game in games" :key="game.id" :class="cardGridItemClass">
                <GameCard :game="game" with-role />
            </li>
        </ul>
    </section>
</template>
