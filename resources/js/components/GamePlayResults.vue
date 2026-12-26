<script setup lang="ts">
import { computed, onBeforeUnmount, ref, useTemplateRef, watch } from 'vue';
import { gameDrawingUrl, impostorRoundDrawingUrl, telephoneStepDrawingUrl } from '@/api/gamePlays';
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

const isTelephone = computed(() => props.results.mode === 'telephone' || (props.results.telephone_rounds?.length ?? 0) > 0);
const isImpostor = computed(() => props.results.mode === 'impostor' || (props.results.impostor_rounds?.length ?? 0) > 0);
const isIntercept = computed(() => props.results.mode === 'intercept' || (props.results.intercept_rounds?.length ?? 0) > 0);
const isChameleon = computed(() => props.results.mode === 'chameleon' || (props.results.chameleon_rounds?.length ?? 0) > 0);
const isCodenames = computed(() => props.results.mode === 'codenames' || (props.results.codenames_rounds?.length ?? 0) > 0);
const telephoneRounds = computed(() => props.results.telephone_rounds ?? []);
const impostorRounds = computed(() => props.results.impostor_rounds ?? []);
const interceptRounds = computed(() => props.results.intercept_rounds ?? []);
const chameleonRounds = computed(() => props.results.chameleon_rounds ?? []);
const codenamesRounds = computed(() => props.results.codenames_rounds ?? []);
const interceptTeamA = computed(() => props.results.participants.filter((p) => p.team === 'a'));
const interceptTeamB = computed(() => props.results.participants.filter((p) => p.team === 'b'));
const interceptTeamAScore = computed(() => props.results.team_a_score ?? 0);
const interceptTeamBScore = computed(() => props.results.team_b_score ?? 0);
const hasRankedParticipants = computed(
    () => !isTelephone.value && !isIntercept.value && !isCodenames.value && props.results.participants.some((participant) => !props.onlyOrganizerDraws || !participant.is_organizer),
);

const gallery = computed<GameGalleryItem[]>(() => {
    if (isTelephone.value) {
        return telephoneRounds.value.flatMap((round) =>
            round.chains.flatMap((chain) =>
                chain.steps
                    .filter((step) => step.kind === 'draw')
                    .map((step) => ({
                        id: step.id,
                        number: step.step_number,
                        word: chain.word,
                        drawer: step.author,
                        has_drawing: step.has_drawing,
                    })),
            ),
        );
    }
    if (isImpostor.value) {
        return impostorRounds.value.map((round) => ({
            id: round.id,
            number: round.number,
            word: round.word,
            drawer: round.impostor,
            has_drawing: round.has_drawing,
        }));
    }

    return props.results.gallery;
});

const enlargedImpostorRound = computed(() =>
    isImpostor.value && enlarged.value
        ? (impostorRounds.value.find((round) => round.id === enlarged.value?.id) ?? null)
        : null,
);

