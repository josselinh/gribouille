<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { fetchGame } from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import GameRoomCanvas from '@/components/GameRoomCanvas.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomRanking from '@/components/GameRoomRanking.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import { useGameRoom } from '@/composables/useGameRoom';
import { usePageTitle } from '@/composables/usePageTitle';
import { useRoomDevice } from '@/composables/useRoomDevice';
import { useToasts } from '@/composables/useToasts';
import { focusRingClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { deviceTimeZone, formatGameStart } from '@/lib/games';
import { areRoomSoundsMuted, setRoomSoundsMuted, unlockRoomSounds } from '@/lib/roomSounds';
import type { Game, GamePlayParticipant } from '@/types/models';

/**
 * The room of a game played on Gribouille, on a page of its own (no header nor footer, so that the canvas gets the
 * room it needs on a phone): its waiting room until the play is launched, then the play itself, portrait first (the
 * canvas on top, the drawer's tools or the chat under it) and side by side in landscape. Once the play is over, the
 * players go back to the page of the game, which shows its ranking and gallery. The organizer excludes a player, the
 * others vote to (from the ranking, or the waiting room), and the players report the drawing being drawn.
 */
const route = useRoute();
const router = useRouter();
const { t } = useI18n();
const { showToast } = useToasts();

const gameId = String(route.params.id);
const game = ref<Game | null>(null);
const room = useGameRoom(gameId);
const { play, turn, myId, lines, isDrawer, hasGuessed, isOrganizer, connectedCount, secondsLeft, channel, connectionStatus } = room;
const { canGoFullscreen, isFullscreen, toggleFullscreen } = useRoomDevice();

usePageTitle(() => game.value?.title);

fetchGame(gameId)
    .then((loaded) => (game.value = loaded))
    .catch(() => undefined);

const participants = computed(() => play.value?.participants ?? []);
const drawerName = computed(() => participants.value.find((participant) => participant.id === turn.value?.drawer_id)?.name ?? '');
const timer = computed(() => {
    if (secondsLeft.value === null) {
        return null;
    }

    return `${Math.floor(secondsLeft.value / 60)}:${String(secondsLeft.value % 60).padStart(2, '0')}`;
});
const isLastSeconds = computed(() => turn.value?.status === 'drawing' && (secondsLeft.value ?? 99) <= 10);
const lettersCount = computed(() => turn.value?.hint?.filter((character) => character === null || /[\p{L}\p{N}]/u.test(character)).length ?? 0);
const chatFieldLabel = computed(() => (turn.value?.status === 'drawing' && !isDrawer.value && !hasGuessed.value ? t('room.chat.guess') : t('room.chat.message')));

/* The waiting room: the registered players, those connected first. */
const lobbyPlayers = computed(() => {
    const connected = new Set(participants.value.filter((participant) => participant.is_connected).map((participant) => participant.id));
    const players = game.value?.players ?? participants.value.map(({ id, name }) => ({ id, name }));

    return [...players]
        .sort((first, second) => Number(connected.has(second.id)) - Number(connected.has(first.id)))
        .map((player) => ({ ...player, isConnected: connected.has(player.id), participant: participants.value.find((participant) => participant.id === player.id) }));
});
const automaticStart = computed(() => {
    if (!game.value) {
        return null;
    }

    return formatGameStart(new Date(Date.parse(game.value.scheduled_at) + 5 * 60 * 1000).toISOString(), deviceTimeZone());
});

/* Excluding a player (the organizer) or voting to (the others), confirmed; taking back a vote is not. */
const moderated = ref<GamePlayParticipant | null>(null);
const isConfirmingModeration = ref(false);
const myVotes = computed(() => play.value?.my_exclusion_votes ?? []);
const moderationTexts = computed(() => {
    const participant = moderated.value;
    if (participant === null) {
        return { title: '', message: '', confirm: '' };
    }
    if (isOrganizer.value) {
        return {
            title: t('room.moderation.excludeTitle', { name: participant.name }),
            message: t('room.moderation.excludeMessage', { name: participant.name }),
            confirm: t('room.moderation.excludeConfirm'),
        };
    }

    return {
        title: t('room.moderation.voteTitle', { name: participant.name }),
        message: t('room.moderation.voteMessage', { name: participant.name, needed: participant.exclusion_votes_needed }),
        confirm: t('room.moderation.voteConfirm'),
    };
});

function moderate(participant: GamePlayParticipant): void {
    actionError.value = null;
    if (!isOrganizer.value && myVotes.value.includes(participant.id)) {
        void act(() => room.withdrawExclusionVote(participant.id));

        return;
    }
    moderated.value = participant;
    isRankingOpen.value = false;
    isConfirmingModeration.value = true;
}

async function confirmModeration(): Promise<void> {
    const participant = moderated.value;
    if (participant === null) {
        return;
    }
    await act(() => room.exclude(participant.id));
    if (actionError.value === null) {
        isConfirmingModeration.value = false;
        showToast(isOrganizer.value ? t('room.moderation.excluded', { name: participant.name }) : t('room.moderation.voted', { name: participant.name }));
    }
}

/* Reporting the drawing being drawn, with a copy of it as the device shows it. */
const canvasRef = ref<InstanceType<typeof GameRoomCanvas> | null>(null);
const isConfirmingReport = ref(false);
const canReport = computed(() => turn.value?.status === 'drawing' && !isDrawer.value);

async function reportDrawing(): Promise<void> {
    await act(async () => {
        const drawing = await canvasRef.value?.snapshot();
        if (!drawing) {
            throw new Error('No drawing');
        }
        await room.report(drawing);
    });
    if (actionError.value === null) {
        isConfirmingReport.value = false;
        showToast(t('room.report.done'));
    }
}

const isRankingOpen = ref(false);
const isConfirmingEnd = ref(false);
const actionError = ref<string | null>(null);
const isActing = ref(false);

async function act(action: () => Promise<void>): Promise<void> {
    isActing.value = true;
    actionError.value = null;
    try {
        await action();
    } catch (error) {
        actionError.value = isAxiosError(error) ? (Object.values(error.response?.data?.errors ?? {}).flat()[0] as string | undefined) ?? error.response?.data?.message ?? t('common.unexpectedError') : t('common.unexpectedError');
    } finally {
        isActing.value = false;
    }
}

async function endPlay(): Promise<void> {
    await act(room.end);
    isConfirmingEnd.value = false;
}

/* Once the play is over, the room closes: everyone goes to the page of the game. */
watch(
    () => play.value?.status,
    (status) => {
        if (status === 'ended') {
            void router.replace({ name: 'games.show', params: { id: gameId } });
            showToast(t('room.ended'), 'info');
        }
    },
);
</script>

<template>
    <div
        class="flex flex-col overflow-hidden bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100"
        style="height: var(--room-height, 100dvh)"
        @pointerdown.once="unlockRoomSounds"
        @keydown.once="unlockRoomSounds"
    >
        <header class="flex h-12 shrink-0 items-center gap-2 border-b border-zinc-200 bg-white px-2 dark:border-zinc-800 dark:bg-zinc-900">
            <RouterLink :to="{ name: 'games.show', params: { id: gameId } }" class="flex items-center gap-1 rounded-lg px-2 py-1.5 text-sm" :class="focusRingClass">
                <AppIcon name="leave" />
                <span>{{ $t('room.quit') }}</span>
            </RouterLink>
            <h1 class="min-w-0 flex-1 truncate text-sm font-semibold">{{ game?.title ?? $t('room.title') }}</h1>
            <span
                v-if="timer && play?.status === 'playing' && room.loadStatus.value === 'loaded'"
                class="rounded-md px-2 py-1 text-sm font-semibold tabular-nums"
                :class="isLastSeconds ? 'bg-red-100 text-red-700 dark:bg-red-950 dark:text-red-300' : 'bg-zinc-100 dark:bg-zinc-800'"
                role="timer"
            >
                {{ timer }}
            </span>
            <button
                v-if="play?.status === 'playing' && room.loadStatus.value === 'loaded'"
                type="button"
                class="flex size-9 items-center justify-center rounded-lg landscape:xl:hidden"
                :class="focusRingClass"
                aria-haspopup="dialog"
                @click="isRankingOpen = true"
            >
                <AppIcon name="ranking" />
                <span class="sr-only">{{ $t('room.players.ranking') }}</span>
            </button>
            <button
                type="button"
                class="flex size-9 items-center justify-center rounded-lg"
                :class="focusRingClass"
                :aria-pressed="!areRoomSoundsMuted"
                @click="setRoomSoundsMuted(!areRoomSoundsMuted)"
            >
                <AppIcon :name="areRoomSoundsMuted ? 'muted' : 'sound'" />
                <span class="sr-only">{{ $t('room.sounds') }}</span>
            </button>
            <button
                v-if="canGoFullscreen"
                type="button"
                class="flex size-9 items-center justify-center rounded-lg"
                :class="focusRingClass"
                :aria-pressed="isFullscreen"
                @click="toggleFullscreen"
            >
                <AppIcon name="fullscreen" />
                <span class="sr-only">{{ $t('room.fullscreen') }}</span>
            </button>
        </header>

        <p v-if="connectionStatus === 'reconnecting' || connectionStatus === 'disconnected'" class="shrink-0 bg-amber-100 px-3 py-1 text-center text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200" role="status">
            {{ $t('room.reconnecting') }}
        </p>

        <!-- Loading, or a room the user cannot enter. -->
        <div v-if="room.loadStatus.value !== 'loaded' || play === null" class="flex flex-1 flex-col items-center justify-center gap-4 p-6 text-center">
            <p v-if="room.loadStatus.value === 'loading'" class="text-zinc-500 dark:text-zinc-400">{{ $t('room.loading') }}</p>
            <template v-else>
                <p>{{ $t(`room.unavailable.${room.loadStatus.value}`) }}</p>
                <RouterLink :to="{ name: 'games.show', params: { id: gameId } }" :class="secondaryButtonClass">{{ $t('room.backToGame') }}</RouterLink>
            </template>
        </div>

        <!-- The waiting room. -->
        <main v-else-if="play.status === 'lobby'" class="mx-auto flex min-h-0 w-full max-w-3xl flex-1 flex-col gap-3 overflow-y-auto p-3 landscape:flex-row">
            <section class="flex flex-col gap-3 landscape:w-1/2">
                <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <h2 class="text-lg font-semibold">{{ $t('room.lobby.title') }}</h2>
                    <p v-if="game" class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                        {{ $t('room.lobby.scheduled', { date: formatGameStart(game.scheduled_at, deviceTimeZone()) }) }}
                    </p>
                    <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">
                        {{ $t('room.lobby.settings', { seconds: play.settings.turn_seconds, choices: play.settings.word_choices, letters: play.settings.revealed_letters }) }}
                    </p>
                </div>
                <div class="rounded-lg border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                    <h2 class="font-semibold">
                        {{ $t('room.lobby.players', { connected: connectedCount, registered: lobbyPlayers.length }) }}
                    </h2>
                    <ul class="mt-2 space-y-1 text-sm">
                        <li v-for="player in lobbyPlayers" :key="player.id" class="flex min-h-8 items-center gap-2" :class="{ 'text-zinc-400 dark:text-zinc-500': !player.isConnected }">
                            <span class="size-2 rounded-full" :class="player.isConnected ? 'bg-emerald-500' : 'bg-zinc-300 dark:bg-zinc-600'" aria-hidden="true" />
                            <span class="min-w-0 flex-1 truncate">{{ player.id === myId ? $t('room.players.me', { name: player.name }) : player.name }}</span>
                            <span v-if="player.participant?.is_excluded" class="text-xs">{{ $t('room.players.excluded') }}</span>
                            <span v-else-if="!player.isConnected" class="text-xs">{{ $t('room.lobby.notThere') }}</span>
                            <span v-if="player.participant && player.participant.exclusion_votes > 0 && !player.participant.is_excluded" class="text-xs text-zinc-500 dark:text-zinc-400">
                                {{ $t('room.players.votes', { votes: player.participant.exclusion_votes, needed: player.participant.exclusion_votes_needed }) }}
                            </span>
                            <button
                                v-if="player.participant && player.id !== myId && !player.participant.is_organizer && !player.participant.is_excluded"
                                type="button"
                                class="flex size-8 shrink-0 items-center justify-center rounded-lg text-zinc-500 hover:bg-zinc-100 hover:text-red-700 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-red-400"
                                :class="[focusRingClass, { 'text-red-700 dark:text-red-400': myVotes.includes(player.id) }]"
                                :aria-pressed="isOrganizer ? undefined : myVotes.includes(player.id)"
                                @click="moderate(player.participant)"
                            >
                                <AppIcon name="exclude" />
                                <span class="sr-only">
                                    {{
                                        isOrganizer
                                            ? $t('room.moderation.exclude', { name: player.name })
                                            : $t(myVotes.includes(player.id) ? 'room.moderation.withdraw' : 'room.moderation.vote', { name: player.name })
                                    }}
                                </span>
                            </button>
                        </li>
                    </ul>
                </div>
                <div v-if="isOrganizer" class="flex flex-col gap-2">
                    <button type="button" :class="primaryButtonClass" :disabled="isActing || connectedCount < 2" @click="act(room.start)">
                        <AppIcon name="play" />
                        {{ $t('room.lobby.start') }}
                    </button>
                    <p v-if="actionError" class="text-sm text-red-600 dark:text-red-400" role="alert">{{ actionError }}</p>
                </div>
                <p v-if="automaticStart" class="text-sm text-zinc-500 dark:text-zinc-400">{{ $t('room.lobby.automaticStart', { date: automaticStart }) }}</p>
            </section>
            <section class="flex min-h-64 flex-1 flex-col landscape:w-1/2">
                <GameRoomChat :lines="lines" :participants="participants" :my-id="myId" :field-label="$t('room.chat.message')" :send="room.say" />
            </section>
        </main>

        <!-- The play. -->
        <main v-else class="flex min-h-0 flex-1 flex-col gap-2 p-2 landscape:flex-row sm:p-3">
            <section class="flex shrink-0 flex-col gap-2 landscape:min-h-0 landscape:w-3/5 landscape:shrink">
                <!-- What the turn is about. -->
                <div class="flex min-h-10 flex-wrap items-center justify-center gap-x-3 text-center" aria-live="polite">
                    <template v-if="turn?.status === 'choosing'">
                        <span v-if="isDrawer" class="font-medium">{{ $t('room.turn.yourChoice') }}</span>
                        <span v-else class="text-zinc-600 dark:text-zinc-400">{{ $t('room.turn.choosing', { name: drawerName }) }}</span>
                    </template>
                    <template v-else-if="turn?.status === 'drawing'">
                        <span v-if="isDrawer" class="font-medium">{{ $t('room.turn.draw', { word: turn.word }) }}</span>
                        <span v-else-if="hasGuessed" class="font-medium text-emerald-700 dark:text-emerald-400">{{ $t('room.turn.found', { word: turn.word }) }}</span>
                        <template v-else>
                            <span class="font-mono text-xl font-semibold tracking-[0.3em]" :aria-label="$t('room.turn.letters', lettersCount)">
                                <span v-for="(character, index) in turn.hint ?? []" :key="index">{{ character ?? '_' }}</span>
                            </span>
                            <span class="text-xs text-zinc-500 dark:text-zinc-400">{{ $t('room.turn.letters', lettersCount) }}</span>
                        </template>
                        <span v-if="turn.word_group_name" class="text-xs text-zinc-500 dark:text-zinc-400">{{ $t('room.turn.category', { name: turn.word_group_name }) }}</span>
                    </template>
                    <span v-else-if="turn?.status === 'ended' && turn.end_reason === 'reported'" class="font-medium text-red-700 dark:text-red-400">
                        {{ $t('room.turn.reported', { name: drawerName }) }}
                    </span>
                    <span v-else-if="turn?.status === 'ended'" class="font-medium text-brand-700 dark:text-brand-300">
                        {{ turn.word ? $t('room.chat.word', { word: turn.word }) : $t('room.turn.skipped', { name: drawerName }) }}
                    </span>
                    <span v-else class="text-zinc-600 dark:text-zinc-400">{{ $t('room.turn.waiting') }}</span>
                </div>

                <div class="relative landscape:min-h-0 landscape:flex-1">
                    <GameRoomCanvas ref="canvasRef" :game-id="gameId" :channel="channel" :turn="turn" :my-id="myId" />
                    <!-- A guesser reports the drawing being drawn. -->
                    <button
                        v-if="canReport"
                        type="button"
                        class="absolute top-2 right-2 flex size-8 items-center justify-center rounded-lg bg-white/80 text-zinc-500 shadow-xs hover:text-red-700 disabled:opacity-60 dark:bg-zinc-900/80 dark:text-zinc-400 dark:hover:text-red-400"
                        :class="[focusRingClass, { 'text-red-700 dark:text-red-400': turn?.reported_by_me }]"
                        :disabled="turn?.reported_by_me"
                        @click="actionError = null; isConfirmingReport = true"
                    >
                        <AppIcon name="flag" />
                        <span class="sr-only">{{ turn?.reported_by_me ? $t('room.report.done') : $t('room.report.button') }}</span>
                    </button>
                    <!-- A reported drawing is hidden once its turn is cancelled. -->
                    <div
                        v-if="turn?.status === 'ended' && turn.end_reason === 'reported'"
                        class="absolute inset-0 flex items-center justify-center rounded-lg bg-zinc-100 p-4 text-center text-sm text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                    >
                        {{ $t('room.report.cancelled') }}
                    </div>
                    <!-- The drawer picks their word over the canvas. -->
                    <div v-if="isDrawer && turn?.status === 'choosing'" class="absolute inset-0 flex items-start justify-center rounded-lg bg-white/90 p-4 dark:bg-zinc-900/90">
                        <div class="flex w-full max-w-sm flex-col gap-2">
                            <p class="text-center font-semibold">{{ $t('room.choice.title') }}</p>
                            <button
                                v-for="choice in play.choices ?? []"
                                :key="choice.id"
                                type="button"
                                :class="secondaryButtonClass"
                                class="justify-center"
                                :disabled="isActing"
                                @click="act(() => room.choose(choice.id))"
                            >
                                {{ choice.name }}
                                <span v-if="choice.word_group_name" class="text-xs text-zinc-500 dark:text-zinc-400">· {{ choice.word_group_name }}</span>
                            </button>
                            <p class="text-center text-xs text-zinc-500 dark:text-zinc-400">{{ $t('room.choice.automatic', { seconds: secondsLeft ?? 0 }) }}</p>
                        </div>
                    </div>
                </div>
            </section>

            <section class="flex min-h-0 flex-1 flex-col gap-2">
                <GameRoomChat :lines="lines" :participants="participants" :my-id="myId" :field-label="chatFieldLabel" :send="room.say" />
            </section>

            <aside class="hidden w-64 shrink-0 flex-col gap-2 overflow-y-auto rounded-lg border border-zinc-200 bg-white p-3 landscape:xl:flex dark:border-zinc-800 dark:bg-zinc-900">
                <h2 class="font-semibold">{{ $t('room.players.ranking') }}</h2>
                <GameRoomRanking :participants="participants" :turn="turn" :my-id="myId" can-moderate :is-organizer="isOrganizer" :my-votes="myVotes" @moderate="moderate" />
                <button v-if="isOrganizer" type="button" :class="secondaryButtonClass" class="mt-2" @click="isConfirmingEnd = true">
                    <AppIcon name="stop" />
                    {{ $t('room.end.button') }}
                </button>
            </aside>
        </main>

        <ModalDialog v-model:open="isRankingOpen" :title="$t('room.players.ranking')">
            <GameRoomRanking :participants="participants" :turn="turn" :my-id="myId" can-moderate :is-organizer="isOrganizer" :my-votes="myVotes" @moderate="moderate" />
            <template v-if="isOrganizer" #actions>
                <button type="button" :class="secondaryButtonClass" @click="isRankingOpen = false; isConfirmingEnd = true">
                    <AppIcon name="stop" />
                    {{ $t('room.end.button') }}
                </button>
            </template>
        </ModalDialog>

        <ConfirmDialog
            v-model:open="isConfirmingModeration"
            :title="moderationTexts.title"
            :message="moderationTexts.message"
            :confirm-label="moderationTexts.confirm"
            :is-processing="isActing"
            :error="actionError"
            @confirm="confirmModeration"
        />

        <ConfirmDialog
            v-model:open="isConfirmingReport"
            :title="$t('room.report.title')"
            :message="$t('room.report.message')"
            :confirm-label="$t('room.report.confirm')"
            :is-processing="isActing"
            :error="actionError"
            @confirm="reportDrawing"
        />

        <ConfirmDialog
            v-model:open="isConfirmingEnd"
            :title="$t('room.end.title')"
            :message="$t('room.end.message')"
            :confirm-label="$t('room.end.button')"
            :is-processing="isActing"
            :error="actionError"
            @confirm="endPlay"
        />
    </div>
</template>
