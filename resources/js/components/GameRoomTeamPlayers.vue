<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import AppIcon from '@/components/AppIcon.vue';
import UserAvatar from '@/components/UserAvatar.vue';
import { focusRingClass } from '@/lib/buttons';
import { intlLocale } from '@/lib/i18n';
import type { GamePlayParticipant, GamePlaySpectator } from '@/types/models';

/**
 * Team-grouped player list for team-based room modes (Intercept, Spygrid): shows Team A and Team B with their scores,
 * optional role labels, presence/exclusion metadata, moderation controls, and watching spectators.
 */
const props = withDefaults(
    defineProps<{
        participants: GamePlayParticipant[];
        spectators?: GamePlaySpectator[];
        myId: string;
        teamAScore: number;
        teamBScore: number;
        roleOf?: (participant: GamePlayParticipant) => string | null;
        canModerate?: boolean;
        isOrganizer?: boolean;
        myVotes?: string[];
    }>(),
    {
        spectators: () => [],
        canModerate: false,
        isOrganizer: false,
        myVotes: () => [],
    },
);

const emit = defineEmits<{
    moderate: [participant: GamePlayParticipant];
    excludeSpectator: [spectator: GamePlaySpectator];
}>();

const { t } = useI18n();
const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));

const teamA = computed(() => props.participants.filter((p) => p.team === 'a'));
const teamB = computed(() => props.participants.filter((p) => p.team === 'b'));
const unassigned = computed(() => props.participants.filter((p) => !p.team));

const groups = computed(() =>
    [
        {
            key: 'a',
            label: t('room.intercept.teamA'),
            score: props.teamAScore,
            members: teamA.value,
            headerClass: 'text-blue-700 dark:text-blue-300',
            badgeClass: 'bg-blue-100 text-blue-800 dark:bg-blue-950/70 dark:text-blue-200',
        },
        {
            key: 'b',
            label: t('room.intercept.teamB'),
            score: props.teamBScore,
            members: teamB.value,
            headerClass: 'text-rose-700 dark:text-rose-300',
            badgeClass: 'bg-rose-100 text-rose-800 dark:bg-rose-950/70 dark:text-rose-200',
        },
        ...(unassigned.value.length > 0
            ? [
                  {
                      key: 'none',
                      label: t('room.intercept.unassigned'),
                      score: null as number | null,
                      members: unassigned.value,
                      headerClass: 'text-zinc-600 dark:text-zinc-400',
                      badgeClass: 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300',
                  },
              ]
            : []),
    ],
);

function isModerable(participant: GamePlayParticipant): boolean {
    return props.canModerate && participant.id !== props.myId && !participant.is_organizer && !participant.is_excluded;
}
</script>

<template>
    <div class="space-y-3">
        <section v-for="group in groups" :key="group.key">
            <div class="mb-1 flex items-center justify-between gap-2 px-1.5">
                <h3 class="text-xs font-semibold uppercase tracking-wide" :class="group.headerClass">{{ group.label }}</h3>
                <span v-if="group.score !== null" class="rounded-md px-1.5 py-0.5 text-xs font-bold tabular-nums" :class="group.badgeClass">
                    {{ numberFormat.format(group.score) }}
                </span>
            </div>
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                <li
                    v-for="participant in group.members"
                    :key="participant.id"
                    class="flex items-center gap-2.5 rounded-md px-1.5 py-1.5"
                    :class="{
                        'opacity-60': !participant.is_connected || participant.is_excluded,
                        'font-medium': participant.id === myId,
                    }"
                >
                    <UserAvatar :user="participant" size="sm" />
                    <span class="min-w-0 flex-1">
                        <span class="flex items-center gap-1.5">
                            <span class="truncate text-sm">{{ participant.name }}</span>
                            <span
                                v-if="roleOf?.(participant)"
                                class="shrink-0 rounded px-1.5 py-px text-[10px] font-medium"
                                :class="group.badgeClass"
                            >
                                {{ roleOf(participant) }}
                            </span>
                        </span>
                        <span class="block text-xs text-zinc-500 dark:text-zinc-400">
                            <template v-if="participant.is_organizer">{{ $t('room.players.organizer') }}</template>
                            <template v-if="participant.is_excluded">{{ $t('room.players.excluded') }}</template>
                            <template v-else-if="!participant.is_connected">
                                <template v-if="participant.is_organizer"> · </template>
                                {{ $t('room.players.disconnected') }}
                            </template>
                            <template v-if="canModerate && !participant.is_excluded && (participant.exclusion_votes ?? 0) > 0">
                                <template v-if="participant.is_organizer || !participant.is_connected"> · </template>
                                {{ $t('room.players.votes', { votes: participant.exclusion_votes, needed: participant.exclusion_votes_needed }) }}
                            </template>
                        </span>
                    </span>
                    <button
                        v-if="isModerable(participant)"
                        type="button"
                        class="flex size-8 shrink-0 items-center justify-center rounded-lg text-zinc-500 hover:bg-zinc-100 hover:text-red-700 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-red-400"
                        :class="[focusRingClass, { 'text-red-700 dark:text-red-400': myVotes.includes(participant.id) }]"
                        :aria-pressed="isOrganizer ? undefined : myVotes.includes(participant.id)"
                        @click="emit('moderate', participant)"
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
            </ul>
        </section>

        <div v-if="spectators.length > 0" class="border-t border-zinc-100 pt-3 dark:border-zinc-800">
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
                        v-if="isOrganizer && canModerate"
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
