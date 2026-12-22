<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import AppIcon from '@/components/AppIcon.vue';
import GameRoomChat from '@/components/GameRoomChat.vue';
import GameRoomControls from '@/components/GameRoomControls.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import type { RoomLine } from '@/composables/useGameRoom';
import { focusRingClass, primaryButtonClass } from '@/lib/buttons';
import type { Game, GamePlay, GamePlayParticipant, GamePlaySpectator } from '@/types/models';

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
    lobbyWaitsFor: 'organizer' | 'start' | 'countdown' | 'player';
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
}>();

const { t } = useI18n();
const isPlayersOpen = ref(false);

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

const playersTitle = computed(() => t('room.lobby.players', { connected: props.connectedCount, registered: lobbyPlayers.value.length }));

const timer = computed(() => {
    if (props.secondsLeft === null) {
        return null;
    }

    return `${Math.floor(props.secondsLeft / 60)}:${String(props.secondsLeft % 60).padStart(2, '0')}`;
});

const lobbyWait = computed(() => {
    switch (props.lobbyWaitsFor) {
        case 'organizer':
            return t('room.lobby.waitingForOrganizer');
        case 'start':
            return t('room.lobby.waitingToStart');
        case 'countdown':
            return t('room.lobby.countdown', { time: timer.value ?? '0:00' });
        default:
            return props.minPlayers > 2 ? t('room.lobby.waitingForPlayers', { min: props.minPlayers }) : t('room.lobby.waitingForPlayer');
    }
});

const chatFieldLabel = computed(() => (props.watching ? t('room.chat.toEveryone') : t('room.chat.message')));
const canStart = computed(() => !props.isActing && props.connectedCount >= props.minPlayers && props.hasConnectedDrawer);

function initialOf(name: string): string {
    return name.trim().charAt(0).toUpperCase() || '?';
}

function canModerate(participant: GamePlayParticipant | null): boolean {
    if (props.watching || !participant || participant.id === props.myId || participant.is_excluded) {
        return false;
    }

    return props.isOrganizer || (!participant.is_organizer && participant.is_connected);
}
</script>

