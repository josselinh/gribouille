<script setup lang="ts">
import { computed } from 'vue';
import AppIcon from '@/components/AppIcon.vue';
import { intlLocale } from '@/lib/i18n';
import type { GamePlayParticipant, GameTurn } from '@/types/models';

/**
 * The ranking of the players of a room, the most points first: the current player named with "(you)" to find
 * themselves at a glance, the organizer, the drawer of the turn, those who found its word, and those who left.
 */
const props = withDefaults(
    defineProps<{
        participants: GamePlayParticipant[];
        turn: GameTurn | null;
        myId: string;
        /** Whether who is still in the room is shown: not once the play is over. */
        showsPresence?: boolean;
    }>(),
    { showsPresence: true },
);

const ranked = computed(() => [...props.participants].sort((first, second) => second.score - first.score || first.turn_order - second.turn_order));
const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));
const guesserIds = computed(() => new Set(props.turn?.guesses.map((guess) => guess.user_id) ?? []));
</script>

<template>
    <ol class="divide-y divide-zinc-100 dark:divide-zinc-800">
        <li
            v-for="(participant, index) in ranked"
            :key="participant.id"
            class="flex items-center gap-3 py-2"
            :class="{ 'opacity-60': showsPresence && !participant.is_connected, 'font-medium': participant.id === myId }"
        >
            <span class="w-5 text-right text-sm text-zinc-500 tabular-nums dark:text-zinc-400">{{ index + 1 }}</span>
            <span class="min-w-0 flex-1">
                <span class="block truncate">
                    {{ participant.id === myId ? $t('room.players.me', { name: participant.name }) : participant.name }}
                </span>
                <span class="block text-xs text-zinc-500 dark:text-zinc-400">
                    <template v-if="participant.is_organizer">{{ $t('room.players.organizer') }}</template>
                    <template v-if="showsPresence && !participant.is_connected">
                        <template v-if="participant.is_organizer"> · </template>
                        {{ $t('room.players.disconnected') }}
                    </template>
                </span>
            </span>
            <span v-if="turn && turn.status !== 'ended' && turn.drawer_id === participant.id" class="text-brand-700 dark:text-brand-300" :title="$t('room.players.drawing')">
                <AppIcon name="brush" />
                <span class="sr-only">{{ $t('room.players.drawing') }}</span>
            </span>
            <span v-else-if="guesserIds.has(participant.id)" class="text-emerald-600 dark:text-emerald-400" :title="$t('room.players.found')">
                <AppIcon name="check" />
                <span class="sr-only">{{ $t('room.players.found') }}</span>
            </span>
            <span class="text-sm tabular-nums">{{ numberFormat.format(participant.score) }}</span>
        </li>
    </ol>
</template>
