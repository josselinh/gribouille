<script setup lang="ts" generic="T extends GameResultParticipant & Partial<Pick<GamePlayParticipant, 'is_connected' | 'exclusion_votes' | 'exclusion_votes_needed'>>">
import { computed } from 'vue';
import AppIcon from '@/components/AppIcon.vue';
import UserAvatar from '@/components/UserAvatar.vue';
import UserLink from '@/components/UserLink.vue';
import { focusRingClass } from '@/lib/buttons';
import { intlLocale } from '@/lib/i18n';
import type { GamePlayParticipant, GameResultParticipant, GameTurn } from '@/types/models';

/**
 * The ranking of the players of a room, the most points first: the current player in bold to find themselves at a
 * glance, the organizer, the drawer of the turn, those who found its word, those who left and those
 * excluded. While the room is open, each other player but the organizer has a button to exclude them (the organizer)
 * or vote to (the others), and the votes against them are counted.
 */
const props = withDefaults(
    defineProps<{
        participants: T[];
        turn: GameTurn | null;
        myId: string;
        /** Whether who is still in the room is shown: not once the play is over. */
        showsPresence?: boolean;
        /** Whether the players can be excluded from here: while the room is open. */
        canModerate?: boolean;
        /** Whether the current user organizes the game, who excludes at once rather than voting. */
        isOrganizer?: boolean;
        /** The players the current user votes to exclude. */
        myVotes?: string[];
        /** Whether each player's name links to their user page: in the results, for verified members. */
        linksUsers?: boolean;
        /** When only the organizer draws, they are shown outside the ranked scores. */
        onlyOrganizerDraws?: boolean;
    }>(),
    { showsPresence: true, canModerate: false, isOrganizer: false, myVotes: () => [], linksUsers: false, onlyOrganizerDraws: false },
);

defineEmits<{
    /** The user wants to exclude this player, vote to, or take back their vote. */
    moderate: [participant: T];
}>();

function isModerable(participant: T): boolean {
    return props.canModerate && participant.id !== props.myId && !participant.is_organizer && !participant.is_excluded;
}

const ranked = computed(() =>
    [...props.participants]
        .filter((participant) => !(props.onlyOrganizerDraws && participant.is_organizer))
        .sort((first, second) => second.score - first.score || first.turn_order - second.turn_order),
);
const soloDrawer = computed(() => (props.onlyOrganizerDraws ? (props.participants.find((participant) => participant.is_organizer) ?? null) : null));
const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));
const guesserIds = computed(() => new Set(props.turn?.guesses.map((guess) => guess.user_id) ?? []));
const guessPointsByUserId = computed(() => new Map((props.turn?.guesses ?? []).map((guess) => [guess.user_id, guess.points])));
</script>

<template>
    <div
        v-if="soloDrawer"
        class="flex items-center gap-3 border-b border-zinc-200 py-2 dark:border-zinc-700"
        :class="{ 'opacity-60': showsPresence && !soloDrawer.is_connected, 'font-medium': soloDrawer.id === myId }"
    >
        <UserAvatar :user="soloDrawer" size="sm" />
        <span class="min-w-0 flex-1">
            <span class="block truncate">
                <UserLink v-if="linksUsers" :user="soloDrawer" />
                <template v-else>{{ soloDrawer.name }}</template>
            </span>
            <span class="block text-xs text-zinc-500 dark:text-zinc-400">
                {{ $t('room.players.drawerOnly') }}
                <template v-if="showsPresence && !soloDrawer.is_connected"> · {{ $t('room.players.disconnected') }}</template>
            </span>
        </span>
        <span v-if="turn && turn.status !== 'ended' && turn.drawer_id === soloDrawer.id" class="text-brand-700 dark:text-brand-300" :title="$t('room.players.drawing')">
            <AppIcon name="brush" />
            <span class="sr-only">{{ $t('room.players.drawing') }}</span>
        </span>
    </div>
    <ol class="divide-y divide-zinc-100 dark:divide-zinc-800">
        <li
            v-for="(participant, index) in ranked"
            :key="participant.id"
            class="-mx-1.5 flex items-center gap-3 rounded-md px-1.5 py-2 transition-colors duration-300"
            :class="{
                'opacity-60': (showsPresence && !participant.is_connected) || participant.is_excluded,
                'font-medium': participant.id === myId,
                'bg-emerald-50/70 dark:bg-emerald-950/30': turn?.status === 'drawing' && guesserIds.has(participant.id),
            }"
        >
            <span class="w-5 text-right text-sm text-zinc-500 tabular-nums dark:text-zinc-400">{{ index + 1 }}</span>
            <UserAvatar :user="participant" size="sm" />
            <span class="min-w-0 flex-1">
                <span class="block truncate">
                    <UserLink v-if="linksUsers" :user="participant" />
                    <template v-else>{{ participant.name }}</template>
                </span>
                <span class="block text-xs text-zinc-500 dark:text-zinc-400">
                    <template v-if="participant.is_organizer">{{ $t('room.players.organizer') }}</template>
                    <template v-if="participant.is_excluded">{{ $t('room.players.excluded') }}</template>
                    <template v-else-if="showsPresence && !participant.is_connected">
                        <template v-if="participant.is_organizer"> · </template>
                        {{ $t('room.players.disconnected') }}
                    </template>
                    <template v-if="canModerate && !participant.is_excluded && (participant.exclusion_votes ?? 0) > 0">
                        <template v-if="participant.is_organizer || (showsPresence && !participant.is_connected)"> · </template>
                        {{ $t('room.players.votes', { votes: participant.exclusion_votes, needed: participant.exclusion_votes_needed }) }}
                    </template>
                </span>
            </span>
            <span v-if="turn && turn.status !== 'ended' && turn.drawer_id === participant.id" class="text-brand-700 dark:text-brand-300" :title="$t('room.players.drawing')">
                <AppIcon name="brush" />
                <span class="sr-only">{{ $t('room.players.drawing') }}</span>
            </span>
            <span v-else-if="guesserIds.has(participant.id)" class="inline-flex items-center gap-1 text-emerald-600 dark:text-emerald-400" :title="$t('room.players.found')">
                <AppIcon name="check" />
                <span v-if="guessPointsByUserId.get(participant.id)" class="text-xs font-medium tabular-nums">+{{ numberFormat.format(guessPointsByUserId.get(participant.id)!) }}</span>
                <span class="sr-only">{{ $t('room.players.found') }}</span>
            </span>
            <span class="text-sm tabular-nums">{{ numberFormat.format(participant.score) }}</span>
            <button
                v-if="isModerable(participant)"
                type="button"
                class="flex size-8 shrink-0 items-center justify-center rounded-lg text-zinc-500 hover:bg-zinc-100 hover:text-red-700 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-red-400"
                :class="[focusRingClass, { 'text-red-700 dark:text-red-400': myVotes.includes(participant.id) }]"
                :aria-pressed="isOrganizer ? undefined : myVotes.includes(participant.id)"
                @click="$emit('moderate', participant)"
            >
                <AppIcon name="exclude" />
                <span class="sr-only">
                    {{
                        isOrganizer
                            ? $t('room.moderation.exclude', { name: participant.name })
                            : $t(myVotes.includes(participant.id) ? 'room.moderation.withdraw' : 'room.moderation.vote', { name: participant.name })
                    }}
                </span>
            </button>
        </li>
    </ol>
</template>
