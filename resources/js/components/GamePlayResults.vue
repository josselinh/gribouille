<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useTemplateRef, watch } from 'vue';
import { gameDrawingUrl } from '@/api/gamePlays';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomRanking from '@/components/GameRoomRanking.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import UserAvatar from '@/components/UserAvatar.vue';
import { focusRingClass } from '@/lib/buttons';
import { listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import { useAuthStore } from '@/stores/auth';
import type { GameGalleryItem, GameResults } from '@/types/models';

/**
 * The results of the play of a game's room, on the page of the game once it is over: its ranking, then the drawings
 * of its turns with their word and drawer (a turn whose drawer left before sending it shows none). A drawing opens
 * larger in a dialog, browsed by swiping, with the keyboard, or with the navigation bar below it.
 */
const props = defineProps<{
    gameId: string;
    results: GameResults;
    onlyOrganizerDraws?: boolean;
}>();

const auth = useAuthStore();

const hasRankedParticipants = computed(() => props.results.participants.some((participant) => !props.onlyOrganizerDraws || !participant.is_organizer));

const gallery = computed(() => props.results.gallery);

/** The drawings that can be browsed in the dialog: those that were sent. */
const drawings = computed(() => gallery.value.filter((item) => item.has_drawing));

/** The drawing shown larger in a dialog, until it is closed. */
const enlarged = ref<GameGalleryItem | null>(null);
const enlargedIndex = computed(() => drawings.value.findIndex((item) => item.id === enlarged.value?.id));

watch(
    () => props.gameId,
    () => {
        enlarged.value = null;
    },
);

/** Shows the previous (-1) or next (1) drawing, looping around the gallery. */
function browse(step: -1 | 1): void {
    const count = drawings.value.length;
    if (count > 1 && enlargedIndex.value !== -1) {
        enlarged.value = drawings.value[(enlargedIndex.value + step + count) % count]!;
    }
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
        // The row of drawings would otherwise scroll on its own too when it has the focus.
        event.preventDefault();
        browse(event.key === 'ArrowLeft' ? -1 : 1);
    }
}

watch(enlarged, (item, previous) => {
    if (item !== null && previous === null) {
        window.addEventListener('keydown', onKeydown);
    } else if (item === null) {
        window.removeEventListener('keydown', onKeydown);
    }
});
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));

/** The row of the dialog holding every drawing side by side, swiped from one to the next. */
const row = useTemplateRef<HTMLDivElement>('row');

/* Brings the enlarged drawing into view: on opening the dialog, and on browsing with the arrows or the keyboard. */
watch(
    [enlargedIndex, row],
    ([index, element]) => {
        if (element && index !== -1 && Math.round(element.scrollLeft / element.clientWidth) !== index) {
            element.scrollTo({ left: index * element.clientWidth, behavior: 'instant' });
        }
    },
    { flush: 'post' },
);

/** A swipe makes the drawing now in view the enlarged one, so that the title and the drawer follow. */
function onRowScroll(): void {
    const element = row.value;
    const item = element ? drawings.value[Math.round(element.scrollLeft / element.clientWidth)] : undefined;
    if (item && enlarged.value !== null) {
        enlarged.value = item;
    }
}

const navButtonClass = [
    'flex size-8 pointer-coarse:size-10 items-center justify-center rounded-lg border border-zinc-200 bg-white text-zinc-700 transition-colors hover:border-brand-300 hover:bg-brand-50 hover:text-brand-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:border-brand-700 dark:hover:bg-brand-950 dark:hover:text-brand-300',
    focusRingClass,
];

const isEnlarged = computed({
    get: () => enlarged.value !== null,
    set: (open: boolean) => {
        if (!open) {
            enlarged.value = null;
        }
    },
});
</script>

