<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import { fetchGames } from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import { deviceTimeZone, formatGameStart } from '@/lib/games';
import type { Game } from '@/types/models';

/**
 * One line under the header of a group's or collection's page telling its ongoing games and those to come: how many,
 * the next one (leading to its page; one ongoing is told so), and a link to all its games on the Games page. Shown only
 * when there is such a game, so that the page stays as it was otherwise; a failure to load shows nothing either.
 */
const props = defineProps<{
    kind: 'word-groups' | 'group-collections';
    id: string;
}>();

const nextGame = ref<Game | null>(null);
const total = ref(0);

const allGamesLink = computed(() => ({
    name: 'games.index',
    query: props.kind === 'word-groups' ? { word_group: props.id } : { group_collection: props.id },
}));

watch(
    () => props.id,
    async (id) => {
        nextGame.value = null;
        total.value = 0;
        try {
            const result = await fetchGames({
                status: ['ongoing', 'upcoming'],
                ...(props.kind === 'word-groups' ? { wordGroup: id } : { groupCollection: id }),
                page: 1,
                perPage: 1,
            });
            if (id === props.id) {
                nextGame.value = result.data[0] ?? null;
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
    <p
        v-if="nextGame"
        class="flex flex-wrap items-center gap-x-2 gap-y-1 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 px-4 py-3 text-sm shadow-xs"
    >
        <AppIcon name="calendar" class="shrink-0 text-zinc-500 dark:text-zinc-400" />
        <span class="font-medium">{{ $t(`games.related.count.${kind}`, { count: total }, total) }}</span>
        <span class="text-zinc-500 max-sm:hidden dark:text-zinc-400">·</span>
        <RouterLink :to="{ name: 'games.show', params: { id: nextGame.id } }" class="min-w-0 text-zinc-600 dark:text-zinc-400 underline decoration-dotted underline-offset-2 hover:text-zinc-900 dark:hover:text-zinc-100">
            {{
                nextGame.status === 'ongoing'
                    ? $t('games.related.ongoing', { title: nextGame.title })
                    : $t('games.related.next', { title: nextGame.title, date: formatGameStart(nextGame.scheduled_at, deviceTimeZone()) })
            }}
        </RouterLink>
        <RouterLink :to="allGamesLink" class="ml-auto shrink-0 font-medium text-brand-700 dark:text-brand-300 hover:underline">
            {{ $t('games.related.all') }}
        </RouterLink>
    </p>
</template>
