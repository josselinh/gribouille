<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import GameRoomGuessing from '@/components/GameRoomGuessing.vue';
import GameRoomImpostor from '@/components/GameRoomImpostor.vue';
import GameRoomLobby from '@/components/GameRoomLobby.vue';
import GameRoomRotatePrompt from '@/components/GameRoomRotatePrompt.vue';
import GameRoomTelephone from '@/components/GameRoomTelephone.vue';
import type { RoomLine } from '@/composables/useGameRoom';
import { useRoomDevice } from '@/composables/useRoomDevice';
import type {
    Game,
    GameImpostorRound,
    GamePlay,
    GamePlayParticipant,
    GamePlaySpectator,
    GameTelephoneMyStep,
    GameTelephoneRevealedChain,
    GameTelephoneRound,
    GameTurn,
} from '@/types/models';

useRoomDevice();

type ScreenKey = 'index' | 'lobby' | 'guessing' | 'telephone' | 'impostor';
type GuessingVariant = 'guesser' | 'drawer' | 'choosing' | 'paused';
type TelephoneVariant = 'draw' | 'describe' | 'reveal' | 'paused';
type ImpostorVariant = 'draw' | 'vote' | 'guess' | 'reveal' | 'paused';

const route = useRoute();
const router = useRouter();

const ME = 'dev-user-1';
const ALICE = 'dev-user-2';
const BOB = 'dev-user-3';
const CLAIRE = 'dev-user-4';

const screen = computed<ScreenKey>(() => {
    const raw = String(route.params.screen ?? 'index');
    if (raw === 'lobby' || raw === 'guessing' || raw === 'telephone' || raw === 'impostor') {
        return raw;
    }

    return 'index';
});

type DevLink = { label: string; screen: ScreenKey; variant?: string; mode?: string };

const INDEX_SECTIONS: Array<{ key: ScreenKey; title: string; rows: DevLink[][] }> = [
    {
        key: 'lobby',
        title: 'Lobby',
        rows: [
            [
                { label: 'Waiting room', screen: 'lobby' },
                { label: 'Waiting room (watch)', screen: 'lobby', variant: 'watch' },
            ],
        ],
    },
    {
        key: 'guessing',
        title: 'Guess & Draw',
        rows: [
            [
                { label: 'Guesser', screen: 'guessing', variant: 'guesser' },
                { label: 'Guesser (watch)', screen: 'guessing', variant: 'guesser', mode: 'watch' },
            ],
            [
                { label: 'Drawer', screen: 'guessing', variant: 'drawer' },
                { label: 'Drawer (watch)', screen: 'guessing', variant: 'drawer', mode: 'watch' },
            ],
            [
                { label: 'Choosing word', screen: 'guessing', variant: 'choosing' },
                { label: 'Choosing word (watch)', screen: 'guessing', variant: 'choosing', mode: 'watch' },
            ],
            [
                { label: 'Paused', screen: 'guessing', variant: 'paused' },
                { label: 'Paused (watch)', screen: 'guessing', variant: 'paused', mode: 'watch' },
            ],
        ],
    },
    {
        key: 'telephone',
        title: 'Telephone',
        rows: [
            [
                { label: 'Draw', screen: 'telephone', variant: 'draw' },
                { label: 'Draw (watch)', screen: 'telephone', variant: 'draw', mode: 'watch' },
            ],
            [
                { label: 'Describe', screen: 'telephone', variant: 'describe' },
                { label: 'Describe (watch)', screen: 'telephone', variant: 'describe', mode: 'watch' },
            ],
            [
                { label: 'Reveal', screen: 'telephone', variant: 'reveal' },
                { label: 'Reveal (watch)', screen: 'telephone', variant: 'reveal', mode: 'watch' },
            ],
            [
                { label: 'Paused', screen: 'telephone', variant: 'paused' },
                { label: 'Paused (watch)', screen: 'telephone', variant: 'paused', mode: 'watch' },
            ],
        ],
    },
    {
        key: 'impostor',
        title: 'Impostor',
        rows: [
            [
                { label: 'Draw', screen: 'impostor', variant: 'draw' },
                { label: 'Draw (impostor)', screen: 'impostor', variant: 'draw', mode: 'impostor' },
                { label: 'Draw (watch)', screen: 'impostor', variant: 'draw', mode: 'watch' },
            ],
            [
                { label: 'Vote', screen: 'impostor', variant: 'vote' },
                { label: 'Vote (watch)', screen: 'impostor', variant: 'vote', mode: 'watch' },
            ],
            [
                { label: 'Guess', screen: 'impostor', variant: 'guess' },
                { label: 'Guess (watch)', screen: 'impostor', variant: 'guess', mode: 'watch' },
            ],
            [
                { label: 'Reveal', screen: 'impostor', variant: 'reveal' },
                { label: 'Reveal (watch)', screen: 'impostor', variant: 'reveal', mode: 'watch' },
            ],
            [
                { label: 'Paused', screen: 'impostor', variant: 'paused' },
                { label: 'Paused (watch)', screen: 'impostor', variant: 'paused', mode: 'watch' },
            ],
        ],
    },
];

