<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import GameRoomLobbyPlayers from '@/components/GameRoomLobbyPlayers.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import type { RoomLine } from '@/composables/useGameRoom';
import { focusRingClass, primaryButtonClass } from '@/lib/buttons';
import { formatRoomRules } from '@/lib/games';
import type { Game, GamePlay, GamePlayParticipant, GamePlaySpectator, GameTeam } from '@/types/models';

/**
 * Mobile-first waiting room centered on the chat: compact top bar (title, mode, players button, controls),
 * full-height central chat, and a compact bottom bar holding the organizer's Start button (or wait status).
 */
const props = defineProps<{
    game: Game | null;
    play: GamePlay;
    lines: RoomLine[];
    myId: string;
    isOrganizer: boolean;
    connectedCount: number;
    minPlayers: number;
    hasConnectedDrawer: boolean;
    lobbyWaitsFor: 'organizer' | 'start' | 'player';
    secondsLeft: number | null;
    send: (text: string) => Promise<unknown>;
    watching?: boolean;
    readOnly?: boolean;
    isActing?: boolean;
    actionError?: string | null;
}>();

const emit = defineEmits<{
    start: [];
    moderate: [participant: GamePlayParticipant];
    excludeSpectator: [spectator: GamePlaySpectator];
    leave: [];
    chooseTeam: [team: GameTeam | null];
    randomizeTeams: [];
}>();

const { t } = useI18n();
const isPlayersOpen = ref(false);
const isRulesOpen = ref(false);
const roomRules = computed(() => formatRoomRules(props.play.settings, t));

const participants = computed(() => props.play.participants);
const spectators = computed(() => props.play.spectators);
const myVotes = computed(() => props.play.my_exclusion_votes ?? []);

const lobbyPlayers = computed(() => {
    const connected = new Set(participants.value.filter((p) => p.is_connected).map((p) => p.id));
    const players = props.game?.players ?? participants.value.map(({ id, name }) => ({ id, name }));

    return [...players]
        .sort((a, b) => Number(connected.has(b.id)) - Number(connected.has(a.id)))
        .map((player) => ({
            ...player,
            isConnected: connected.has(player.id),
            participant: participants.value.find((p) => p.id === player.id) ?? null,
        }));
});

const maxPlayers = computed(() => props.play.capacity ?? props.game?.capacity ?? lobbyPlayers.value.length);
const registeredWaitingCount = computed(() => lobbyPlayers.value.filter((player) => !player.isConnected).length);
const playersTitle = computed(() => t('room.lobby.players', { connected: props.connectedCount, max: maxPlayers.value }));

const nowMs = ref(Date.now());
let clockTimer: number | undefined;
onMounted(() => {
    clockTimer = window.setInterval(() => {
        nowMs.value = Date.now();
    }, 1000);
});
onUnmounted(() => {
    if (clockTimer !== undefined) {
        window.clearInterval(clockTimer);
    }
});

/**
 * Signed countdown relative to the scheduled start of the game: negative before it (`-1:35`),
 * positive at or after it (`+0:12`). Always visible in the waiting room.
 */
const countdown = computed(() => {
    const scheduledAt = props.game?.scheduled_at;
    if (!scheduledAt) {
        return null;
    }
    const diffSeconds = Math.floor((nowMs.value - Date.parse(scheduledAt)) / 1000);
    const sign = diffSeconds < 0 ? '-' : '+';
    const abs = Math.abs(diffSeconds);
    const minutes = Math.floor(abs / 60);
    const seconds = String(abs % 60).padStart(2, '0');

    return `${sign}${minutes}:${seconds}`;
});

const lobbyWait = computed(() => {
    switch (props.lobbyWaitsFor) {
        case 'organizer':
            return t('room.lobby.waitingForOrganizer');
        case 'start':
            return t('room.lobby.waitingToStart');
        default:
            return props.minPlayers > 2 ? t('room.lobby.waitingForPlayers', { min: props.minPlayers }) : t('room.lobby.waitingForPlayer');
    }
});