<template>
    <section :class="listPanelClass" aria-labelledby="game-results-title">
        <div :class="listPanelHeaderClass">
            <h2 id="game-results-title" class="text-lg font-semibold">{{ $t('room.results.title') }}</h2>
        </div>

        <template v-if="hasRankedParticipants">
            <h3 class="mt-4 font-semibold">{{ $t('room.results.ranking') }}</h3>
            <GameRoomRanking class="mt-2" :participants="results.participants" :turn="null" :my-id="auth.user?.id ?? ''" :shows-presence="false" :links-users="auth.isVerified" :only-organizer-draws="onlyOrganizerDraws" />
        </template>

        <template v-if="gallery.length > 0">
            <h3 :class="[hasRankedParticipants ? 'mt-6' : 'mt-4', 'font-semibold']">{{ $t('room.results.gallery') }}</h3>
            <ul class="mt-2 grid grid-cols-2 gap-3 sm:grid-cols-3">
                <li v-for="item in gallery" :key="item.id" class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-800">
                    <button
                        v-if="item.has_drawing"
                        type="button"
                        :class="['block w-full cursor-zoom-in', focusRingClass]"
                        :aria-label="$t('room.results.enlarge', { word: item.word })"
                        @click="enlarged = item"
                    >
                        <img :src="gameDrawingUrl(gameId, item.id)" :alt="item.word" loading="lazy" class="aspect-[4/3] w-full bg-white object-contain" />
                    </button>
                    <div v-else class="flex aspect-[4/3] items-center justify-center bg-zinc-50 text-sm text-zinc-500 dark:bg-zinc-950 dark:text-zinc-400">
                        {{ $t('room.results.noDrawing') }}
                    </div>
                    <div class="flex items-center gap-2 px-2.5 py-2 text-sm">
                        <UserAvatar v-if="item.drawer" :user="item.drawer" size="xs" />
                        <p class="min-w-0 truncate">
                            <span class="font-medium">{{ item.word }}</span>
                            <span v-if="item.drawer" class="text-zinc-500 dark:text-zinc-400"> · {{ $t('room.results.drawnBy', { name: item.drawer.name }) }}</span>
                        </p>
                    </div>
                </li>
            </ul>
        </template>

        <ModalDialog v-model:open="isEnlarged" :title="enlarged?.word ?? ''" is-wide>
            <template v-if="enlarged">
                <div class="mx-auto w-full max-w-[min(100%,calc((100dvh-14rem)*4/3))]">
                    <div
                        ref="row"
                        class="flex snap-x snap-mandatory overflow-x-auto overflow-y-hidden overscroll-x-contain [scrollbar-width:none] [&::-webkit-scrollbar]:hidden"
                        @scroll.passive="onRowScroll"
                    >
                        <div v-for="item in drawings" :key="item.id" class="aspect-[4/3] w-full shrink-0 snap-center snap-always" :aria-hidden="item.id !== enlarged.id">
                            <img :src="gameDrawingUrl(gameId, item.id)" :alt="item.word" loading="lazy" class="size-full rounded-lg bg-white object-contain" />
                        </div>
                    </div>
                </div>
                <div v-if="enlarged.drawer || drawings.length > 1" class="mt-3 flex items-center justify-between gap-3">
                    <div v-if="enlarged.drawer" class="flex min-w-0 items-center gap-2">
                        <UserAvatar :user="enlarged.drawer" size="sm" />
                        <p class="min-w-0 truncate">{{ $t('room.results.drawnBy', { name: enlarged.drawer.name }) }}</p>
                    </div>
                    <div v-if="drawings.length > 1" class="ml-auto flex shrink-0 items-center gap-1.5" role="group" :aria-label="$t('room.results.gallery')">
                        <button type="button" :class="navButtonClass" :aria-label="$t('room.results.previous')" @click="browse(-1)">
                            <AppIcon name="chevron-left" class="size-5" />
                        </button>
                        <span class="min-w-[3.5rem] text-center text-sm font-medium tabular-nums text-zinc-700 dark:text-zinc-300">
                            {{ enlargedIndex + 1 }} / {{ drawings.length }}
                        </span>
                        <button type="button" :class="navButtonClass" :aria-label="$t('room.results.next')" @click="browse(1)">
                            <AppIcon name="chevron-right" class="size-5" />
                        </button>
                    </div>
                </div>
            </template>
            <template #title-end>
                <button
                    type="button"
                    :class="['rounded-md p-1 text-zinc-500 hover:bg-zinc-100 hover:text-zinc-700 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-200', focusRingClass]"
                    :aria-label="$t('common.close')"
                    @click="isEnlarged = false"
                >
                    <AppIcon name="close" class="size-5" />
                </button>
            </template>
        </ModalDialog>
    </section>
</template>