const isSectionIndex = computed(
    () => (screen.value === 'guessing' || screen.value === 'telephone' || screen.value === 'impostor') && !route.params.variant,
);
const visibleSections = computed(() =>
    isSectionIndex.value ? INDEX_SECTIONS.filter((section) => section.key === screen.value) : INDEX_SECTIONS,
);

const GUESSING_VARIANTS: GuessingVariant[] = ['guesser', 'drawer', 'choosing', 'paused'];
const TELEPHONE_VARIANTS: TelephoneVariant[] = ['draw', 'describe', 'reveal', 'paused'];
const IMPOSTOR_VARIANTS: ImpostorVariant[] = ['draw', 'vote', 'guess', 'reveal', 'paused'];

const isWatch = computed(() => route.params.variant === 'watch' || route.params.mode === 'watch');
const isImpostorMode = computed(() => screen.value === 'impostor' && route.params.mode === 'impostor');

const guessingVariant = computed<GuessingVariant>(() => {
    const raw = String(route.params.variant ?? 'guesser');
    return GUESSING_VARIANTS.includes(raw as GuessingVariant) ? (raw as GuessingVariant) : 'guesser';
});
const telephoneVariant = computed<TelephoneVariant>(() => {
    const raw = String(route.params.variant ?? 'draw');
    return TELEPHONE_VARIANTS.includes(raw as TelephoneVariant) ? (raw as TelephoneVariant) : 'draw';
});
const impostorVariant = computed<ImpostorVariant>(() => {
    const raw = String(route.params.variant ?? 'draw');
    return IMPOSTOR_VARIANTS.includes(raw as ImpostorVariant) ? (raw as ImpostorVariant) : 'draw';
});

const participants = computed<GamePlayParticipant[]>(() => [
    { id: ME, name: 'Josselin', score: 1240, turn_order: 1, is_connected: true, is_organizer: true, is_excluded: false, exclusion_votes: 0, exclusion_votes_needed: 2 },
    { id: ALICE, name: 'Alice', score: 980, turn_order: 2, is_connected: true, is_organizer: false, is_excluded: false, exclusion_votes: 0, exclusion_votes_needed: 2 },
    { id: BOB, name: 'Bob', score: 750, turn_order: 3, is_connected: true, is_organizer: false, is_excluded: false, exclusion_votes: 0, exclusion_votes_needed: 2 },
    { id: CLAIRE, name: 'Claire', score: 420, turn_order: 4, is_connected: false, is_organizer: false, is_excluded: false, exclusion_votes: 0, exclusion_votes_needed: 2 },
]);

const spectators: GamePlaySpectator[] = [
    { id: 'dev-spec-1', name: 'Lucas' },
];