const chatFieldLabel = computed(() => (props.watching ? t('room.chat.toEveryone') : t('room.chat.message')));
const isIntercept = computed(() => props.play.mode === 'intercept' || props.play.mode === 'spygrid');
const connectedParticipants = computed(() => participants.value.filter((p) => p.is_connected && !p.is_excluded));
const interceptTeamA = computed(() => connectedParticipants.value.filter((p) => p.team === 'a'));
const interceptTeamB = computed(() => connectedParticipants.value.filter((p) => p.team === 'b'));
const interceptUnassigned = computed(() => connectedParticipants.value.filter((p) => !p.team));
const myInterceptTeam = computed(() => participants.value.find((p) => p.id === props.myId)?.team ?? null);
const hasBalancedTeams = computed(() => {
    if (!isIntercept.value) {
        return true;
    }

    return (
        interceptTeamA.value.length + interceptUnassigned.value.length >= 2 &&
        interceptTeamB.value.length + interceptUnassigned.value.length >= 2
    );
});
const canStart = computed(
    () => !props.isActing && props.connectedCount >= props.minPlayers && props.hasConnectedDrawer && hasBalancedTeams.value,
);
</script>

<template>
    <main class="flex min-h-0 w-full flex-1 flex-col gap-2 overflow-hidden px-2 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))] sm:px-4 sm:pt-2 sm:pb-3">
        <!-- Compact top bar: action/status on the left, players/mute/close on the right -->
        <div class="shrink-0 rounded-xl border border-zinc-200 bg-white px-2.5 py-2 phone-landscape:py-1.5 sm:px-3 dark:border-zinc-800 dark:bg-zinc-900">
            <div class="flex items-center justify-between gap-2">
                <div class="flex min-w-0 flex-1 items-center gap-2">
                    <button
                        v-if="isOrganizer"
                        type="button"
                        :class="[primaryButtonClass, 'h-9 shrink-0 px-3! py-0! text-xs! sm:text-sm!']"
                        :disabled="!canStart"
                        @click="emit('start')"
                    >
                        <AppIcon name="play" class="size-4!" />
                        <span>{{ $t('room.lobby.start') }}</span>
                        <span
                            v-if="countdown"
                            class="rounded bg-white/20 px-1.5 py-0.5 text-[11px] font-semibold tabular-nums"
                            role="timer"
                        >
                            {{ countdown }}
                        </span>
                    </button>
                    <template v-else>
                        <span
                            v-if="countdown"
                            class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-lg bg-zinc-100 px-2.5 text-xs font-semibold text-zinc-700 tabular-nums dark:bg-zinc-800 dark:text-zinc-200"
                            role="timer"
                        >
                            <AppIcon name="clock" class="size-4! shrink-0 text-zinc-500 dark:text-zinc-400" />
                            <span>{{ countdown }}</span>
                        </span>
                        <p
                            class="truncate text-sm font-medium text-zinc-800 tabular-nums dark:text-zinc-200"
                            role="status"
                            :title="lobbyWait"
                        >
                            {{ lobbyWait }}
                        </p>
                    </template>
                    <span
                        v-if="watching"
                        class="inline-flex shrink-0 items-center gap-1 rounded-md border border-zinc-300 px-1.5 py-0.5 text-[11px] font-medium text-zinc-600 dark:border-zinc-700 dark:text-zinc-300"
                    >
                        <AppIcon name="eye" class="size-3.5!" />
                        <span class="sr-only sm:not-sr-only">{{ $t('room.watch.badge') }}</span>
                    </span>
                </div>

                <div class="flex shrink-0 items-center gap-1">
                    <button
                        type="button"
                        class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 text-xs font-medium text-zinc-700 tabular-nums transition-colors hover:bg-zinc-100 sm:landscape:hidden dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700"
                        :class="focusRingClass"
                        :aria-label="playersTitle"
                        :title="playersTitle"
                        @click="isPlayersOpen = true"
                    >
                        <AppIcon name="players" class="size-4!" />
                        <span>{{ connectedCount }}/{{ maxPlayers }}</span>
                    </button>
                    <button
                        type="button"
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg text-zinc-600 transition-colors hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                        :class="focusRingClass"
                        :aria-label="$t('games.rules.title')"
                        :title="$t('games.rules.title')"
                        @click="isRulesOpen = true"
                    >
                        <AppIcon name="info" class="size-5!" />
                    </button>
                    <GameRoomControls />
                    <button
                        type="button"
                        class="flex size-9 shrink-0 items-center justify-center rounded-lg text-zinc-600 transition-colors hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                        :class="focusRingClass"
                        :aria-label="$t('room.backToGame')"
                        :title="$t('room.backToGame')"
                        @click="emit('leave')"
                    >
                        <AppIcon name="close" />
                    </button>
                </div>
            </div>

            <p v-if="actionError" class="mt-1.5 text-xs text-red-600 dark:text-red-400" role="alert">{{ actionError }}</p>
        </div>

        <!-- Intercept team selection bar -->
        <div
            v-if="isIntercept"
            class="shrink-0 rounded-xl border border-zinc-200 bg-white p-2.5 sm:px-3 dark:border-zinc-800 dark:bg-zinc-900"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2 text-xs">
                    <span class="rounded-md bg-blue-50 px-2 py-1 font-medium text-blue-800 dark:bg-blue-950/50 dark:text-blue-200">
                        {{ $t('room.intercept.teamA') }}: {{ interceptTeamA.length }}
                    </span>
                    <span class="rounded-md bg-rose-50 px-2 py-1 font-medium text-rose-800 dark:bg-rose-950/50 dark:text-rose-200">
                        {{ $t('room.intercept.teamB') }}: {{ interceptTeamB.length }}
                    </span>
                    <span v-if="interceptUnassigned.length > 0" class="rounded-md bg-zinc-100 px-2 py-1 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                        {{ $t('room.intercept.unassigned') }}: {{ interceptUnassigned.length }}
                    </span>
                </div>
                <div v-if="!watching && !readOnly" class="flex flex-wrap items-center gap-1.5">
                    <button
                        type="button"
                        :disabled="isActing"
                        class="rounded-lg border px-2.5 py-1 text-xs font-medium transition-colors"
                        :class="myInterceptTeam === 'a' ? 'border-blue-600 bg-blue-600 text-white' : 'border-blue-200 bg-blue-50 text-blue-800 hover:bg-blue-100 dark:border-blue-800 dark:bg-blue-950/40 dark:text-blue-200'"
                        @click="emit('chooseTeam', myInterceptTeam === 'a' ? null : 'a')"
                    >
                        {{ $t('room.intercept.joinTeam', { team: $t('room.intercept.teamA') }) }}
                    </button>
                    <button
                        type="button"
                        :disabled="isActing"
                        class="rounded-lg border px-2.5 py-1 text-xs font-medium transition-colors"
                        :class="myInterceptTeam === 'b' ? 'border-rose-600 bg-rose-600 text-white' : 'border-rose-200 bg-rose-50 text-rose-800 hover:bg-rose-100 dark:border-rose-800 dark:bg-rose-950/40 dark:text-rose-200'"
                        @click="emit('chooseTeam', myInterceptTeam === 'b' ? null : 'b')"
                    >
                        {{ $t('room.intercept.joinTeam', { team: $t('room.intercept.teamB') }) }}
                    </button>
                    <button
                        v-if="isOrganizer"
                        type="button"
                        :disabled="isActing || connectedCount === 0"
                        class="rounded-lg border border-zinc-300 bg-white px-2.5 py-1 text-xs font-medium text-zinc-700 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                        @click="emit('randomizeTeams')"
                    >
                        {{ $t('room.intercept.randomizeTeams') }}
                    </button>
                </div>
            </div>
            <p v-if="!hasBalancedTeams || connectedCount < minPlayers" class="mt-1.5 text-xs text-amber-700 dark:text-amber-300">
                {{ $t('room.intercept.needTeams') }}
            </p>
        </div>

        <!-- Content: central chat, players sidebar on right (sm:landscape) -->
        <div class="flex min-h-0 flex-1 gap-2">
            <GameRoomChat
                :lines="lines"
                :participants="participants"
                :my-id="myId"
                :field-label="chatFieldLabel"
                :send="send"
                :read-only="readOnly || watching"
            />

            <aside class="hidden w-80 shrink-0 flex-col overflow-hidden rounded-xl border border-zinc-200 bg-white sm:landscape:flex xl:w-[28rem] dark:border-zinc-800 dark:bg-zinc-900">
                <div class="shrink-0 border-b border-zinc-100 px-3 py-2.5 dark:border-zinc-800">
                    <h2 class="text-sm font-semibold text-zinc-900 dark:text-zinc-100">{{ playersTitle }}</h2>
                    <p v-if="registeredWaitingCount > 0" class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                        {{ $t('room.lobby.waitingRegistered', { count: registeredWaitingCount }, registeredWaitingCount) }}
                    </p>
                </div>
                <div class="min-h-0 flex-1 overflow-y-auto px-3 py-2">
                    <GameRoomLobbyPlayers
                        :players="lobbyPlayers"
                        :spectators="spectators"
                        :my-id="myId"
                        :is-organizer="isOrganizer"
                        :my-votes="myVotes"
                        :watching="watching"
                        @moderate="(participant) => emit('moderate', participant)"
                        @exclude-spectator="(spectator) => emit('excludeSpectator', spectator)"
                    />
                </div>
            </aside>
        </div>

        <!-- Rules modal -->
        <ModalDialog v-model:open="isRulesOpen" :title="$t('games.rules.title')">
            <template #title-end>
                <button
                    type="button"
                    class="-m-1 shrink-0 rounded-lg p-1.5 text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                    :class="focusRingClass"
                    :aria-label="$t('common.close')"
                    :title="$t('common.close')"
                    @click="isRulesOpen = false"
                >
                    <AppIcon name="close" />
                </button>
            </template>

            <ul v-if="roomRules.length > 0" class="list-disc space-y-1.5 pl-5 text-sm text-zinc-700 dark:text-zinc-300">
                <li v-for="rule in roomRules" :key="rule">{{ rule }}</li>
            </ul>
            <p v-else class="text-sm text-zinc-500 dark:text-zinc-400">{{ $t('games.rules.none') }}</p>
        </ModalDialog>

        <!-- Players & spectators modal (mobile / tablet) -->
        <ModalDialog v-model:open="isPlayersOpen" :title="playersTitle">
            <template #title-end>
                <button
                    type="button"
                    class="-m-1 shrink-0 rounded-lg p-1.5 text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                    :class="focusRingClass"
                    :aria-label="$t('common.close')"
                    :title="$t('common.close')"
                    @click="isPlayersOpen = false"
                >
                    <AppIcon name="close" />
                </button>
            </template>

            <p v-if="registeredWaitingCount > 0" class="mb-2 text-xs text-zinc-500 dark:text-zinc-400">
                {{ $t('room.lobby.waitingRegistered', { count: registeredWaitingCount }, registeredWaitingCount) }}
            </p>
            <GameRoomLobbyPlayers
                :players="lobbyPlayers"
                :spectators="spectators"
                :my-id="myId"
                :is-organizer="isOrganizer"
                :my-votes="myVotes"
                :watching="watching"
                @moderate="
                    (participant) => {
                        isPlayersOpen = false;
                        emit('moderate', participant);
                    }
                "
                @exclude-spectator="
                    (spectator) => {
                        isPlayersOpen = false;
                        emit('excludeSpectator', spectator);
                    }
                "
            />
        </ModalDialog>
    </main>
</template>
