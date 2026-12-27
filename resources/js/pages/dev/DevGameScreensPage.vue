<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import GameRoomGuessing from '@/components/GameRoomGuessing.vue';
import GameRoomImpostor from '@/components/GameRoomImpostor.vue';
import GameRoomIntercept from '@/components/GameRoomIntercept.vue';
import GameRoomLobby from '@/components/GameRoomLobby.vue';
import GameRoomMimic from '@/components/GameRoomMimic.vue';
import GameRoomRotatePrompt from '@/components/GameRoomRotatePrompt.vue';
import GameRoomSpygrid from '@/components/GameRoomSpygrid.vue';
import GameRoomTelephone from '@/components/GameRoomTelephone.vue';
import type { RoomLine } from '@/composables/useGameRoom';
import { useRoomDevice } from '@/composables/useRoomDevice';
import type {
    Game,
    GameImpostorRound,
    GameInterceptChatScope,
    GameInterceptMessage,
    GameInterceptRound,
    GameMimicRound,
    GamePlay,
    GamePlayParticipant,
    GamePlaySpectator,
    GameSpygridCard,
    GameSpygridRound,
    GameTeam,
    GameTelephoneMyStep,
    GameTelephoneRevealedChain,
    GameTelephoneRound,
    GameTurn,
} from '@/types/models';

useRoomDevice();

type ScreenKey = 'index' | 'lobby' | 'guessing' | 'telephone' | 'impostor' | 'intercept' | 'mimic' | 'spygrid';
type GuessingVariant = 'guesser' | 'drawer' | 'choosing' | 'paused';
type TelephoneVariant = 'draw' | 'describe' | 'reveal' | 'paused';
type ImpostorVariant = 'draw' | 'vote' | 'guess' | 'reveal' | 'paused';
type InterceptVariant = 'choosing' | 'writing' | 'comparing' | 'guessing' | 'summary' | 'paused';
type MimicVariant = 'clues' | 'vote' | 'guess' | 'reveal' | 'paused';
type SpygridVariant = 'clue' | 'guessing' | 'reveal' | 'paused';

const route = useRoute();
const router = useRouter();

const ME = 'dev-user-1';
const ALICE = 'dev-user-2';
const BOB = 'dev-user-3';
const CLAIRE = 'dev-user-4';
const DIANE = 'dev-user-5';
const EMMA = 'dev-user-6';

const ALL_SCREENS: ScreenKey[] = ['lobby', 'guessing', 'telephone', 'impostor', 'intercept', 'mimic', 'spygrid'];