/** Resolves the image URL for Guessing turns, Telephone steps, or Impostor rounds. */
function drawingUrl(itemId: string): string {
    if (isTelephone.value) {
        return telephoneStepDrawingUrl(props.gameId, itemId);
    }
    if (isImpostor.value) {
        return impostorRoundDrawingUrl(props.gameId, itemId);
    }

    return gameDrawingUrl(props.gameId, itemId);
}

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

        <template v-if="isTelephone && telephoneRounds.length > 0">
            <div v-for="round in telephoneRounds" :key="round.id" class="mt-4 space-y-4">
                <h3 class="font-semibold">{{ $t('room.telephone.round', { n: round.number }) }}</h3>
                <div
                    v-for="chain in round.chains"
                    :key="chain.id"
                    class="rounded-xl border border-zinc-200 bg-zinc-50/50 p-3 sm:p-4 dark:border-zinc-800 dark:bg-zinc-950/40"
                >
                    <div class="flex flex-wrap items-baseline justify-between gap-2">
                        <p class="font-semibold text-zinc-900 dark:text-zinc-100">
                            {{ chain.word }}
                            <span v-if="chain.word_group_name" class="ml-1 text-xs font-normal text-zinc-500 dark:text-zinc-400">
                                ({{ chain.word_group_name }})
                            </span>
                        </p>
                        <span v-if="chain.owner" class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $t('room.telephone.albumOf', { name: chain.owner.name }) }}
                        </span>
                    </div>

                    <ol class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <li
                            v-for="step in chain.steps"
                            :key="step.id"
                            class="overflow-hidden rounded-lg border border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900"
                        >
                            <template v-if="step.kind === 'draw'">
                                <button
                                    v-if="step.has_drawing"
                                    type="button"
                                    :class="['block w-full cursor-zoom-in', focusRingClass]"
                                    :aria-label="$t('room.results.enlarge', { word: chain.word })"
                                    @click="enlarged = { id: step.id, number: step.step_number, word: chain.word, drawer: step.author, has_drawing: true }"
                                >
                                    <img :src="telephoneStepDrawingUrl(gameId, step.id)" :alt="chain.word" loading="lazy" class="aspect-[4/3] w-full bg-white object-contain" />
                                </button>
                                <div v-else class="flex aspect-[4/3] items-center justify-center bg-zinc-50 text-sm text-zinc-500 dark:bg-zinc-950 dark:text-zinc-400">
                                    {{ $t('room.results.noDrawing') }}
                                </div>
                            </template>
                            <div v-else class="flex aspect-[4/3] items-center justify-center p-4 text-center">
                                <p v-if="step.description" class="font-medium text-zinc-900 dark:text-zinc-100">“{{ step.description }}”</p>
                                <p v-else class="text-sm text-zinc-500 italic dark:text-zinc-400">{{ $t('room.telephone.noDescription') }}</p>
                            </div>
                            <div class="flex items-center gap-2 border-t border-zinc-100 px-2.5 py-2 text-xs dark:border-zinc-800">
                                <UserAvatar v-if="step.author" :user="step.author" size="xs" />
                                <span v-if="step.author" class="min-w-0 truncate font-medium">{{ step.author.name }}</span>
                                <span class="ml-auto shrink-0 text-zinc-500 dark:text-zinc-400">
                                    {{ $t(step.kind === 'draw' ? 'room.telephone.kindDraw' : 'room.telephone.kindDescribe') }}
                                </span>
                            </div>
                        </li>
                    </ol>
                </div>
            </div>
        </template>

        <template v-else-if="isIntercept">
            <div class="mt-4 rounded-xl border border-zinc-200 bg-zinc-50/60 p-4 text-center dark:border-zinc-800 dark:bg-zinc-950/40">
                <p class="text-sm font-medium text-zinc-500 dark:text-zinc-400">
                    {{
                        interceptTeamAScore > interceptTeamBScore
                            ? $t('room.intercept.results.teamAWins')
                            : interceptTeamBScore > interceptTeamAScore
                              ? $t('room.intercept.results.teamBWins')
                              : $t('room.intercept.results.draw')
                    }}
                </p>
                <div class="mt-2 flex items-center justify-center gap-6 text-2xl font-bold tabular-nums">
                    <span class="text-blue-600 dark:text-blue-400">{{ $t('room.intercept.teamA') }}: {{ interceptTeamAScore }}</span>
                    <span class="text-zinc-400">–</span>
                    <span class="text-rose-600 dark:text-rose-400">{{ $t('room.intercept.teamB') }}: {{ interceptTeamBScore }}</span>
                </div>
                <div class="mt-4 grid gap-3 sm:grid-cols-2 text-left">
                    <div class="rounded-lg border border-blue-200 bg-blue-50/50 p-3 dark:border-blue-900/50 dark:bg-blue-950/20">
                        <p class="text-xs font-semibold uppercase tracking-wide text-blue-700 dark:text-blue-300">{{ $t('room.intercept.teamA') }}</p>
                        <ul class="mt-1.5 space-y-1 text-sm">
                            <li v-for="player in interceptTeamA" :key="player.id" class="flex items-center gap-2">
                                <UserAvatar :user="player" size="xs" />
                                <span class="truncate">{{ player.name }}</span>
                            </li>
                        </ul>
                    </div>
                    <div class="rounded-lg border border-rose-200 bg-rose-50/50 p-3 dark:border-rose-900/50 dark:bg-rose-950/20">
                        <p class="text-xs font-semibold uppercase tracking-wide text-rose-700 dark:text-rose-300">{{ $t('room.intercept.teamB') }}</p>
                        <ul class="mt-1.5 space-y-1 text-sm">
                            <li v-for="player in interceptTeamB" :key="player.id" class="flex items-center gap-2">
                                <UserAvatar :user="player" size="xs" />
                                <span class="truncate">{{ player.name }}</span>
                            </li>
                        </ul>
                    </div>
                </div>
            </div>

            <div v-if="interceptRounds.length > 0" class="mt-6 space-y-3">
                <h3 class="font-semibold">{{ $t('room.intercept.results.roundsTitle') }}</h3>
                <div
                    v-for="round in interceptRounds"
                    :key="round.id"
                    class="rounded-xl border border-zinc-200 bg-white p-3 sm:p-4 dark:border-zinc-800 dark:bg-zinc-900"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="rounded-md bg-zinc-100 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                                {{ $t('room.intercept.turnRound', { turn: round.turn_number, round: round.number, total: interceptRounds.length }) }}
                            </span>
                            <span class="font-semibold text-zinc-900 dark:text-zinc-100">{{ round.word }}</span>
                            <span v-if="round.word_group_name" class="text-xs text-zinc-500 dark:text-zinc-400">({{ round.word_group_name }})</span>
                        </div>
                        <span
                            class="rounded-full px-2 py-0.5 text-xs font-medium"
                            :class="round.word_found ? 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-zinc-100 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400'"
                        >
                            {{ $t(round.word_found ? 'room.intercept.wordFound' : 'room.intercept.wordMissed') }}
                        </span>
                    </div>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2 text-sm">
                        <div>
                            <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">
                                {{ $t('room.intercept.attackingClues') }} ({{ $t(round.attacking_team === 'a' ? 'room.intercept.teamA' : 'room.intercept.teamB') }}: {{ $t('room.intercept.pointsAwarded', round.attacking_points) }})
                            </p>
                            <div class="mt-1 flex flex-wrap gap-1.5">
                                <span
                                    v-for="clue in round.attacking_clues"
                                    :key="clue.id"
                                    class="rounded-md border px-2 py-0.5 text-xs"
                                    :class="clue.is_matched ? 'border-amber-400 bg-amber-50 text-amber-900 dark:border-amber-700 dark:bg-amber-950/40 dark:text-amber-200' : 'border-zinc-200 bg-zinc-50 text-zinc-800 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200'"
                                >
                                    {{ clue.text }}
                                </span>
                            </div>
                        </div>
                        <div>
                            <p class="text-xs font-medium text-zinc-500 dark:text-zinc-400">
                                {{ $t('room.intercept.defendingClues') }} ({{ $t(round.attacking_team === 'a' ? 'room.intercept.teamB' : 'room.intercept.teamA') }}: {{ $t('room.intercept.pointsAwarded', round.defending_points) }})
                            </p>
                            <div class="mt-1 flex flex-wrap gap-1.5">
                                <span
                                    v-for="clue in round.defending_clues"
                                    :key="clue.id"
                                    class="rounded-md border border-zinc-200 bg-zinc-50 px-2 py-0.5 text-xs text-zinc-800 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                                >
                                    {{ clue.text }}
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </template>

        <template v-else-if="isCodenames">
            <div class="mt-4 rounded-xl border border-zinc-200 bg-zinc-50/60 p-4 text-center dark:border-zinc-800 dark:bg-zinc-950/40">
                <p class="text-sm font-medium text-zinc-500 dark:text-zinc-400">
                    {{
                        interceptTeamAScore > interceptTeamBScore
                            ? $t('room.intercept.results.teamAWins')
                            : interceptTeamBScore > interceptTeamAScore
                              ? $t('room.intercept.results.teamBWins')
                              : $t('room.intercept.results.draw')
                    }}
                </p>
                <div class="mt-2 flex items-center justify-center gap-6 text-2xl font-bold tabular-nums">
                    <span class="text-blue-600 dark:text-blue-400">{{ $t('room.intercept.teamA') }}: {{ interceptTeamAScore }}</span>
                    <span class="text-zinc-400">–</span>
                    <span class="text-rose-600 dark:text-rose-400">{{ $t('room.intercept.teamB') }}: {{ interceptTeamBScore }}</span>
                </div>
            </div>

            <div v-if="codenamesRounds.length > 0" class="mt-6 space-y-3">
                <h3 class="font-semibold">{{ $t('room.intercept.results.roundsTitle') }}</h3>
                <div
                    v-for="round in codenamesRounds"
                    :key="round.id"
                    class="rounded-xl border border-zinc-200 bg-white p-3 sm:p-4 dark:border-zinc-800 dark:bg-zinc-900"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="rounded-md bg-zinc-100 px-2 py-0.5 text-xs font-medium dark:bg-zinc-800">
                            {{ $t('room.codenames.round', { n: round.number }) }}
                        </span>
                        <span v-if="round.outcome" class="text-xs font-medium text-zinc-700 dark:text-zinc-300">
                            {{ $t(`room.codenames.outcomes.${round.outcome}`) }}
                        </span>
                    </div>
                </div>
            </div>
        </template>

        <template v-else-if="isChameleon && chameleonRounds.length > 0">
            <h3 :class="[hasRankedParticipants ? 'mt-6' : 'mt-4', 'font-semibold']">{{ $t('room.intercept.results.roundsTitle') }}</h3>
            <div class="mt-2 space-y-3">
                <div
                    v-for="round in chameleonRounds"
                    :key="round.id"
                    class="rounded-xl border border-zinc-200 bg-white p-3 sm:p-4 dark:border-zinc-800 dark:bg-zinc-900"
                >
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="rounded-md bg-zinc-100 px-2 py-0.5 text-xs font-medium dark:bg-zinc-800">
                                {{ $t('room.chameleon.round', { n: round.number }) }}
                            </span>
                            <span class="font-semibold">{{ round.secret_word }}</span>
                            <span v-if="round.secret_word_group_name" class="text-xs text-zinc-500">({{ round.secret_word_group_name }})</span>
                        </div>
                        <span v-if="round.outcome" class="text-xs font-medium text-zinc-600 dark:text-zinc-300">
                            {{ $t(`room.chameleon.outcomes.${round.outcome}`) }}
                        </span>
                    </div>
                    <p v-if="round.chameleon" class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">
                        {{ $t('room.chameleon.chameleonWas', { name: round.chameleon.name }) }}
                        <template v-if="round.guessed_word"> · {{ $t('room.chameleon.guessedWord', { word: round.guessed_word }) }}</template>
                    </p>
                    <div v-if="round.clues.length > 0" class="mt-2 flex flex-wrap gap-1.5">
                        <span
                            v-for="clue in round.clues"
                            :key="clue.id"
                            class="rounded-md border border-zinc-200 bg-zinc-50 px-2 py-0.5 text-xs dark:border-zinc-700 dark:bg-zinc-800"
                        >
                            <strong>{{ clue.author?.name ?? '?' }}:</strong> {{ clue.text }}
                        </span>
                    </div>
                </div>
            </div>
        </template>

        <template v-else-if="isImpostor && impostorRounds.length > 0">
            <h3 :class="[hasRankedParticipants ? 'mt-6' : 'mt-4', 'font-semibold']">{{ $t('room.results.gallery') }}</h3>
            <ul class="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="round in impostorRounds" :key="round.id" class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-800">
                    <button
                        v-if="round.has_drawing"
                        type="button"
                        :class="['block w-full cursor-zoom-in', focusRingClass]"
                        :aria-label="$t('room.results.enlarge', { word: round.word })"
                        @click="enlarged = { id: round.id, number: round.number, word: round.word, drawer: round.impostor, has_drawing: true }"
                    >
                        <img :src="impostorRoundDrawingUrl(gameId, round.id)" :alt="round.word" loading="lazy" class="aspect-[4/3] w-full bg-white object-contain" />
                    </button>
                    <div v-else class="flex aspect-[4/3] items-center justify-center bg-zinc-50 text-sm text-zinc-500 dark:bg-zinc-950 dark:text-zinc-400">
                        {{ $t('room.results.noDrawing') }}
                    </div>
                    <div class="space-y-0.5 px-2.5 py-2 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <span class="truncate font-medium">
                                {{ round.word }}
                                <span v-if="round.word_group_name" class="ml-1 text-xs font-normal text-zinc-500 dark:text-zinc-400">
                                    ({{ round.word_group_name }})
                                </span>
                            </span>
                            <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400">{{ $t('room.telephone.round', { n: round.number }) }}</span>
                        </div>
                        <p v-if="round.outcome" class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $t(`room.impostor.outcomes.${round.outcome}`) }}
                            <template v-if="round.impostor"> · {{ round.impostor.name }}</template>
                        </p>
                        <div v-if="round.players && round.players.length > 0" class="flex flex-wrap gap-1 pt-1">
                            <span
                                v-for="player in round.players"
                                :key="player.id"
                                class="inline-flex items-center gap-1 rounded-full border border-zinc-200 bg-zinc-50 px-2 py-0.5 text-[11px] text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/70 dark:text-zinc-300"
                            >
                                <span class="size-2 shrink-0 rounded-full border border-black/15" :style="{ backgroundColor: player.color }" />
                                <span>{{ player.name }}</span>
                                <span v-if="player.is_impostor" class="text-[10px] font-semibold text-rose-600 dark:text-rose-400">
                                    ({{ $t('room.impostor.impostorBadge') }})
                                </span>
                            </span>
                        </div>
                    </div>
                </li>
            </ul>
        </template>

        <template v-else-if="gallery.length > 0">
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
                        <img :src="drawingUrl(item.id)" :alt="item.word" loading="lazy" class="aspect-[4/3] w-full bg-white object-contain" />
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
                            <img :src="drawingUrl(item.id)" :alt="item.word" loading="lazy" class="size-full rounded-lg bg-white object-contain" />
                        </div>
                    </div>
                </div>
                <div v-if="enlargedImpostorRound?.players?.length || enlarged.drawer || drawings.length > 1" class="mt-3 flex flex-wrap items-center justify-between gap-3">
                    <div v-if="enlargedImpostorRound?.players?.length" class="flex flex-wrap gap-1.5">
                        <span
                            v-for="player in enlargedImpostorRound.players"
                            :key="player.id"
                            class="inline-flex items-center gap-1 rounded-full border border-zinc-200 bg-zinc-50 px-2 py-0.5 text-xs text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/70 dark:text-zinc-300"
                        >
                            <span class="size-2 shrink-0 rounded-full border border-black/15" :style="{ backgroundColor: player.color }" />
                            <span>{{ player.name }}</span>
                            <span v-if="player.is_impostor" class="text-[10px] font-semibold text-rose-600 dark:text-rose-400">
                                ({{ $t('room.impostor.impostorBadge') }})
                            </span>
                        </span>
                    </div>
                    <div v-else-if="enlarged.drawer" class="flex min-w-0 items-center gap-2">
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
