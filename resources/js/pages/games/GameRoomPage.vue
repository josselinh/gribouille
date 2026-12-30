<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { fetchGame } from '@/api/games';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import GameRoomMimic from '@/components/GameRoomMimic.vue';
import GameRoomSpygrid from '@/components/GameRoomSpygrid.vue';
import GameRoomGuessing from '@/components/GameRoomGuessing.vue';
import GameRoomImpostor from '@/components/GameRoomImpostor.vue';
import GameRoomIntercept from '@/components/GameRoomIntercept.vue';
import GameRoomLobby from '@/components/GameRoomLobby.vue';
import GameRoomRotatePrompt from '@/components/GameRoomRotatePrompt.vue';
import GameRoomRulesDialog from '@/components/GameRoomRulesDialog.vue';
import GameRoomTelephone from '@/components/GameRoomTelephone.vue';
import { useGameRoom } from '@/composables/useGameRoom';
import { usePageTitle } from '@/composables/usePageTitle';
import { useRoomDevice } from '@/composables/useRoomDevice';
import { useToasts } from '@/composables/useToasts';
import { secondaryButtonClass } from '@/lib/buttons';
import { unlockRoomSounds } from '@/lib/roomSounds';
import type { Game, GamePlayParticipant, GamePlaySpectator } from '@/types/models';

const route = useRoute();
const router = useRouter();
const { t } = useI18n();
const { showToast } = useToasts();

const gameId = String(route.params.id);
const game = ref<Game | null>(null);
const room = useGameRoom(gameId);
const {
    play,
    mode,
    telephone,
    telephoneRound,
    telephoneMyStep,
    impostorRound,
    impostorMyRole,
    impostorMyVote,
    impostorMyGuessVote,
    intercept,
    interceptRound,
    interceptMyRole,
    interceptMyTeam,
    interceptMyChatScope,
    interceptMessages,
    mimicRound,
    mimicMyRole,
    mimicMyVote,
    spygrid,
    spygridRound,
    spygridMyRole,
    spygridMyTeam,
    turn,
    lines,
    channel,
    myId,
    isDrawer,
    hasGuessed,
    isOrganizer,
    onlyOrganizerDraws,
    isPaused,
    connectedCount,
    minPlayers,
    hasConnectedDrawer,
    lobbyWaitsFor,
    secondsLeft,
    connectionStatus,
} = room;
useRoomDevice();

usePageTitle(() => game.value?.title);

fetchGame(gameId)
    .then((loaded) => (game.value = loaded))
    .catch(() => undefined);

const isActing = ref(false);
const actionError = ref<string | null>(null);
const isConfirmingEnd = ref(false);
const isRulesOpen = ref(false);
const isConfirmingReport = ref(false);
const pendingReportDrawing = ref<Blob | null>(null);

async function act(action: () => Promise<void>): Promise<void> {
    isActing.value = true;
    actionError.value = null;
    try {
        await action();
    } catch (error) {
        actionError.value = isAxiosError(error)
            ? ((Object.values(error.response?.data?.errors ?? {}).flat()[0] as string | undefined) ?? error.response?.data?.message ?? t('common.unexpectedError'))
            : t('common.unexpectedError');
    } finally {
        isActing.value = false;
    }
}

async function togglePause(): Promise<void> {
    await act(isPaused.value ? room.resume : room.pause);
    if (actionError.value !== null) {
        showToast(actionError.value, 'error');
        actionError.value = null;
    }
}

async function confirmEnd(): Promise<void> {
    await act(room.end);
    isConfirmingEnd.value = false;
}

function requestReport(drawing: Blob | null): void {
    actionError.value = null;
    pendingReportDrawing.value = drawing;
    isConfirmingReport.value = true;
}

async function confirmReport(): Promise<void> {
    const drawing = pendingReportDrawing.value;
    if (!drawing) {
        return;
    }
    await act(() => room.report(drawing));
    if (actionError.value === null) {
        isConfirmingReport.value = false;
        showToast(t('room.report.done'));
    }
}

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

