<script setup lang="ts">
import { ref, watch } from 'vue';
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
import type { Game } from '@/types/models';

const route = useRoute();
const router = useRouter();
const { t } = useI18n();
const { showToast } = useToasts();

const gameId = String(route.params.id);
const game = ref<Game | null>(null);
const room = useGameRoom(gameId, { watching: true });
const { play, mode, telephone, telephoneRound, impostorRound, intercept, interceptRound, mimicRound, spygrid, spygridRound, turn, lines, channel, onlyOrganizerDraws, isPaused, connectedCount, minPlayers, hasConnectedDrawer, lobbyWaitsFor, secondsLeft, connectionStatus } = room;
useRoomDevice();

usePageTitle(() => game.value?.title);

fetchGame(gameId)
    .then((loaded) => (game.value = loaded))
    .catch(() => undefined);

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
const isRulesOpen = ref(false);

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
        <h1 class="sr-only">{{ game?.title ?? $t('room.title') }} — {{ $t('room.watch.badge') }}</h1>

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
                <p>{{ $t(`room.watch.unavailable.${room.loadStatus.value}`) }}</p>
                <RouterLink :to="{ name: 'games.show', params: { id: gameId } }" :class="secondaryButtonClass">{{ $t('room.backToGame') }}</RouterLink>
            </template>
        </div>

        <GameRoomLobby
            v-else-if="play.status === 'lobby'"
            :game="game"
            :play="play"
            :lines="lines"
            my-id=""
            :is-organizer="false"
            :connected-count="connectedCount"
            :min-players="minPlayers"
            :has-connected-drawer="hasConnectedDrawer"
            :lobby-waits-for="lobbyWaitsFor"
            :seconds-left="secondsLeft"
            :send="room.say"
            watching
            read-only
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
            my-id=""
            :my-votes="[]"
            :is-drawer="false"
            :has-guessed="false"
            :is-organizer="false"
            :only-organizer-draws="onlyOrganizerDraws"
            :is-paused="isPaused"
            :seconds-left="secondsLeft"
            watching
            read-only
            :send="room.say"
            :choose="async () => undefined"
            @open-rules="isRulesOpen = true"
            @leave="leave"
        />

        <GameRoomTelephone
            v-else-if="mode === 'telephone'"
            :game-id="gameId"
            :round="telephoneRound"
            :my-step="null"
            :chains="telephone?.chains ?? []"
            :participants="play.participants"
            :spectators="play.spectators"
            :lines="lines"
            my-id=""
            :my-votes="[]"
            :is-organizer="false"
            :connected-count="connectedCount"
            :is-paused="isPaused"
            :seconds-left="secondsLeft"
            watching
            read-only
            :send="room.say"
            :submit-step="room.submitStep"
            :unready-step="room.unreadyStep"
            :advance-reveal="room.advanceReveal"
            :jump-reveal="room.jumpReveal"
            :next-round="room.nextRound"
            :report-step="room.reportStep"
            :vote-step="room.voteStep"
            @open-rules="isRulesOpen = true"
            @leave="leave"
        />

        <GameRoomImpostor
            v-else-if="mode === 'impostor'"
            :game-id="gameId"
            :round="impostorRound"
            :my-role="null"
            :my-vote="null"
            my-id=""
            :my-votes="[]"
            :participants="play.participants"
            :spectators="play.spectators"
            :lines="lines"
            :channel="channel"
            :is-organizer="false"
            :connected-count="connectedCount"
            :is-paused="isPaused"
            :seconds-left="secondsLeft"
            watching
            read-only
            :send="room.say"
            :submit-stroke="room.drawImpostorStroke"
            :vote="room.castImpostorVote"
            :submit-guess="room.guessImpostorWord"
            :next-round="room.nextImpostorRound"
            :report-round="room.reportImpostor"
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
            my-id=""
            :my-role="null"
            :my-team="null"
            :my-chat-scope="null"
            :messages="[]"
            :lines="lines"
            :participants="play.participants"
            :spectators="play.spectators"
            :is-organizer="false"
            :is-paused="isPaused"
            :seconds-left="secondsLeft"
            watching
            read-only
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
            @open-rules="isRulesOpen = true"
            @leave="leave"
        />

        <GameRoomMimic
            v-else-if="mode === 'mimic'"
            :round="mimicRound"
            :my-role="null"
            :my-vote="null"
            my-id=""
            :my-votes="[]"
            :participants="play.participants"
            :lines="lines"
            :is-organizer="false"
            :is-paused="isPaused"
            :seconds-left="secondsLeft"
            watching
            read-only
            :send="room.say"
            :submit-clue="room.sendMimicClue"
            :vote="room.castMimicVote"
            :submit-guess="room.guessMimicWord"
            :next-round="room.nextMimicRound"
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
            my-id=""
            :my-role="null"
            :my-team="null"
            :participants="play.participants"
            :spectators="play.spectators"
            :lines="lines"
            :is-organizer="false"
            :is-paused="isPaused"
            :seconds-left="secondsLeft"
            watching
            read-only
            :send="room.say"
            :submit-clue="room.sendSpygridClue"
            :guess-card="room.pickSpygridCard"
            :end-turn="room.passSpygridTurn"
            :next-round="room.nextSpygridRound"
            @open-rules="isRulesOpen = true"
            @leave="leave"
        />

        <main v-else class="flex flex-1 items-center justify-center p-6 text-center text-sm text-zinc-500 dark:text-zinc-400">
            <p>Vue spectateur ({{ mode }}) à construire.</p>
        </main>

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
