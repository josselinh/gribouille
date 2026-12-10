<script setup lang="ts">
import { computed, ref } from 'vue';
import { fetchGamePlay, gameDrawingUrl } from '@/api/gamePlays';
import GameRoomRanking from '@/components/GameRoomRanking.vue';
import { listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import { useAuthStore } from '@/stores/auth';
import type { GamePlay } from '@/types/models';

/**
 * The results of the play of a game's room, on the page of the game once it is over: its ranking, then the drawings
 * of its turns with their word and drawer (a turn whose drawer left before sending it shows none).
 */
const props = defineProps<{
    gameId: string;
}>();

const auth = useAuthStore();
const play = ref<GamePlay | null>(null);

fetchGamePlay(props.gameId)
    .then((loaded) => (play.value = loaded))
    .catch(() => undefined);

const gallery = computed(() => play.value?.gallery ?? []);
</script>

<template>
    <section v-if="play" :class="listPanelClass" aria-labelledby="game-results-title">
        <div :class="listPanelHeaderClass">
            <h2 id="game-results-title" class="text-lg font-semibold">{{ $t('room.results.title') }}</h2>
        </div>

        <h3 class="mt-4 font-semibold">{{ $t('room.results.ranking') }}</h3>
        <GameRoomRanking class="mt-2" :participants="play.participants" :turn="null" :my-id="auth.user?.id ?? ''" :shows-presence="false" />

        <template v-if="gallery.length > 0">
            <h3 class="mt-6 font-semibold">{{ $t('room.results.gallery') }}</h3>
            <ul class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-3">
                <li v-for="item in gallery" :key="item.id" class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-800">
                    <img
                        v-if="item.has_drawing"
                        :src="gameDrawingUrl(gameId, item.id)"
                        :alt="item.word"
                        loading="lazy"
                        class="aspect-[4/3] w-full bg-white object-contain"
                    />
                    <div v-else class="flex aspect-[4/3] items-center justify-center bg-zinc-50 text-sm text-zinc-500 dark:bg-zinc-950 dark:text-zinc-400">
                        {{ $t('room.results.noDrawing') }}
                    </div>
                    <p class="px-2 py-1.5 text-sm">
                        <span class="font-medium">{{ item.word }}</span>
                        <span v-if="item.drawer" class="text-zinc-500 dark:text-zinc-400"> · {{ $t('room.results.drawnBy', { name: item.drawer.name }) }}</span>
                    </p>
                </li>
            </ul>
        </template>
    </section>
</template>