const excludedSpectator = ref<GamePlaySpectator | null>(null);
const isConfirmingSpectatorExclusion = ref(false);

function askSpectatorExclusion(spectator: GamePlaySpectator): void {
    actionError.value = null;
    excludedSpectator.value = spectator;
    isConfirmingSpectatorExclusion.value = true;
}

async function confirmSpectatorExclusion(): Promise<void> {
    const spectator = excludedSpectator.value;
    if (spectator === null) {
        return;
    }
    await act(() => room.excludeSpectator(spectator.id));
    if (actionError.value === null) {
        isConfirmingSpectatorExclusion.value = false;
        showToast(t('room.spectators.excluded', { name: spectator.name }));
    }
}

watch(
    () => play.value?.status,
    (status) => {
        if (status === 'ended') {
            void router.replace({ name: 'games.show', params: { id: gameId } });
            showToast(t('room.ended'), 'info');
        }
    },
);

const isConfirmingLeave = ref(false);

function leave(): void {
    isConfirmingLeave.value = true;
}

function confirmLeave(): void {
    isConfirmingLeave.value = false;
    void router.push({ name: 'games.show', params: { id: gameId } });
}
</script>

<template>
    <div
        class="fixed inset-x-0 flex flex-col overflow-hidden bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100"
        style="top: var(--room-top, 0); height: var(--room-height, 100dvh)"
        @pointerdown.once="unlockRoomSounds"
        @keydown.once="unlockRoomSounds"
    >
        <h1 class="sr-only">{{ game?.title ?? $t('room.title') }}</h1>

        <p
            v-if="connectionStatus === 'reconnecting' || connectionStatus === 'disconnected'"
            class="shrink-0 bg-amber-100 px-3 py-1 text-center text-sm text-amber-900 dark:bg-amber-950 dark:text-amber-200"
            role="status"
        >
            {{ $t('room.reconnecting') }}
        </p>

        <div v-if="room.loadStatus.value !== 'loaded' || play === null" class="flex flex-1 flex-col items-center justify-center gap-4 p-6 text-center">
            <p v-if="room.loadStatus.value === 'loading'" class="text-zinc-500 dark:text-zinc-400">{{ $t('room.loading') }}</p>
            <template v-else>
                <p>{{ $t(`room.unavailable.${room.loadStatus.value}`) }}</p>
                <RouterLink :to="{ name: 'games.show', params: { id: gameId } }" :class="secondaryButtonClass">{{ $t('room.backToGame') }}</RouterLink>
            </template>
        </div>

        <GameRoomLobby
            v-else-if="play.status === 'lobby'"
            :game="game"
            :play="play"
            :lines="lines"
            :my-id="myId"
            :is-organizer="isOrganizer"
            :connected-count="connectedCount"
            :min-players="minPlayers"
            :has-connected-drawer="hasConnectedDrawer"
            :lobby-waits-for="lobbyWaitsFor"
            :seconds-left="secondsLeft"
            :send="room.say"
            :is-acting="isActing"
            :action-error="actionError"
            @start="act(room.start)"
            @moderate="moderate"
            @exclude-spectator="askSpectatorExclusion"
            @choose-team="(team) => act(() => room.pickInterceptTeam(team))"
            @randomize-teams="act(room.shuffleInterceptTeams)"
            @open-rules="isRulesOpen = true"
            @leave="leave"
        />

        <GameRoomGuessing
            v-else-if="mode === 'guessing'"
            :game-id="gameId"
            :channel="channel"
            :turn="turn"
            :participants="play.participants"
            :spectators="play.spectators"
            :lines="lines"
            :my-id="myId"
            :my-votes="myVotes"
            :choices="play.choices"
            :is-drawer="isDrawer"
            :has-guessed="hasGuessed"
            :is-organizer="isOrganizer"
            :only-organizer-draws="onlyOrganizerDraws"
            :is-paused="isPaused"
            :seconds-left="secondsLeft"
            :is-acting="isActing"
            :send="room.say"
            :choose="(wordId) => act(() => room.choose(wordId))"
            @toggle-pause="togglePause"
            @request-end="isConfirmingEnd = true"
            @request-report="requestReport"
            @moderate="moderate"
            @exclude-spectator="askSpectatorExclusion"
            @open-rules="isRulesOpen = true"
            @leave="leave"
        />

        <GameRoomTelephone
            v-else-if="mode === 'telephone'"
            :game-id="gameId"
            :round="telephoneRound"
            :my-step="telephoneMyStep"
            :chains="telephone?.chains ?? []"
            :participants="play.participants"
            :spectators="play.spectators"
            :lines="lines"
            :my-id="myId"
            :my-votes="myVotes"
            :is-organizer="isOrganizer"
            :connected-count="connectedCount"
            :is-paused="isPaused"
            :seconds-left="secondsLeft"
            :send="room.say"
            :submit-step="room.submitStep"
            :unready-step="room.unreadyStep"
            :advance-reveal="room.advanceReveal"
            :jump-reveal="room.jumpReveal"
            :next-round="room.nextRound"
            :report-step="room.reportStep"
            :vote-step="room.voteStep"
            @toggle-pause="togglePause"
            @request-end="isConfirmingEnd = true"
            @moderate="moderate"
            @exclude-spectator="askSpectatorExclusion"
            @open-rules="isRulesOpen = true"
            @leave="leave"
        />

        <GameRoomImpostor
            v-else-if="mode === 'impostor'"
            :game-id="gameId"
            :round="impostorRound"
            :my-role="impostorMyRole"
            :my-vote="impostorMyVote"
            :my-guess-vote="impostorMyGuessVote"
            :my-id="myId"
            :my-votes="myVotes"
            :participants="play.participants"
            :spectators="play.spectators"
            :lines="lines"
            :channel="channel"
            :is-organizer="isOrganizer"
            :connected-count="connectedCount"
            :is-paused="isPaused"
            :seconds-left="secondsLeft"
            :send="room.say"
            :submit-stroke="room.drawImpostorStroke"
            :vote="room.castImpostorVote"
            :vote-guess="room.castImpostorGuessVote"
            :submit-guess="room.guessImpostorWord"
            :next-round="room.nextImpostorRound"
            :report-round="room.reportImpostor"
            @toggle-pause="togglePause"
            @request-end="isConfirmingEnd = true"
            @moderate="moderate"
            @exclude-spectator="askSpectatorExclusion"
            @open-rules="isRulesOpen = true"
            @leave="leave"
        />

        <GameRoomIntercept
            v-else-if="mode === 'intercept'"
            :round="interceptRound"
            :settings="play.settings"
            :team-a-score="intercept?.team_a_score ?? 0"
            :team-b-score="intercept?.team_b_score ?? 0"
            :total-rounds="intercept?.total_rounds ?? play.settings.intercept_rounds * 2"
            :my-id="myId"
            :my-role="interceptMyRole"
            :my-team="interceptMyTeam"
            :my-chat-scope="interceptMyChatScope"
            :messages="interceptMessages"
            :lines="lines"
            :participants="play.participants"
            :spectators="play.spectators"
            :my-votes="myVotes"
            :is-organizer="isOrganizer"
            :is-paused="isPaused"
            :seconds-left="secondsLeft"
            :send-global="room.say"
            :send-team-message="room.sayInterceptMessage"
            :vote-word="room.pickInterceptWord"
            :add-clue="room.createInterceptClue"
            :delete-clue="room.removeInterceptClue"
            :toggle-clue-vote="room.voteOnInterceptClue"
            :toggle-ready="room.readyIntercept"
            :propose-match="room.proposeClueMatch"
            :vote-match="room.voteClueMatch"
            :submit-guess="room.sendInterceptGuess"
            :vote-guess="room.voteOnInterceptGuess"
            :validate-guess="room.validateClueGuess"
            :next-round="room.nextInterceptRound"
            @toggle-pause="togglePause"
            @request-end="isConfirmingEnd = true"
            @moderate="moderate"
            @exclude-spectator="askSpectatorExclusion"
            @open-rules="isRulesOpen = true"
            @leave="leave"
        />

        <GameRoomMimic
            v-else-if="mode === 'mimic'"
            :round="mimicRound"
            :my-role="mimicMyRole"
            :my-vote="mimicMyVote"
            :my-id="myId"
            :my-votes="myVotes"
            :participants="play.participants"
            :lines="lines"
            :is-organizer="isOrganizer"
            :is-paused="isPaused"
            :seconds-left="secondsLeft"
            :send="room.say"
            :submit-clue="room.sendMimicClue"
            :vote="room.castMimicVote"
            :submit-guess="room.guessMimicWord"
            :next-round="room.nextMimicRound"
            @toggle-pause="togglePause"
            @request-end="isConfirmingEnd = true"
            @open-rules="isRulesOpen = true"
            @leave="leave"
        />

        <GameRoomSpygrid
            v-else-if="mode === 'spygrid'"
            :round="spygridRound"
            :team-a-score="spygrid?.team_a_score ?? 0"
            :team-b-score="spygrid?.team_b_score ?? 0"
            :team-a-remaining="spygrid?.team_a_remaining ?? 0"
            :team-b-remaining="spygrid?.team_b_remaining ?? 0"
            :my-id="myId"
            :my-role="spygridMyRole"
            :my-team="spygridMyTeam"
            :participants="play.participants"
            :spectators="play.spectators"
            :my-votes="myVotes"
            :lines="lines"
            :is-organizer="isOrganizer"
            :is-paused="isPaused"
            :seconds-left="secondsLeft"
            :send="room.say"
            :submit-clue="room.sendSpygridClue"
            :guess-card="room.pickSpygridCard"
            :end-turn="room.passSpygridTurn"
            :next-round="room.nextSpygridRound"
            @toggle-pause="togglePause"
            @request-end="isConfirmingEnd = true"
            @moderate="moderate"
            @exclude-spectator="askSpectatorExclusion"
            @open-rules="isRulesOpen = true"
            @leave="leave"
        />

        <main v-else class="flex flex-1 items-center justify-center p-6 text-center text-sm text-zinc-500 dark:text-zinc-400">
            <p>Écran de jeu ({{ mode }}) à construire.</p>
        </main>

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
            v-model:open="isConfirmingSpectatorExclusion"
            :title="$t('room.spectators.excludeTitle', { name: excludedSpectator?.name ?? '' })"
            :message="$t('room.spectators.excludeMessage', { name: excludedSpectator?.name ?? '' })"
            :confirm-label="$t('room.moderation.excludeConfirm')"
            :is-processing="isActing"
            :error="actionError"
            @confirm="confirmSpectatorExclusion"
        />

        <ConfirmDialog
            v-model:open="isConfirmingReport"
            :title="$t('room.report.title')"
            :message="$t('room.report.message')"
            :confirm-label="$t('room.report.confirm')"
            :is-processing="isActing"
            :error="actionError"
            @confirm="confirmReport"
        />

        <ConfirmDialog
            v-model:open="isConfirmingEnd"
            :title="$t('room.end.title')"
            :message="$t('room.end.message')"
            :confirm-label="$t('room.end.button')"
            :is-processing="isActing"
            :error="actionError"
            @confirm="confirmEnd"
        />

        <ConfirmDialog
            v-model:open="isConfirmingLeave"
            :title="$t('room.leave.title')"
            :message="$t('room.leave.message')"
            :confirm-label="$t('room.leave.confirm')"
            @confirm="confirmLeave"
        />

        <GameRoomRulesDialog v-if="play" v-model:open="isRulesOpen" :settings="play.settings" />

        <GameRoomRotatePrompt />
    </div>
</template>