<template>
    <main class="mx-auto flex min-h-0 w-full max-w-3xl flex-1 flex-col gap-2 overflow-hidden px-2 pt-1.5 pb-[max(0.5rem,env(safe-area-inset-bottom))] sm:px-4 sm:pt-2 sm:pb-3">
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
                            v-if="lobbyWaitsFor === 'countdown' && timer"
                            class="rounded bg-white/20 px-1.5 py-0.5 text-[11px] font-semibold tabular-nums"
                            role="timer"
                        >
                            -{{ timer }}
                        </span>
                    </button>
                    <span
                        v-else-if="lobbyWaitsFor === 'countdown' && timer"
                        class="inline-flex h-9 shrink-0 items-center gap-1.5 rounded-lg bg-zinc-100 px-2.5 text-xs font-semibold text-zinc-700 tabular-nums dark:bg-zinc-800 dark:text-zinc-200"
                        :title="$t('room.lobby.countdown', { time: timer })"
                        role="timer"
                    >
                        <AppIcon name="clock" class="size-4! shrink-0 text-zinc-500 dark:text-zinc-400" />
                        <span>-{{ timer }}</span>
                        <span class="sr-only">{{ $t('room.lobby.countdown', { time: timer }) }}</span>
                    </span>
                    <p
                        v-else
                        class="truncate text-sm font-medium text-zinc-800 tabular-nums dark:text-zinc-200"
                        role="status"
                        :title="lobbyWait"
                    >
                        {{ lobbyWait }}
                    </p>
                    <span
                        v-if="watching"
                        class="inline-flex shrink-0 items-center gap-1 rounded-md border border-zinc-300 px-1.5 py-0.5 text-[11px] font-medium text-zinc-600 dark:border-zinc-700 dark:text-zinc-300"
                    >
                        <AppIcon name="eye" class="size-3.5!" />
                        <span class="sr-only sm:not-sr-only">{{ readOnly ? $t('room.watch.tvBadge') : $t('room.watch.badge') }}</span>
                    </span>
                </div>

                <div class="flex shrink-0 items-center gap-1">
                    <button
                        type="button"
                        class="inline-flex h-9 items-center gap-1.5 rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 text-xs font-medium text-zinc-700 tabular-nums transition-colors hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700"
                        :class="focusRingClass"
                        :aria-label="playersTitle"
                        :title="playersTitle"
                        @click="isPlayersOpen = true"
                    >
                        <AppIcon name="players" class="size-4!" />
                        <span>{{ connectedCount }}/{{ lobbyPlayers.length }}</span>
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

        <!-- Central chat -->
        <GameRoomChat
            :lines="lines"
            :participants="participants"
            :my-id="myId"
            :field-label="chatFieldLabel"
            :send="send"
            :read-only="readOnly"
        />

        <!-- Players & spectators modal -->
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

            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                <li v-for="player in lobbyPlayers" :key="player.id" class="flex items-center gap-2.5 py-2">
                    <div class="relative flex size-8 shrink-0 items-center justify-center rounded-full bg-brand-100 text-xs font-semibold text-brand-700 dark:bg-brand-950 dark:text-brand-300">
                        {{ initialOf(player.name) }}
                        <span
                            class="absolute -right-0.5 -bottom-0.5 size-2.5 rounded-full ring-2 ring-white dark:ring-zinc-900"
                            :class="player.isConnected ? 'bg-emerald-500' : 'bg-zinc-300 dark:bg-zinc-600'"
                        />
                    </div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span class="truncate text-sm font-medium" :class="player.isConnected ? 'text-zinc-900 dark:text-zinc-100' : 'text-zinc-400 dark:text-zinc-500'">
                                {{ player.name }}
                            </span>
                            <span
                                v-if="player.participant?.is_organizer"
                                class="rounded bg-brand-50 px-1.5 py-0.5 text-[11px] font-medium text-brand-700 dark:bg-brand-950 dark:text-brand-300"
                            >
                                {{ $t('room.players.organizer') }}
                            </span>
                            <span
                                v-else-if="player.participant?.is_excluded"
                                class="rounded bg-red-50 px-1.5 py-0.5 text-[11px] font-medium text-red-700 dark:bg-red-950/60 dark:text-red-300"
                            >
                                {{ $t('room.players.excluded') }}
                            </span>
                            <span v-else-if="!player.isConnected" class="text-xs text-zinc-400 dark:text-zinc-500">
                                {{ $t('room.lobby.notThere') }}
                            </span>
                        </div>
                        <p
                            v-if="player.participant && player.participant.exclusion_votes > 0 && !player.participant.is_excluded"
                            class="text-xs text-amber-700 dark:text-amber-400"
                        >
                            {{ $t('room.players.votes', { votes: player.participant.exclusion_votes, needed: player.participant.exclusion_votes_needed }) }}
                        </p>
                    </div>
                    <button
                        v-if="canModerate(player.participant)"
                        type="button"
                        class="flex size-8 shrink-0 items-center justify-center rounded-lg text-zinc-400 hover:bg-red-50 hover:text-red-600 dark:hover:bg-red-950/50 dark:hover:text-red-400"
                        :class="[
                            focusRingClass,
                            !isOrganizer && myVotes.includes(player.id) && 'bg-amber-50 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300',
                        ]"
                        @click="
                            if (player.participant) {
                                isPlayersOpen = false;
                                emit('moderate', player.participant);
                            }
                        "
                    >
                        <AppIcon name="exclude" class="size-4!" />
                    </button>
                </li>
            </ul>

            <div v-if="spectators.length > 0" class="mt-3 border-t border-zinc-100 pt-3 dark:border-zinc-800">
                <p class="mb-2 text-xs font-medium text-zinc-500 dark:text-zinc-400">
                    {{ $t('room.spectators.title', { count: spectators.length }) }}
                </p>
                <div class="flex flex-wrap gap-1.5">
                    <span
                        v-for="spectator in spectators"
                        :key="spectator.id"
                        class="inline-flex items-center gap-1 rounded-full border border-zinc-200 bg-zinc-50 py-0.5 pr-1 pl-2.5 text-xs text-zinc-700 dark:border-zinc-700 dark:bg-zinc-800/70 dark:text-zinc-300"
                    >
                        <AppIcon name="eye" class="size-3.5! text-zinc-400" />
                        <span>{{ spectator.name }}</span>
                        <span v-if="spectator.is_read_only" class="text-[10px] text-zinc-400">({{ $t('room.spectators.readOnly') }})</span>
                        <button
                            v-if="isOrganizer && !watching"
                            type="button"
                            class="ml-0.5 rounded-full p-0.5 text-zinc-400 hover:bg-red-100 hover:text-red-600 dark:hover:bg-red-950/60 dark:hover:text-red-400"
                            :class="focusRingClass"
                            @click="
                                isPlayersOpen = false;
                                emit('excludeSpectator', spectator);
                            "
                        >
                            <AppIcon name="close" class="size-3!" />
                        </button>
                    </span>
                </div>
            </div>
        </ModalDialog>
    </main>
</template>