const lines = ref<RoomLine[]>([
    { id: 'm1', kind: 'message', userId: ALICE, userName: 'Alice', text: 'Salut tout le monde !', isSpectator: false },
    { id: 'm2', kind: 'message', userId: BOB, userName: 'Bob', text: 'Prêt pour la partie 😄', isSpectator: false },
    { id: 'm3', kind: 'message', userId: 'dev-spec-1', userName: 'Lucas', text: 'Je vous regarde depuis le canapé', isSpectator: true },
    { id: 'm4', kind: 'close', text: 'plage' },
    { id: 'm5', kind: 'found', userId: BOB, points: 320 },
    { id: 'm6', kind: 'message', userId: ME, userName: 'Josselin', text: 'Bien joué !', isSpectator: false },
]);

const baseSettings = {
    turn_seconds: 80,
    choosing_seconds: 15,
    word_choices: 3,
    revealed_letters: 2,
    shows_first_letter: true,
    shows_word_group: true,
    only_organizer_draws: false,
    description_seconds: 30,
    max_chain_steps: 6,
    impostor_laps: 2,
    voting_seconds: 60,
    guessing_seconds: 20,
    intercept_rounds: 3,
    intercept_clues_count: 3,
    intercept_max_guesses: 3,
    intercept_clue_reveal_mode: 'one_by_one' as const,
    intercept_guessers_per_team: 1,
    intercept_choosing_seconds: 30,
    intercept_writing_seconds: 120,
    intercept_comparing_seconds: 60,
    intercept_guessing_seconds: 60,
    chameleon_grid_size: 16,
    chameleon_clue_laps: 1,
    chameleon_clue_seconds: 45,
    chameleon_voting_seconds: 60,
    chameleon_guessing_seconds: 30,
    codenames_grid_size: 25,
    codenames_clue_seconds: 90,
    codenames_guessing_seconds: 120,
};

const mockGame = computed<Game>(
    () =>
        ({
            id: 'dev-game-1',
            title: '🌆 Soirée dessin (dev)',
            visibility: 'public',
            status: 'open',
            mode: screen.value === 'lobby' ? 'guessing' : screen.value,
            language: 'fr',
            players: participants.value.map((p) => ({ id: p.id, name: p.name })),
        }) as unknown as Game,
);

const mockLobbyPlay = computed<GamePlay>(() => ({
    id: 'dev-play-1',
    game_id: 'dev-game-1',
    status: 'lobby',
    mode: 'guessing',
    settings: { mode: 'guessing', ...baseSettings },
    started_at: null,
    ended_at: null,
    end_reason: null,
    paused_at: null,
    frozen_at: null,
    launches_at: new Date(Date.now() + 95_000).toISOString(),
    participants: participants.value,
    spectators,
    my_exclusion_votes: [],
    turn: null,
    server_time: new Date().toISOString(),
}));

const guessingTurn = computed<GameTurn>(() => {
    const isDrawerRole = guessingVariant.value === 'drawer' || guessingVariant.value === 'choosing';
    const isChoosing = guessingVariant.value === 'choosing';

    return {
        id: 'dev-turn-1',
        number: 2,
        status: isChoosing ? 'choosing' : 'drawing',
        drawer_id: isDrawerRole ? ME : ALICE,
        choosing_ends_at: isChoosing ? new Date(Date.now() + 12_000).toISOString() : null,
        started_at: isChoosing ? null : new Date(Date.now() - 25_000).toISOString(),
        ends_at: isChoosing ? null : new Date(Date.now() + 55_000).toISOString(),
        ended_at: null,
        end_reason: null,
        word: isDrawerRole && !isWatch.value ? 'parasol' : null,
        hint: isChoosing ? null : ['p', null, null, 'a', null, null, 'l'],
        word_group_name: 'Plage',
        guesses: [{ user_id: BOB, points: 320 }],
        drawer_points: 110,
    };
});

const telephoneRound = computed<GameTelephoneRound>(() => {
    const isReveal = telephoneVariant.value === 'reveal';
    const status = isReveal ? 'revealing' : 'playing';
    const kind = telephoneVariant.value === 'describe' ? 'describe' : 'draw';

    return {
        id: 'dev-tel-1',
        number: 1,
        status,
        total_steps: 4,
        current_step: 2,
        step_kind: kind,
        step_started_at: new Date(Date.now() - 10_000).toISOString(),
        step_ends_at: new Date(Date.now() + 45_000).toISOString(),
        ready_count: 1,
        active_count: 3,
        ready_user_ids: [BOB],
        player_order: [ME, ALICE, BOB],
        chains_count: 2,
        reveal_chain_index: 0,
        reveal_step_number: 2,
        reveal_advances_at: null,
        is_reveal_complete: false,
        active_vote_count: 1,
        active_voter_ids: [ALICE],
        eligible_voters_count: 2,
    };
});

