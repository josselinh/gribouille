<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue';
import { focusRingClass } from '@/lib/buttons';
import type { GamePlayParticipant, GamePlaySpectator } from '@/types/models';

export interface LobbyPlayerEntry {
    id: string;
    name: string;
    isConnected: boolean;
    participant: GamePlayParticipant | null;
}

const props = defineProps<{
    players: LobbyPlayerEntry[];
    spectators: GamePlaySpectator[];
    myId: string;
    isOrganizer: boolean;
    myVotes: string[];
    watching?: boolean;
}>();

const emit = defineEmits<{
    moderate: [participant: GamePlayParticipant];
    excludeSpectator: [spectator: GamePlaySpectator];
}>();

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
    <div>
        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
            <li v-for="player in players" :key="player.id" class="flex items-center gap-2.5 py-2" :class="!player.isConnected && 'opacity-50'">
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
                    <button
                        v-if="isOrganizer && !watching"
                        type="button"
                        class="ml-0.5 rounded-full p-0.5 text-zinc-400 hover:bg-red-100 hover:text-red-600 dark:hover:bg-red-950/60 dark:hover:text-red-400"
                        :class="focusRingClass"
                        @click="emit('excludeSpectator', spectator)"
                    >
                        <AppIcon name="close" class="size-3!" />
                    </button>
                </span>
            </div>
        </div>
    </div>
</template>
