<script setup lang="ts">
import AppIcon from '@/components/AppIcon.vue';
import { focusRingClass } from '@/lib/buttons';
import type { GamePlayParticipant } from '@/types/models';

/** A registered player of the waiting room, connected or not, with their place in the room once they entered it. */
export interface LobbyPlayer {
    id: string;
    name: string;
    isConnected: boolean;
    participant?: GamePlayParticipant;
}

/**
 * The registered players of the waiting room of a game, those connected first: those not there yet and those
 * excluded, the votes against each player, and a button to exclude them (the organizer) or vote to (the others), never
 * for the organizer, nor for a spectator (`readOnly`).
 */
defineProps<{
    players: LobbyPlayer[];
    myId: string;
    /** Whether the current user organizes the game, who excludes at once rather than voting. */
    isOrganizer: boolean;
    /** The players the current user votes to exclude. */
    myVotes: string[];
    /** For a spectator, who never excludes a player. */
    readOnly?: boolean;
}>();

defineEmits<{
    /** The user wants to exclude this player, vote to, or take back their vote. */
    moderate: [participant: GamePlayParticipant];
}>();
</script>

<template>
    <ul class="space-y-1 text-sm">
        <li v-for="player in players" :key="player.id" class="flex min-h-8 items-center gap-2" :class="{ 'text-zinc-400 dark:text-zinc-500': !player.isConnected }">
            <span class="size-2 rounded-full" :class="player.isConnected ? 'bg-emerald-500' : 'bg-zinc-300 dark:bg-zinc-600'" aria-hidden="true" />
            <span class="min-w-0 flex-1 truncate">{{ player.name }}</span>
            <span v-if="player.participant?.is_excluded" class="text-xs">{{ $t('room.players.excluded') }}</span>
            <span v-else-if="!player.isConnected" class="text-xs">{{ $t('room.lobby.notThere') }}</span>
            <span v-if="player.participant && player.participant.exclusion_votes > 0 && !player.participant.is_excluded" class="text-xs text-zinc-500 dark:text-zinc-400">
                {{ $t('room.players.votes', { votes: player.participant.exclusion_votes, needed: player.participant.exclusion_votes_needed }) }}
            </span>
            <button
                v-if="!readOnly && player.participant && player.id !== myId && !player.participant.is_organizer && !player.participant.is_excluded"
                type="button"
                class="flex size-8 shrink-0 items-center justify-center rounded-lg text-zinc-500 hover:bg-zinc-100 hover:text-red-700 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-red-400"
                :class="[focusRingClass, { 'text-red-700 dark:text-red-400': myVotes.includes(player.id) }]"
                :aria-pressed="isOrganizer ? undefined : myVotes.includes(player.id)"
                @click="$emit('moderate', player.participant)"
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
</template>