const telephoneMyStep = computed<GameTelephoneMyStep>(() =>
    telephoneVariant.value === 'describe'
        ? {
              id: 'dev-step-2',
              step_number: 2,
              kind: 'describe',
              description: '',
              has_drawing: false,
              is_ready: false,
              prompt: { kind: 'word', text: 'Un chat sur un vélo', word_group_name: 'Animaux' },
          }
        : {
              id: 'dev-step-1',
              step_number: 1,
              kind: 'draw',
              description: null,
              has_drawing: false,
              is_ready: false,
              prompt: { kind: 'word', text: 'Un château de sable', word_group_name: 'Plage' },
          },
);

const telephoneChains: GameTelephoneRevealedChain[] = [
    {
        id: 'dev-chain-1',
        position: 0,
        owner_id: ME,
        word: 'Château de sable',
        word_group_name: 'Plage',
        steps: [
            { id: 'rs1', step_number: 1, kind: 'draw', author_id: ALICE, description: null, has_drawing: false, is_hidden: false, votes_up: 2, votes_down: 0 },
            { id: 'rs2', step_number: 2, kind: 'describe', author_id: BOB, description: 'Une maison en carton avec des seaux', has_drawing: false, is_hidden: false, votes_up: 1, votes_down: 0 },
        ],
    },
];

const impostorRound = computed<GameImpostorRound>(() => {
    const status =
        impostorVariant.value === 'vote'
            ? 'voting'
            : impostorVariant.value === 'guess'
              ? 'guessing'
              : impostorVariant.value === 'reveal'
                ? 'revealing'
                : 'drawing';

    return {
        id: 'dev-imp-1',
        number: 1,
        status,
        total_laps: 2,
        current_lap: 1,
        players: [
            { user_id: ME, color: '#2563eb', order: 0 },
            { user_id: ALICE, color: '#e11d48', order: 1 },
            { user_id: BOB, color: '#16a34a', order: 2 },
        ],
        current_turn_index: 0,
        current_drawer_id: ME,
        phase_started_at: new Date(Date.now() - 8_000).toISOString(),
        phase_ends_at: status === 'revealing' ? null : new Date(Date.now() + 42_000).toISOString(),
        word: status === 'revealing' || (!isWatch.value && !isImpostorMode.value) ? 'phare' : null,
        word_group_name: 'Mer',
        impostor_id: status === 'revealing' ? BOB : (impostorVariant.value === 'guess' || isImpostorMode.value) && !isWatch.value ? ME : null,
        impostor_guess: status === 'revealing' ? 'tour' : null,
        outcome: status === 'revealing' ? 'artists_won' : null,
        has_drawing: false,
        is_hidden: false,
        votes_count: 1,
        voted_user_ids: [ALICE],
        votes: status === 'revealing' ? [{ voter_id: ALICE, accused_id: BOB }] : [],
        strokes: [],
    };
});

async function fakeSend(text: string): Promise<void> {
    lines.value = [
        ...lines.value,
        { id: `local-${Date.now()}`, kind: 'message', userId: ME, userName: 'Josselin', text, isSpectator: false },
    ];
}

const noop = async (): Promise<void> => undefined;

const SAMPLE_MESSAGES: Array<{ userId: string; userName: string; text: string; isSpectator: boolean }> = [
    { userId: ALICE, userName: 'Alice', text: 'Je pense que c’est un parasol !', isSpectator: false },
    { userId: BOB, userName: 'Bob', text: 'Ah bien vu 😄', isSpectator: false },
    { userId: 'dev-spec-1', userName: 'Lucas', text: 'Joli dessin !', isSpectator: true },
    { userId: CLAIRE, userName: 'Claire', text: 'Un château de sable ?', isSpectator: false },
    { userId: ME, userName: 'Josselin', text: 'Presque !', isSpectator: false },
    { userId: ALICE, userName: 'Alice', text: 'Un transat sinon ?', isSpectator: false },
];