const screen = computed<ScreenKey>(() => {
    const raw = String(route.params.screen ?? 'index');
    if (ALL_SCREENS.includes(raw as ScreenKey)) {
        return raw as ScreenKey;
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
                { label: 'Waiting room (teams)', screen: 'lobby', variant: 'teams' },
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
    {
        key: 'intercept',
        title: 'Intercept',
        rows: [
            [
                { label: 'Choosing word (clue giver)', screen: 'intercept', variant: 'choosing' },
                { label: 'Choosing word (guesser)', screen: 'intercept', variant: 'choosing', mode: 'guesser' },
                { label: 'Choosing word (defender)', screen: 'intercept', variant: 'choosing', mode: 'defender' },
                { label: 'Choosing word (watch)', screen: 'intercept', variant: 'choosing', mode: 'watch' },
            ],
            [
                { label: 'Writing clues (clue giver)', screen: 'intercept', variant: 'writing' },
                { label: 'Writing clues (guesser)', screen: 'intercept', variant: 'writing', mode: 'guesser' },
                { label: 'Writing clues (defender)', screen: 'intercept', variant: 'writing', mode: 'defender' },
                { label: 'Writing clues (watch)', screen: 'intercept', variant: 'writing', mode: 'watch' },
            ],
            [
                { label: 'Comparing (clue giver)', screen: 'intercept', variant: 'comparing' },
                { label: 'Comparing (guesser)', screen: 'intercept', variant: 'comparing', mode: 'guesser' },
                { label: 'Comparing (defender)', screen: 'intercept', variant: 'comparing', mode: 'defender' },
                { label: 'Comparing (watch)', screen: 'intercept', variant: 'comparing', mode: 'watch' },
            ],
            [
                { label: 'Guessing (clue giver)', screen: 'intercept', variant: 'guessing' },
                { label: 'Guessing (guesser)', screen: 'intercept', variant: 'guessing', mode: 'guesser' },
                { label: 'Guessing (defender)', screen: 'intercept', variant: 'guessing', mode: 'defender' },
                { label: 'Guessing (watch)', screen: 'intercept', variant: 'guessing', mode: 'watch' },
            ],
            [
                { label: 'Summary', screen: 'intercept', variant: 'summary' },
                { label: 'Summary (watch)', screen: 'intercept', variant: 'summary', mode: 'watch' },
            ],
            [
                { label: 'Paused', screen: 'intercept', variant: 'paused' },
                { label: 'Paused (watch)', screen: 'intercept', variant: 'paused', mode: 'watch' },
            ],
        ],
    },
    {
        key: 'mimic',
        title: 'Mimic',
        rows: [
            [
                { label: 'Clues (insider)', screen: 'mimic', variant: 'clues' },
                { label: 'Clues (mimic)', screen: 'mimic', variant: 'clues', mode: 'mimic' },
                { label: 'Clues (watch)', screen: 'mimic', variant: 'clues', mode: 'watch' },
            ],
            [
                { label: 'Vote (insider)', screen: 'mimic', variant: 'vote' },
                { label: 'Vote (mimic)', screen: 'mimic', variant: 'vote', mode: 'mimic' },
                { label: 'Vote (watch)', screen: 'mimic', variant: 'vote', mode: 'watch' },
            ],
            [
                { label: 'Guess (mimic)', screen: 'mimic', variant: 'guess' },
                { label: 'Guess (insider)', screen: 'mimic', variant: 'guess', mode: 'insider' },
                { label: 'Guess (watch)', screen: 'mimic', variant: 'guess', mode: 'watch' },
            ],
            [
                { label: 'Reveal', screen: 'mimic', variant: 'reveal' },
                { label: 'Reveal (watch)', screen: 'mimic', variant: 'reveal', mode: 'watch' },
            ],
            [
                { label: 'Paused', screen: 'mimic', variant: 'paused' },
                { label: 'Paused (watch)', screen: 'mimic', variant: 'paused', mode: 'watch' },
            ],
        ],
    },
    {
        key: 'spygrid',
        title: 'Spy Grid',
        rows: [
            [
                { label: 'Clue (spymaster)', screen: 'spygrid', variant: 'clue' },
                { label: 'Clue (operative)', screen: 'spygrid', variant: 'clue', mode: 'operative' },
                { label: 'Clue (watch)', screen: 'spygrid', variant: 'clue', mode: 'watch' },
            ],
            [
                { label: 'Guessing (operative)', screen: 'spygrid', variant: 'guessing' },
                { label: 'Guessing (spymaster)', screen: 'spygrid', variant: 'guessing', mode: 'spymaster' },
                { label: 'Guessing (watch)', screen: 'spygrid', variant: 'guessing', mode: 'watch' },
            ],
            [
                { label: 'Reveal', screen: 'spygrid', variant: 'reveal' },
                { label: 'Reveal (watch)', screen: 'spygrid', variant: 'reveal', mode: 'watch' },
            ],
            [
                { label: 'Paused', screen: 'spygrid', variant: 'paused' },
                { label: 'Paused (watch)', screen: 'spygrid', variant: 'paused', mode: 'watch' },
            ],
        ],
    },
];

const isSectionIndex = computed(
    () =>
        (screen.value === 'guessing' ||
            screen.value === 'telephone' ||
            screen.value === 'impostor' ||
            screen.value === 'intercept' ||
            screen.value === 'mimic' ||
            screen.value === 'spygrid') &&
        !route.params.variant,
);
const visibleSections = computed(() =>
    isSectionIndex.value ? INDEX_SECTIONS.filter((section) => section.key === screen.value) : INDEX_SECTIONS,
);

const GUESSING_VARIANTS: GuessingVariant[] = ['guesser', 'drawer', 'choosing', 'paused'];
const TELEPHONE_VARIANTS: TelephoneVariant[] = ['draw', 'describe', 'reveal', 'paused'];
const IMPOSTOR_VARIANTS: ImpostorVariant[] = ['draw', 'vote', 'guess', 'reveal', 'paused'];
const INTERCEPT_VARIANTS: InterceptVariant[] = ['choosing', 'writing', 'comparing', 'guessing', 'summary', 'paused'];
const MIMIC_VARIANTS: MimicVariant[] = ['clues', 'vote', 'guess', 'reveal', 'paused'];
const SPYGRID_VARIANTS: SpygridVariant[] = ['clue', 'guessing', 'reveal', 'paused'];

const isWatch = computed(() => route.params.variant === 'watch' || route.params.mode === 'watch');
const isTeamsLobby = computed(() => screen.value === 'lobby' && route.params.variant === 'teams');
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
const interceptVariant = computed<InterceptVariant>(() => {
    const raw = String(route.params.variant ?? 'writing');
    return INTERCEPT_VARIANTS.includes(raw as InterceptVariant) ? (raw as InterceptVariant) : 'writing';
});
const mimicVariant = computed<MimicVariant>(() => {
    const raw = String(route.params.variant ?? 'clues');
    return MIMIC_VARIANTS.includes(raw as MimicVariant) ? (raw as MimicVariant) : 'clues';
});
const spygridVariant = computed<SpygridVariant>(() => {
    const raw = String(route.params.variant ?? 'clue');
    return SPYGRID_VARIANTS.includes(raw as SpygridVariant) ? (raw as SpygridVariant) : 'clue';
});

const playerTeams = ref<Record<string, GameTeam | null>>({
    [ME]: 'a',
    [ALICE]: 'a',
    [DIANE]: 'a',
    [BOB]: 'b',
    [CLAIRE]: 'b',
    [EMMA]: 'b',
});

function setMyTeam(team: GameTeam | null): void {
    playerTeams.value = { ...playerTeams.value, [ME]: team };
}

function randomizeTeams(): void {
    const ids = [ME, ALICE, BOB, CLAIRE, DIANE, EMMA].sort(() => Math.random() - 0.5);
    const next: Record<string, GameTeam | null> = {};
    ids.forEach((id, index) => {
        next[id] = index % 2 === 0 ? 'a' : 'b';
    });
    playerTeams.value = next;
}

const participants = computed<GamePlayParticipant[]>(() => [
    { id: ME, name: 'Josselin', score: 1240, turn_order: 1, team: playerTeams.value[ME] ?? null, is_connected: true, is_organizer: true, is_excluded: false, exclusion_votes: 0, exclusion_votes_needed: 2 },
    { id: ALICE, name: 'Alice', score: 980, turn_order: 2, team: playerTeams.value[ALICE] ?? null, is_connected: true, is_organizer: false, is_excluded: false, exclusion_votes: 0, exclusion_votes_needed: 2 },
    { id: BOB, name: 'Bob', score: 750, turn_order: 3, team: playerTeams.value[BOB] ?? null, is_connected: true, is_organizer: false, is_excluded: false, exclusion_votes: 0, exclusion_votes_needed: 2 },
    { id: CLAIRE, name: 'Claire', score: 420, turn_order: 4, team: playerTeams.value[CLAIRE] ?? null, is_connected: true, is_organizer: false, is_excluded: false, exclusion_votes: 0, exclusion_votes_needed: 2 },
    { id: DIANE, name: 'Diane', score: 610, turn_order: 5, team: playerTeams.value[DIANE] ?? null, is_connected: true, is_organizer: false, is_excluded: false, exclusion_votes: 0, exclusion_votes_needed: 2 },
    { id: EMMA, name: 'Emma', score: 540, turn_order: 6, team: playerTeams.value[EMMA] ?? null, is_connected: true, is_organizer: false, is_excluded: false, exclusion_votes: 0, exclusion_votes_needed: 2 },
]);

const spectators: GamePlaySpectator[] = [{ id: 'dev-spec-1', name: 'Lucas' }];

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
    mimic_grid_size: 16,
    mimic_clue_laps: 1,
    mimic_clue_seconds: 45,
    mimic_voting_seconds: 60,
    mimic_guessing_seconds: 30,
    spygrid_grid_size: 25,
    spygrid_clue_seconds: 90,
    spygrid_guessing_seconds: 120,
};

const mockGame = computed<Game>(
    () =>
        ({
            id: 'dev-game-1',
            title: '🌆 Soirée jeux (dev)',
            visibility: 'public',
            status: 'open',
            mode: screen.value === 'lobby' ? (isTeamsLobby.value ? 'intercept' : 'guessing') : screen.value,
            language: 'fr',
            players: participants.value.map((p) => ({ id: p.id, name: p.name })),
        }) as unknown as Game,
);

const mockLobbyPlay = computed<GamePlay>(() => {
    const mode = isTeamsLobby.value ? 'intercept' : 'guessing';
    return {
        id: 'dev-play-1',
        game_id: 'dev-game-1',
        status: 'lobby',
        mode,
        settings: { mode, ...baseSettings },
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
    };
});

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
            { user_id: ME, color: '#2563eb' },
            { user_id: ALICE, color: '#e11d48' },
            { user_id: BOB, color: '#16a34a' },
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

// --- Intercept mocks ---
const interceptMyRole = computed<'clue_giver' | 'guesser' | 'defender' | null>(() => {
    if (isWatch.value) {
        return null;
    }
    const mode = String(route.params.mode ?? 'clue_giver');
    if (mode === 'guesser' || mode === 'defender') {
        return mode;
    }
    return 'clue_giver';
});

const interceptMyTeam = computed<GameTeam | null>(() => {
    if (!interceptMyRole.value) {
        return null;
    }
    return interceptMyRole.value === 'defender' ? 'b' : 'a';
});

const interceptMyChatScope = computed<GameInterceptChatScope | null>(() => {
    if (!interceptMyRole.value) {
        return null;
    }
    if (interceptMyRole.value === 'clue_giver') {
        return 'attacking_givers';
    }
    if (interceptMyRole.value === 'defender') {
        return 'defending';
    }
    return 'guessers';
});

const interceptMessages = ref<GameInterceptMessage[]>([
    {
        id: 'ic-m1',
        scope: 'attacking_givers',
        user_id: ALICE,
        user_name: 'Alice',
        text: 'Je pense à « soleil » et « sable », trop évident ?',
        sent_at: new Date(Date.now() - 45_000).toISOString(),
    },
    {
        id: 'ic-m2',
        scope: 'attacking_givers',
        user_id: ME,
        user_name: 'Josselin',
        text: 'On peut mettre « ombre » plutôt que « sable » !',
        sent_at: new Date(Date.now() - 20_000).toISOString(),
    },
    {
        id: 'ic-m3',
        scope: 'defending',
        user_id: BOB,
        user_name: 'Bob',
        text: 'Ils vont sûrement proposer « plage » ou « été ».',
        sent_at: new Date(Date.now() - 35_000).toISOString(),
    },
]);

async function fakeSendInterceptMessage(text: string): Promise<void> {
    if (!interceptMyChatScope.value) {
        return;
    }
    interceptMessages.value = [
        ...interceptMessages.value,
        {
            id: `ic-local-${Date.now()}`,
            scope: interceptMyChatScope.value,
            user_id: ME,
            user_name: 'Josselin',
            text,
            sent_at: new Date().toISOString(),
        },
    ];
}

const interceptRound = computed<GameInterceptRound>(() => {
    const status =
        interceptVariant.value === 'choosing'
            ? 'choosing_word'
            : interceptVariant.value === 'comparing'
              ? 'comparing_clues'
              : interceptVariant.value === 'guessing'
                ? 'guessing'
                : interceptVariant.value === 'summary'
                  ? 'round_summary'
                  : 'writing_clues';

    const showWord =
        status === 'round_summary' ||
        (!isWatch.value && (interceptMyRole.value === 'clue_giver' || interceptMyRole.value === 'defender') && status !== 'choosing_word');

    return {
        id: 'dev-int-1',
        number: 1,
        turn_number: 1,
        attacking_team: 'a',
        status,
        clue_giver_ids: [ME, ALICE],
        guesser_ids: [DIANE],
        defender_ids: [BOB, CLAIRE, EMMA],
        ready_user_ids: status === 'writing_clues' ? [ALICE] : [],
        attacking_clues_locked: status === 'comparing_clues' || status === 'guessing' || status === 'round_summary',
        defending_clues_locked: status === 'comparing_clues' || status === 'guessing' || status === 'round_summary',
        revealed_clues_count: status === 'guessing' ? 2 : status === 'round_summary' ? 3 : 0,
        attempts_used: status === 'guessing' || status === 'round_summary' ? 1 : 0,
        word: showWord ? 'parasol' : null,
        word_group_name: 'Plage',
        word_choices: [
            { id: 'w1', name: 'parasol', word_group_name: 'Plage' },
            { id: 'w2', name: 'phare', word_group_name: 'Mer' },
            { id: 'w3', name: 'coquillage', word_group_name: 'Plage' },
        ],
        word_choice_votes: { [ALICE]: 'w1' },
        word_found: status === 'round_summary',
        clean_sweep: false,
        attacking_points: status === 'round_summary' ? 2 : 0,
        defending_points: status === 'round_summary' ? 1 : 0,
        phase_started_at: new Date(Date.now() - 15_000).toISOString(),
        phase_ends_at: status === 'round_summary' ? null : new Date(Date.now() + 75_000).toISOString(),
        attacking_clues: [
            { id: 'ac1', author_id: ME, text: 'ombre', is_selected: true, reveal_order: 1, is_matched: false, votes_count: 2, voter_ids: [ME, ALICE], voted_by_me: true },
            { id: 'ac2', author_id: ALICE, text: 'piquet', is_selected: true, reveal_order: 2, is_matched: false, votes_count: 1, voter_ids: [ALICE], voted_by_me: false },
            { id: 'ac3', author_id: ME, text: 'serviette', is_selected: true, reveal_order: 3, is_matched: status === 'round_summary', votes_count: 2, voter_ids: [ME, ALICE], voted_by_me: true },
            { id: 'ac4', author_id: ALICE, text: 'été', is_selected: false, reveal_order: null, is_matched: false, votes_count: 0, voter_ids: [], voted_by_me: false },
        ],
        defending_clues: [
            { id: 'dc1', author_id: BOB, text: 'soleil', is_selected: true, reveal_order: null, is_matched: false, votes_count: 2, voter_ids: [BOB, CLAIRE], voted_by_me: false },
            { id: 'dc2', author_id: CLAIRE, text: 'plage', is_selected: true, reveal_order: null, is_matched: status === 'round_summary', votes_count: 3, voter_ids: [BOB, CLAIRE, EMMA], voted_by_me: false },
            { id: 'dc3', author_id: EMMA, text: 'sable', is_selected: true, reveal_order: null, is_matched: false, votes_count: 2, voter_ids: [CLAIRE, EMMA], voted_by_me: false },
        ],
        match_proposals:
            status === 'comparing_clues'
                ? [
                      {
                          id: 'mp1',
                          attacking_clue_id: 'ac3',
                          defending_clue_id: 'dc2',
                          proposer_id: BOB,
                          is_accepted: null,
                          accepts_count: 2,
                          rejects_count: 1,
                          my_vote: null,
                      },
                  ]
                : [],
        guesses:
            status === 'guessing'
                ? [
                      {
                          id: 'ig1',
                          attempt_number: 1,
                          author_id: DIANE,
                          text: 'parasol',
                          status: 'validating',
                          votes_count: 1,
                          voted_by_me: false,
                          accepts_count: 2,
                          rejects_count: 0,
                          my_validation: null,
                      },
                  ]
                : status === 'round_summary'
                  ? [
                        {
                            id: 'ig1',
                            attempt_number: 1,
                            author_id: DIANE,
                            text: 'parasol',
                            status: 'accepted',
                            votes_count: 1,
                            voted_by_me: false,
                            accepts_count: 5,
                            rejects_count: 0,
                            my_validation: true,
                        },
                    ]
                  : [],
        has_word_tie: false,
        has_clue_tie: false,
        has_match_tie: false,
        has_guess_tie: false,
    };
});

// --- Mimic mocks ---
const MIMIC_GRID = [
    'Phare', 'Parasol', 'Boussole', 'Crabe',
    'Mouette', 'Coquillage', 'Vague', 'Dune',
    'Bouée', 'Voile', 'Île', 'Corail',
    'Ancre', 'Falaise', 'Écume', 'Port',
].map((name) => ({ name, word_group_name: 'Mer' }));

const mimicMyRole = computed<'mimic' | 'insider' | null>(() => {
    if (isWatch.value) {
        return null;
    }
    const mode = String(route.params.mode ?? '');
    if (mode === 'mimic') {
        return 'mimic';
    }
    if (mode === 'insider') {
        return 'insider';
    }
    return mimicVariant.value === 'guess' ? 'mimic' : 'insider';
});

const mimicRound = computed<GameMimicRound>(() => {
    const status =
        mimicVariant.value === 'vote'
            ? 'voting'
            : mimicVariant.value === 'guess'
              ? 'guessing'
              : mimicVariant.value === 'reveal'
                ? 'revealing'
                : 'giving_clues';

    const canSeeSecret = status === 'revealing' || mimicMyRole.value === 'insider';

    return {
        id: 'dev-mim-1',
        number: 1,
        status,
        grid_words: MIMIC_GRID,
        secret_word_index: canSeeSecret ? 0 : null,
        secret_word: canSeeSecret ? 'Phare' : null,
        mimic_id: status === 'revealing' ? BOB : mimicMyRole.value === 'mimic' ? ME : null,
        mimic_guess_index: status === 'revealing' ? 9 : null,
        player_ids: [ME, ALICE, BOB, CLAIRE],
        total_laps: 1,
        current_lap: 1,
        current_turn_index: 2,
        current_speaker_id: status === 'giving_clues' ? ME : null,
        outcome: status === 'revealing' ? 'insiders_won' : null,
        phase_started_at: new Date(Date.now() - 10_000).toISOString(),
        phase_ends_at: status === 'revealing' ? null : new Date(Date.now() + 45_000).toISOString(),
        clues: [
            { id: 'mc1', lap: 1, turn_index: 0, author_id: ALICE, text: 'nuit' },
            { id: 'mc2', lap: 1, turn_index: 1, author_id: BOB, text: 'sable' },
            ...(status !== 'giving_clues'
                ? [
                      { id: 'mc3', lap: 1, turn_index: 2, author_id: ME, text: 'rayon' },
                      { id: 'mc4', lap: 1, turn_index: 3, author_id: CLAIRE, text: 'bretagne' },
                  ]
                : []),
        ],
        votes_count: status === 'voting' ? 2 : status === 'revealing' ? 4 : 0,
        voted_user_ids: status === 'voting' ? [ALICE, CLAIRE] : status === 'revealing' ? [ME, ALICE, BOB, CLAIRE] : [],
        votes:
            status === 'revealing'
                ? [
                      { voter_id: ME, accused_id: BOB },
                      { voter_id: ALICE, accused_id: BOB },
                      { voter_id: BOB, accused_id: CLAIRE },
                      { voter_id: CLAIRE, accused_id: BOB },
                  ]
                : [],
    };
});

// --- Spy Grid mocks ---
const SPYGRID_CARDS_RAW: Array<{ word: string; kind: 'a' | 'b' | 'neutral' | 'assassin'; revealed: boolean; revealed_by_team: GameTeam | null }> = [
    { word: 'Océan', kind: 'a', revealed: true, revealed_by_team: 'a' },
    { word: 'Vague', kind: 'a', revealed: false, revealed_by_team: null },
    { word: 'Boussole', kind: 'b', revealed: true, revealed_by_team: 'b' },
    { word: 'Étoile', kind: 'neutral', revealed: false, revealed_by_team: null },
    { word: 'Phare', kind: 'a', revealed: false, revealed_by_team: null },
    { word: 'Corail', kind: 'a', revealed: false, revealed_by_team: null },
    { word: 'Volcan', kind: 'assassin', revealed: false, revealed_by_team: null },
    { word: 'Sable', kind: 'neutral', revealed: true, revealed_by_team: 'a' },
    { word: 'Île', kind: 'b', revealed: false, revealed_by_team: null },
    { word: 'Port', kind: 'b', revealed: false, revealed_by_team: null },
    { word: 'Ancre', kind: 'a', revealed: false, revealed_by_team: null },
    { word: 'Mouette', kind: 'neutral', revealed: false, revealed_by_team: null },
    { word: 'Glacier', kind: 'b', revealed: false, revealed_by_team: null },
    { word: 'Désert', kind: 'neutral', revealed: false, revealed_by_team: null },
    { word: 'Tempête', kind: 'b', revealed: false, revealed_by_team: null },
    { word: 'Falaise', kind: 'a', revealed: false, revealed_by_team: null },
    { word: 'Brume', kind: 'neutral', revealed: false, revealed_by_team: null },
    { word: 'Récif', kind: 'a', revealed: false, revealed_by_team: null },
    { word: 'Tigre', kind: 'b', revealed: false, revealed_by_team: null },
    { word: 'Coffre', kind: 'a', revealed: false, revealed_by_team: null },
    { word: 'Carte', kind: 'neutral', revealed: false, revealed_by_team: null },
    { word: 'Torche', kind: 'b', revealed: false, revealed_by_team: null },
    { word: 'Clé', kind: 'b', revealed: false, revealed_by_team: null },
    { word: 'Plume', kind: 'neutral', revealed: false, revealed_by_team: null },
    { word: 'Lagune', kind: 'a', revealed: true, revealed_by_team: 'a' },
];

const spygridMyRole = computed<'spymaster' | 'operative' | null>(() => {
    if (isWatch.value) {
        return null;
    }
    const mode = String(route.params.mode ?? '');
    if (mode === 'spymaster') {
        return 'spymaster';
    }
    if (mode === 'operative') {
        return 'operative';
    }
    return spygridVariant.value === 'clue' ? 'spymaster' : 'operative';
});

const spygridMyTeam = computed<GameTeam | null>(() => (spygridMyRole.value ? 'a' : null));

const spygridRound = computed<GameSpygridRound>(() => {
    const status =
        spygridVariant.value === 'guessing'
            ? 'guessing'
            : spygridVariant.value === 'reveal'
              ? 'revealing'
              : 'giving_clue';

    const canSeeKey = status === 'revealing' || spygridMyRole.value === 'spymaster';

    const cards: GameSpygridCard[] = SPYGRID_CARDS_RAW.map((card, index) => ({
        index,
        word: card.word,
        kind: card.revealed || canSeeKey ? card.kind : null,
        revealed: card.revealed,
        revealed_by_team: card.revealed_by_team,
    }));

    return {
        id: 'dev-spy-1',
        number: 1,
        status,
        starting_team: 'a',
        current_team: 'a',
        team_a_spymaster_id: ME,
        team_b_spymaster_id: BOB,
        cards,
        current_clue_word: status === 'guessing' ? 'OCÉAN' : null,
        current_clue_count: status === 'guessing' ? 3 : null,
        guesses_remaining: status === 'guessing' ? 3 : null,
        guesses_made_this_turn: status === 'guessing' ? 1 : 0,
        clue_history: [
            { team: 'a', word: 'LAGON', count: 2, spymaster_id: ME },
            { team: 'b', word: 'VOYAGE', count: 2, spymaster_id: BOB },
            ...(status === 'guessing' ? [{ team: 'a' as const, word: 'OCÉAN', count: 3, spymaster_id: ME }] : []),
        ],
        winner_team: status === 'revealing' ? 'a' : null,
        outcome: status === 'revealing' ? 'team_a_found_all' : null,
        phase_started_at: new Date(Date.now() - 12_000).toISOString(),
        phase_ends_at: status === 'revealing' ? null : new Date(Date.now() + 95_000).toISOString(),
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
    { userId: 'dev-spec-1', userName: 'Lucas', text: 'Joli coup !', isSpectator: true },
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
            <template v-if="!isSectionIndex">
                <section class="space-y-2">
                    <h2 class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Lobby</h2>
                    <div class="grid gap-2 sm:grid-cols-3">
                        <RouterLink
                            v-for="link in INDEX_SECTIONS[0]!.rows[0]"
                            :key="`${link.screen}-${link.variant ?? ''}`"
                            :to="{
                                name: 'dev.screens',
                                params: link.variant ? { screen: link.screen, variant: link.variant } : { screen: link.screen },
                            }"
                            class="flex flex-col gap-0.5 rounded-xl border border-zinc-200 bg-white px-4 py-3 text-sm font-medium transition-colors hover:border-brand-300 hover:bg-brand-50 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-brand-700 dark:hover:bg-brand-950/40"
                        >
                            <span>{{ link.label }}</span>
                            <span class="font-mono text-xs font-normal text-zinc-400">/dev/{{ link.screen }}{{ link.variant ? `/${link.variant}` : '' }}</span>
                        </RouterLink>
                    </div>
                </section>
                <section class="space-y-2">
                    <h2 class="text-sm font-medium text-zinc-500 dark:text-zinc-400">Game modes</h2>
                    <div class="grid gap-2 sm:grid-cols-3">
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
                </section>
            </template>
            <section v-for="section in visibleSections" v-else :key="section.key" class="space-y-2">
                <div class="space-y-2">
                    <div
                        v-for="(row, rowIndex) in section.rows"
                        :key="rowIndex"
                        class="grid gap-2 sm:grid-cols-4"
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
            :connected-count="6"
            :min-players="isTeamsLobby ? 4 : 2"
            has-connected-drawer
            lobby-waits-for="countdown"
            :seconds-left="95"
            :send="fakeSend"
            @choose-team="setMyTeam"
            @randomize-teams="randomizeTeams"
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
            :connected-count="6"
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
            v-else-if="screen === 'impostor'"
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
            :connected-count="6"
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

        <GameRoomIntercept
            v-else-if="screen === 'intercept'"
            :round="interceptRound"
            :settings="{ mode: 'intercept', ...baseSettings }"
            :team-a-score="2"
            :team-b-score="1"
            :total-rounds="3"
            :my-id="isWatch ? '' : ME"
            :my-role="interceptMyRole"
            :my-team="interceptMyTeam"
            :my-chat-scope="interceptMyChatScope"
            :messages="interceptMessages"
            :lines="lines"
            :participants="participants"
            :is-organizer="!isWatch"
            :is-paused="interceptVariant === 'paused'"
            :seconds-left="75"
            :watching="isWatch"
            :read-only="isWatch"
            :send-global="fakeSend"
            :send-team-message="fakeSendInterceptMessage"
            :vote-word="noop"
            :add-clue="noop"
            :delete-clue="noop"
            :toggle-clue-vote="noop"
            :reorder-clues="noop"
            :toggle-ready="noop"
            :propose-match="noop"
            :vote-match="noop"
            :submit-guess="noop"
            :vote-guess="noop"
            :validate-guess="noop"
            :next-round="noop"
            @leave="requestLeave"
        />

        <GameRoomMimic
            v-else-if="screen === 'mimic'"
            :round="mimicRound"
            :my-role="mimicMyRole"
            :my-vote="mimicVariant === 'vote' ? BOB : null"
            :my-id="isWatch ? '' : ME"
            :my-votes="[]"
            :participants="participants.slice(0, 4)"
            :lines="lines"
            :is-organizer="!isWatch"
            :is-paused="mimicVariant === 'paused'"
            :seconds-left="45"
            :watching="isWatch"
            :read-only="isWatch"
            :send="fakeSend"
            :submit-clue="noop"
            :vote="noop"
            :submit-guess="noop"
            :next-round="noop"
            @leave="requestLeave"
        />

        <GameRoomSpygrid
            v-else
            :round="spygridRound"
            :team-a-score="1"
            :team-b-score="0"
            :team-a-remaining="7"
            :team-b-remaining="7"
            :my-id="isWatch ? '' : ME"
            :my-role="spygridMyRole"
            :my-team="spygridMyTeam"
            :participants="participants"
            :lines="lines"
            :is-organizer="!isWatch"
            :is-paused="spygridVariant === 'paused'"
            :seconds-left="95"
            :watching="isWatch"
            :read-only="isWatch"
            :send="fakeSend"
            :submit-clue="noop"
            :guess-card="noop"
            :end-turn="noop"
            :next-round="noop"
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