let messageIndex = 0;
let messageTimer: number | undefined;

onMounted(() => {
    messageTimer = window.setInterval(() => {
        const sample = SAMPLE_MESSAGES[messageIndex % SAMPLE_MESSAGES.length]!;
        messageIndex += 1;
        lines.value = [...lines.value, { id: `auto-${messageIndex}`, kind: 'message', ...sample }];
    }, 5_000);
});

onUnmounted(() => {
    window.clearInterval(messageTimer);
});

const isConfirmingLeave = ref(false);

function requestLeave(): void {
    isConfirmingLeave.value = true;
}

function confirmLeave(): void {
    isConfirmingLeave.value = false;
    goTo('lobby');
}

function goTo(target: ScreenKey): void {
    void router.push({ name: 'dev.screens', params: { screen: target } });
}

watch(
    () => route.params.screen,
    (value) => {
        if (!value) {
            void router.replace({ name: 'dev.screens', params: { screen: 'index' } });
        }
    },
    { immediate: true },
);
</script>

<template>
    <div
        class="fixed inset-x-0 flex flex-col overflow-hidden bg-zinc-50 text-zinc-900 dark:bg-zinc-950 dark:text-zinc-100"
        style="top: var(--room-top, 0); height: var(--room-height, 100dvh)"
    >
        <main v-if="screen === 'index' || isSectionIndex" class="mx-auto flex w-full max-w-4xl flex-1 flex-col gap-6 overflow-y-auto px-4 py-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h1 class="text-xl font-semibold">
                    {{ isSectionIndex ? visibleSections[0]?.title : 'Dev game screens' }}
                </h1>
                <RouterLink
                    v-if="isSectionIndex"
                    :to="{ name: 'dev.screens', params: { screen: 'index' } }"
                    class="rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-sm font-medium text-zinc-700 transition-colors hover:border-brand-300 hover:bg-brand-50 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:border-brand-700 dark:hover:bg-brand-950/40"
                >
                    ← All screens
                </RouterLink>
            </div>
            <div v-if="!isSectionIndex" class="grid gap-2 sm:grid-cols-3">
                <RouterLink
                    v-for="section in INDEX_SECTIONS.filter((s) => s.key !== 'lobby')"
                    :key="section.key"
                    :to="{ name: 'dev.screens', params: { screen: section.key } }"
                    class="flex flex-col gap-0.5 rounded-xl border border-zinc-200 bg-white px-4 py-3 text-sm font-medium transition-colors hover:border-brand-300 hover:bg-brand-50 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-brand-700 dark:hover:bg-brand-950/40"
                >
                    <span>{{ section.title }}</span>
                    <span class="font-mono text-xs font-normal text-zinc-400">/dev/{{ section.key }}</span>
                </RouterLink>
            </div>
            <section v-for="section in visibleSections" v-else :key="section.key" class="space-y-2">
                <div class="space-y-2">
                    <div
                        v-for="(row, rowIndex) in section.rows"
                        :key="rowIndex"
                        class="grid gap-2 sm:grid-cols-3"
                    >
                        <RouterLink
                            v-for="link in row"
                            :key="`${link.screen}-${link.variant ?? ''}-${link.mode ?? ''}`"
                            :to="{
                                name: 'dev.screens',
                                params: link.mode
                                    ? { screen: link.screen, variant: link.variant, mode: link.mode }
                                    : link.variant
                                      ? { screen: link.screen, variant: link.variant }
                                      : { screen: link.screen },
                            }"
                            class="flex flex-col gap-0.5 rounded-xl border border-zinc-200 bg-white px-4 py-3 text-sm font-medium transition-colors hover:border-brand-300 hover:bg-brand-50 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-brand-700 dark:hover:bg-brand-950/40"
                        >
                            <span>{{ link.label }}</span>
                            <span class="font-mono text-xs font-normal text-zinc-400">/dev/{{ link.screen }}{{ link.variant ? `/${link.variant}` : '' }}{{ link.mode ? `/${link.mode}` : '' }}</span>
                        </RouterLink>
                    </div>
                </div>
            </section>
        </main>

        <GameRoomLobby
            v-else-if="screen === 'lobby'"
            :game="mockGame"
            :play="mockLobbyPlay"
            :lines="lines"
            :my-id="isWatch ? '' : ME"
            :is-organizer="!isWatch"
            :watching="isWatch"
            :connected-count="3"
            :min-players="2"
            has-connected-drawer
            lobby-waits-for="countdown"
            :seconds-left="95"
            :send="fakeSend"
            @leave="requestLeave"
        />

        <GameRoomGuessing
            v-else-if="screen === 'guessing'"
            game-id="dev-game-1"
            :channel="null"
            :turn="guessingTurn"
            :participants="participants"
            :spectators="spectators"
            :lines="lines"
            :my-id="isWatch ? '' : ME"
            :my-votes="[]"
            :choices="
                isWatch
                    ? []
                    : [
                          { id: 'w1', name: 'parasol', word_group_name: 'Plage' },
                          { id: 'w2', name: 'coquillage', word_group_name: 'Plage' },
                          { id: 'w3', name: 'glace', word_group_name: 'Plage' },
                          { id: 'w4', name: 'château de sable', word_group_name: 'Plage' },
                          { id: 'w5', name: 'bouée flamant rose', word_group_name: 'Plage' },
                          { id: 'w6', name: 'crabe', word_group_name: 'Plage' },
                          { id: 'w7', name: 'phare breton', word_group_name: 'Plage' },
                      ]
            "
            :is-drawer="!isWatch && (guessingVariant === 'drawer' || guessingVariant === 'choosing')"
            :has-guessed="false"
            :is-organizer="!isWatch"
            :only-organizer-draws="false"
            :is-paused="guessingVariant === 'paused'"
            :watching="isWatch"
            :read-only="isWatch"
            :seconds-left="55"
            :send="fakeSend"
            :choose="noop"
            @leave="requestLeave"
        />

        <GameRoomTelephone
            v-else-if="screen === 'telephone'"
            game-id="dev-game-1"
            :round="telephoneRound"
            :my-step="isWatch ? null : telephoneMyStep"
            :chains="telephoneChains"
            :participants="participants"
            :spectators="spectators"
            :lines="lines"
            :my-id="isWatch ? '' : ME"
            :my-votes="[]"
            :is-organizer="!isWatch"
            :connected-count="3"
            :is-paused="telephoneVariant === 'paused'"
            :watching="isWatch"
            :read-only="isWatch"
            :seconds-left="45"
            :send="fakeSend"
            :submit-step="noop"
            :unready-step="noop"
            :advance-reveal="noop"
            :jump-reveal="noop"
            :next-round="noop"
            :report-step="noop"
            @leave="requestLeave"
        />

        <GameRoomImpostor
            v-else
            game-id="dev-game-1"
            :round="impostorRound"
            :my-role="isWatch ? null : (impostorVariant === 'guess' || isImpostorMode ? 'impostor' : 'artist')"
            :my-vote="null"
            :my-id="isWatch ? '' : ME"
            :my-votes="[]"
            :participants="participants"
            :spectators="spectators"
            :lines="lines"
            :channel="null"
            :is-organizer="!isWatch"
            :connected-count="3"
            :is-paused="impostorVariant === 'paused'"
            :watching="isWatch"
            :read-only="isWatch"
            :seconds-left="42"
            :send="fakeSend"
            :submit-stroke="noop"
            :vote="noop"
            :submit-guess="noop"
            :next-round="noop"
            :report-round="noop"
            @leave="requestLeave"
        />

        <ConfirmDialog
            v-model:open="isConfirmingLeave"
            :title="$t('room.leave.title')"
            :message="$t('room.leave.message')"
            :confirm-label="$t('room.leave.confirm')"
            @confirm="confirmLeave"
        />

        <GameRoomRotatePrompt />
    </div>
</template>
