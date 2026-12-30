<script setup lang="ts">
import { computed, watch } from 'vue';
import AppIcon from '@/components/AppIcon.vue';
import GameModeIcon from '@/components/GameModeIcon.vue';
import {
    MODE_MIN_PLAYERS,
    MIMIC_CLUE_SECONDS,
    MIMIC_GRID_SIZES,
    MIMIC_GUESSING_SECONDS,
    MIMIC_LAPS,
    MIMIC_VOTING_SECONDS,
    SPYGRID_CLUE_SECONDS,
    SPYGRID_GRID_SIZES,
    SPYGRID_GUESSING_SECONDS,
    IMPOSTOR_GUESSING_SECONDS,
    IMPOSTOR_GUESS_VOTE_SECONDS,
    IMPOSTOR_LAPS,
    IMPOSTOR_TURN_SECONDS,
    IMPOSTOR_VOTING_SECONDS,
    INTERCEPT_CHOOSING_SECONDS,
    INTERCEPT_CLUES_COUNTS,
    INTERCEPT_COMPARING_SECONDS,
    INTERCEPT_GUESSERS_PER_TEAM,
    INTERCEPT_GUESSING_SECONDS,
    INTERCEPT_MAX_GUESSES,
    INTERCEPT_ROUNDS,
    INTERCEPT_WRITING_SECONDS,
    ROOM_CHAIN_STEPS_OPTIONS,
    ROOM_CHOOSING_SECONDS,
    ROOM_DESCRIPTION_SECONDS,
    ROOM_MAX_REVEALED_LETTERS,
    ROOM_MAX_WORD_CHOICES,
    ROOM_MIN_WORD_CHOICES,
    ROOM_TURN_SECONDS,
    type GamePlaceSettings,
} from '@/lib/games';
import { intlLocale } from '@/lib/i18n';
import { SCORE_THRESHOLD_MAX } from '@/lib/words';

/**
 * The rules of a game, changed until it starts or its room opens: mode selector, mode settings,
 * and words played (low-score cutoff and duplicate removal).
 */
withDefaults(
    defineProps<{
        errors: Partial<Record<string, string>>;
        /** Locks the game mode selector once the game has been created. */
        isModeLocked?: boolean;
        /** Renders all rules together (default) or only the mode selector / mode settings for the creation wizard. */
        section?: 'all' | 'mode' | 'settings';
    }>(),
    { isModeLocked: false, section: 'all' },
);

const settings = defineModel<GamePlaceSettings>({ required: true });

const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));
/** The threshold with a true minus sign, as `Intl` writes a hyphen in some languages. */
const threshold = computed(() => numberFormat.value.format(settings.value.score_threshold).replace('-', '\u2212'));

const isTelephone = computed(() => settings.value.mode === 'telephone');
const isImpostor = computed(() => settings.value.mode === 'impostor');
const isIntercept = computed(() => settings.value.mode === 'intercept');
const isMimic = computed(() => settings.value.mode === 'mimic');
const isSpygrid = computed(() => settings.value.mode === 'spygrid');

watch(
    () => settings.value.mode,
    (mode) => {
        if (mode === 'impostor' && (settings.value.turn_seconds < 10 || settings.value.turn_seconds > 45)) {
            settings.value.turn_seconds = 20;
        } else if (mode !== 'impostor' && settings.value.turn_seconds < 30) {
            settings.value.turn_seconds = 80;
        }
    },
);
/** Preserves a legacy 1-word setting on existing games while defaulting new or updated rooms to 2–5 words. */
const hadSingleWordChoice = settings.value.word_choices === 1;
const wordChoices = computed(() => {
    const min = hadSingleWordChoice || settings.value.word_choices === 1 ? 1 : ROOM_MIN_WORD_CHOICES;

    return Array.from({ length: ROOM_MAX_WORD_CHOICES - min + 1 }, (_, index) => min + index);
});
const revealedLetters = Array.from({ length: ROOM_MAX_REVEALED_LETTERS + 1 }, (_, index) => index);

/** Quiet card surface without `shadow-xs` so `.style-colorful` does not add heavy nested sticker outlines. */
const groupCardClass =
    'divide-y divide-zinc-200/80 overflow-hidden rounded-xl border border-zinc-200 bg-zinc-50/60 dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-950/40';
const checkboxClass = 'size-4 shrink-0 pointer-coarse:size-5 rounded border-zinc-300 dark:border-zinc-700';
const checkboxRowClass =
    'flex cursor-pointer items-start gap-3 p-4 transition-colors duration-150 hover:bg-zinc-100/60 dark:hover:bg-zinc-800/40 has-disabled:cursor-default has-disabled:hover:bg-transparent dark:has-disabled:hover:bg-transparent';
const chipClass =
    'inline-flex min-h-9 cursor-pointer items-center justify-center rounded-lg border border-zinc-200 bg-white px-3 py-1 text-sm font-medium tabular-nums text-zinc-700 transition-[color,background-color,border-color,transform] duration-150 hover:border-zinc-300 hover:bg-zinc-100/70 active:scale-[0.98] dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:border-zinc-600 dark:hover:bg-zinc-800 has-checked:border-brand-600 has-checked:bg-brand-50 has-checked:text-brand-800 dark:has-checked:border-brand-400 dark:has-checked:bg-brand-950/70 dark:has-checked:text-brand-200 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand-600 dark:has-focus-visible:outline-brand-400 has-disabled:pointer-events-none';
const stepButtonClass =
    'inline-flex size-9 items-center justify-center text-zinc-600 transition-colors duration-150 hover:bg-zinc-100 active:scale-[0.97] disabled:cursor-default disabled:opacity-40 disabled:hover:bg-transparent dark:text-zinc-300 dark:hover:bg-zinc-800 dark:disabled:hover:bg-transparent focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400';
const errorClass = 'mt-2 text-sm text-red-600 dark:text-red-400';
</script>

<template>
    <fieldset>
        <legend class="sr-only">{{ $t('games.form.sections.rules') }}</legend>
        <p v-if="section === 'all'" class="text-sm text-zinc-500 dark:text-zinc-400">{{ $t('games.form.room.help') }}</p>

        <div :class="[section === 'all' ? 'mt-4' : '', 'space-y-5 text-sm']">
                <!-- Game mode selector. -->
                <div v-if="section !== 'settings'" class="space-y-2">
                    <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.groups.mode') }}</h3>
                    <div :class="groupCardClass" class="p-4">
                        <fieldset :disabled="isModeLocked" :class="{ 'opacity-60': isModeLocked }">
                            <legend class="sr-only">{{ $t('games.form.room.groups.mode') }}</legend>
                            <div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">
                                <label
                                    v-for="modeOption in (['guessing', 'telephone', 'impostor', 'intercept', 'mimic', 'spygrid'] as const)"
                                    :key="modeOption"
                                    class="flex cursor-pointer items-start gap-3 rounded-lg border border-zinc-200 bg-white p-3 transition-colors hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-600 has-checked:border-brand-600 has-checked:bg-brand-50 dark:has-checked:border-brand-400 dark:has-checked:bg-brand-950/50 has-focus-visible:outline-2 has-focus-visible:outline-offset-2 has-focus-visible:outline-brand-600 dark:has-focus-visible:outline-brand-400 has-disabled:cursor-default has-disabled:hover:border-zinc-200 dark:has-disabled:hover:border-zinc-700"
                                >
                                    <input v-model="settings.mode" type="radio" name="game-mode" :value="modeOption" class="sr-only" />
                                    <GameModeIcon :mode="modeOption" class="size-10 shrink-0" />
                                    <span class="min-w-0">
                                        <span class="block font-medium text-zinc-900 dark:text-zinc-100">{{ $t(`games.form.room.modes.${modeOption}.label`) }}</span>
                                        <span class="mt-0.5 block text-xs text-zinc-500 dark:text-zinc-400">{{ $t(`games.form.room.modes.${modeOption}.description`) }}</span>
                                        <span class="mt-1.5 inline-block text-xs font-medium text-zinc-600 dark:text-zinc-300 tabular-nums">
                                            {{ $t('games.form.room.minPlayers', { n: MODE_MIN_PLAYERS[modeOption] }) }}
                                        </span>
                                    </span>
                                </label>
                            </div>
                        </fieldset>
                        <p v-if="errors.mode" :class="errorClass">{{ errors.mode }}</p>
                    </div>
                </div>

                <template v-if="section !== 'mode'">
                <template v-if="isTelephone">
                    <!-- Telephone mode settings. -->
                    <div class="space-y-2">
                        <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.groups.telephone') }}</h3>
                        <div :class="groupCardClass">
                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.drawSeconds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.turn_seconds ? true : undefined">
                                        <label v-for="seconds in ROOM_TURN_SECONDS" :key="seconds" :class="chipClass">
                                            <input v-model.number="settings.turn_seconds" type="radio" name="game-draw-seconds" :value="seconds" class="sr-only" />
                                            {{ $t('games.form.room.seconds', { n: seconds }) }}
                                        </label>
                                    </div>
                                </fieldset>
                                <p v-if="errors.turn_seconds" :class="errorClass">{{ errors.turn_seconds }}</p>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.descriptionSeconds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.description_seconds ? true : undefined">
                                        <label v-for="seconds in ROOM_DESCRIPTION_SECONDS" :key="seconds" :class="chipClass">
                                            <input v-model.number="settings.description_seconds" type="radio" name="game-description-seconds" :value="seconds" class="sr-only" />
                                            {{ $t('games.form.room.seconds', { n: seconds }) }}
                                        </label>
                                    </div>
                                </fieldset>
                                <p v-if="errors.description_seconds" :class="errorClass">{{ errors.description_seconds }}</p>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.maxChainSteps') }}</legend>
                                    <p class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">{{ $t('games.form.room.maxChainStepsHint') }}</p>
                                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $t('games.form.room.maxChainStepsExample') }}</p>
                                    <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.max_chain_steps ? true : undefined">
                                        <label v-for="option in ROOM_CHAIN_STEPS_OPTIONS" :key="option ?? 'all'" :class="chipClass">
                                            <input v-model="settings.max_chain_steps" type="radio" name="game-max-chain-steps" :value="option" class="sr-only" />
                                            {{ option === null ? $t('games.form.room.maxChainStepsAll') : $t('games.form.room.steps', { n: option }) }}
                                        </label>
                                    </div>
                                </fieldset>
                                <p v-if="errors.max_chain_steps" :class="errorClass">{{ errors.max_chain_steps }}</p>
                            </div>

                            <label :class="checkboxRowClass">
                                <input v-model="settings.shows_word_group" type="checkbox" :class="[checkboxClass, 'mt-0.5']" />
                                <span>
                                    <span class="block font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.showsWordGroup') }}</span>
                                    <span class="mt-1 block text-zinc-500 dark:text-zinc-400">{{ $t('games.form.room.showsWordGroupHint') }}</span>
                                </span>
                            </label>
                        </div>
                    </div>
                </template>

                <template v-else-if="isImpostor">
                    <!-- Impostor mode settings. -->
                    <div class="space-y-2">
                        <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.groups.impostor') }}</h3>
                        <div :class="groupCardClass">
                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.impostorTurnSeconds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.turn_seconds ? true : undefined">
                                        <label v-for="seconds in IMPOSTOR_TURN_SECONDS" :key="seconds" :class="chipClass">
                                            <input v-model.number="settings.turn_seconds" type="radio" name="game-impostor-turn-seconds" :value="seconds" class="sr-only" />
                                            {{ $t('games.form.room.seconds', { n: seconds }) }}
                                        </label>
                                    </div>
                                </fieldset>
                                <p v-if="errors.turn_seconds" :class="errorClass">{{ errors.turn_seconds }}</p>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.impostorLaps') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.impostor_laps ? true : undefined">
                                        <label v-for="laps in IMPOSTOR_LAPS" :key="laps" :class="chipClass">
                                            <input v-model.number="settings.impostor_laps" type="radio" name="game-impostor-laps" :value="laps" class="sr-only" />
                                            {{ $t('games.form.room.laps', laps) }}
                                        </label>
                                    </div>
                                </fieldset>
                                <p v-if="errors.impostor_laps" :class="errorClass">{{ errors.impostor_laps }}</p>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.votingSeconds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.voting_seconds ? true : undefined">
                                        <label v-for="seconds in IMPOSTOR_VOTING_SECONDS" :key="seconds" :class="chipClass">
                                            <input v-model.number="settings.voting_seconds" type="radio" name="game-voting-seconds" :value="seconds" class="sr-only" />
                                            {{ $t('games.form.room.seconds', { n: seconds }) }}
                                        </label>
                                    </div>
                                </fieldset>
                                <p v-if="errors.voting_seconds" :class="errorClass">{{ errors.voting_seconds }}</p>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.guessingSeconds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.guessing_seconds ? true : undefined">
                                        <label v-for="seconds in IMPOSTOR_GUESSING_SECONDS" :key="seconds" :class="chipClass">
                                            <input v-model.number="settings.guessing_seconds" type="radio" name="game-guessing-seconds" :value="seconds" class="sr-only" />
                                            {{ $t('games.form.room.seconds', { n: seconds }) }}
                                        </label>
                                    </div>
                                </fieldset>
                                <p v-if="errors.guessing_seconds" :class="errorClass">{{ errors.guessing_seconds }}</p>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.guessVoteSeconds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.guess_vote_seconds ? true : undefined">
                                        <label v-for="seconds in IMPOSTOR_GUESS_VOTE_SECONDS" :key="seconds" :class="chipClass">
                                            <input v-model.number="settings.guess_vote_seconds" type="radio" name="game-guess-vote-seconds" :value="seconds" class="sr-only" />
                                            {{ $t('games.form.room.seconds', { n: seconds }) }}
                                        </label>
                                    </div>
                                </fieldset>
                                <p v-if="errors.guess_vote_seconds" :class="errorClass">{{ errors.guess_vote_seconds }}</p>
                            </div>

                            <label :class="checkboxRowClass">
                                <input v-model="settings.shows_word_group" type="checkbox" :class="[checkboxClass, 'mt-0.5']" />
                                <span>
                                    <span class="block font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.showsWordGroupImpostor') }}</span>
                                    <span class="mt-1 block text-zinc-500 dark:text-zinc-400">{{ $t('games.form.room.showsWordGroupImpostorHint') }}</span>
                                </span>
                            </label>
                        </div>
                    </div>
                </template>

                <template v-else-if="isIntercept">
                    <!-- Intercept mode settings. -->
                    <div class="space-y-2">
                        <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.groups.intercept') }}</h3>
                        <div :class="groupCardClass">
                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.interceptRounds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.intercept_rounds ? true : undefined">
                                        <label v-for="n in INTERCEPT_ROUNDS" :key="n" :class="chipClass">
                                            <input v-model.number="settings.intercept_rounds" type="radio" name="game-intercept-rounds" :value="n" class="sr-only" />
                                            {{ $t('games.form.room.turns', n) }}
                                        </label>
                                    </div>
                                </fieldset>
                                <p v-if="errors.intercept_rounds" :class="errorClass">{{ errors.intercept_rounds }}</p>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.interceptCluesCount') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.intercept_clues_count ? true : undefined">
                                        <label v-for="n in INTERCEPT_CLUES_COUNTS" :key="n" :class="chipClass">
                                            <input v-model.number="settings.intercept_clues_count" type="radio" name="game-intercept-clues" :value="n" class="sr-only" />
                                            {{ $t('games.form.room.clues', { n }) }}
                                        </label>
                                    </div>
                                </fieldset>
                                <p v-if="errors.intercept_clues_count" :class="errorClass">{{ errors.intercept_clues_count }}</p>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.interceptMaxGuesses') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.intercept_max_guesses ? true : undefined">
                                        <label v-for="n in INTERCEPT_MAX_GUESSES" :key="n" :class="chipClass">
                                            <input v-model.number="settings.intercept_max_guesses" type="radio" name="game-intercept-guesses" :value="n" class="sr-only" />
                                            {{ $t('games.form.room.guesses', n) }}
                                        </label>
                                    </div>
                                </fieldset>
                                <p v-if="errors.intercept_max_guesses" :class="errorClass">{{ errors.intercept_max_guesses }}</p>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.interceptRevealMode') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.intercept_clue_reveal_mode ? true : undefined">
                                        <label :class="chipClass">
                                            <input v-model="settings.intercept_clue_reveal_mode" type="radio" name="game-intercept-reveal-mode" value="one_by_one" class="sr-only" />
                                            {{ $t('games.form.room.interceptRevealOneByOne') }}
                                        </label>
                                        <label :class="chipClass">
                                            <input v-model="settings.intercept_clue_reveal_mode" type="radio" name="game-intercept-reveal-mode" value="all" class="sr-only" />
                                            {{ $t('games.form.room.interceptRevealAll') }}
                                        </label>
                                    </div>
                                </fieldset>
                                <p v-if="errors.intercept_clue_reveal_mode" :class="errorClass">{{ errors.intercept_clue_reveal_mode }}</p>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.interceptGuessersPerTeam') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.intercept_guessers_per_team ? true : undefined">
                                        <label v-for="n in INTERCEPT_GUESSERS_PER_TEAM" :key="n" :class="chipClass">
                                            <input v-model.number="settings.intercept_guessers_per_team" type="radio" name="game-intercept-guessers" :value="n" class="sr-only" />
                                            {{ $t('games.form.room.guessers', n) }}
                                        </label>
                                    </div>
                                </fieldset>
                                <p v-if="errors.intercept_guessers_per_team" :class="errorClass">{{ errors.intercept_guessers_per_team }}</p>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.interceptChoosingSeconds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <label v-for="seconds in INTERCEPT_CHOOSING_SECONDS" :key="seconds ?? 'none'" :class="chipClass">
                                            <input v-model="settings.intercept_choosing_seconds" type="radio" name="game-intercept-choosing-seconds" :value="seconds" class="sr-only" />
                                            {{ seconds === null ? $t('games.form.room.unlimited') : $t('games.form.room.seconds', { n: seconds }) }}
                                        </label>
                                    </div>
                                </fieldset>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.interceptWritingSeconds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <label v-for="seconds in INTERCEPT_WRITING_SECONDS" :key="seconds ?? 'none'" :class="chipClass">
                                            <input v-model="settings.intercept_writing_seconds" type="radio" name="game-intercept-writing-seconds" :value="seconds" class="sr-only" />
                                            {{ seconds === null ? $t('games.form.room.unlimited') : $t('games.form.room.seconds', { n: seconds }) }}
                                        </label>
                                    </div>
                                </fieldset>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.interceptComparingSeconds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <label v-for="seconds in INTERCEPT_COMPARING_SECONDS" :key="seconds ?? 'none'" :class="chipClass">
                                            <input v-model="settings.intercept_comparing_seconds" type="radio" name="game-intercept-comparing-seconds" :value="seconds" class="sr-only" />
                                            {{ seconds === null ? $t('games.form.room.unlimited') : $t('games.form.room.seconds', { n: seconds }) }}
                                        </label>
                                    </div>
                                </fieldset>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.interceptGuessingSeconds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <label v-for="seconds in INTERCEPT_GUESSING_SECONDS" :key="seconds ?? 'none'" :class="chipClass">
                                            <input v-model="settings.intercept_guessing_seconds" type="radio" name="game-intercept-guessing-seconds" :value="seconds" class="sr-only" />
                                            {{ seconds === null ? $t('games.form.room.unlimited') : $t('games.form.room.seconds', { n: seconds }) }}
                                        </label>
                                    </div>
                                </fieldset>
                            </div>

                            <label :class="checkboxRowClass">
                                <input v-model="settings.shows_word_group" type="checkbox" :class="[checkboxClass, 'mt-0.5']" />
                                <span>
                                    <span class="block font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.showsWordGroupIntercept') }}</span>
                                    <span class="mt-1 block text-zinc-500 dark:text-zinc-400">{{ $t('games.form.room.showsWordGroupInterceptHint') }}</span>
                                </span>
                            </label>
                        </div>
                    </div>
                </template>

                <template v-else-if="isMimic">
                    <!-- Mimic mode settings. -->
                    <div class="space-y-2">
                        <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.groups.mimic') }}</h3>
                        <div :class="groupCardClass">
                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.mimicGridSize') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <label v-for="size in MIMIC_GRID_SIZES" :key="size" :class="chipClass">
                                            <input v-model.number="settings.mimic_grid_size" type="radio" name="game-mimic-grid-size" :value="size" class="sr-only" />
                                            {{ $t('games.form.room.mimicWords', { n: size }) }}
                                        </label>
                                    </div>
                                </fieldset>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.mimicClueLaps') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <label v-for="lap in MIMIC_LAPS" :key="lap" :class="chipClass">
                                            <input v-model.number="settings.mimic_clue_laps" type="radio" name="game-mimic-laps" :value="lap" class="sr-only" />
                                            {{ $t('games.form.room.mimicLaps', lap) }}
                                        </label>
                                    </div>
                                </fieldset>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.mimicClueSeconds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <label v-for="seconds in MIMIC_CLUE_SECONDS" :key="seconds ?? 'none'" :class="chipClass">
                                            <input v-model="settings.mimic_clue_seconds" type="radio" name="game-mimic-clue-seconds" :value="seconds" class="sr-only" />
                                            {{ seconds === null ? $t('games.form.room.unlimited') : $t('games.form.room.seconds', { n: seconds }) }}
                                        </label>
                                    </div>
                                </fieldset>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.mimicVotingSeconds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <label v-for="seconds in MIMIC_VOTING_SECONDS" :key="seconds ?? 'none'" :class="chipClass">
                                            <input v-model="settings.mimic_voting_seconds" type="radio" name="game-mimic-voting-seconds" :value="seconds" class="sr-only" />
                                            {{ seconds === null ? $t('games.form.room.unlimited') : $t('games.form.room.seconds', { n: seconds }) }}
                                        </label>
                                    </div>
                                </fieldset>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.mimicGuessingSeconds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <label v-for="seconds in MIMIC_GUESSING_SECONDS" :key="seconds ?? 'none'" :class="chipClass">
                                            <input v-model="settings.mimic_guessing_seconds" type="radio" name="game-mimic-guessing-seconds" :value="seconds" class="sr-only" />
                                            {{ seconds === null ? $t('games.form.room.unlimited') : $t('games.form.room.seconds', { n: seconds }) }}
                                        </label>
                                    </div>
                                </fieldset>
                            </div>

                            <label :class="checkboxRowClass">
                                <input v-model="settings.shows_word_group" type="checkbox" :class="[checkboxClass, 'mt-0.5']" />
                                <span>
                                    <span class="block font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.showsWordGroup') }}</span>
                                </span>
                            </label>
                        </div>
                    </div>
                </template>

                <template v-else-if="isSpygrid">
                    <!-- Spygrid mode settings. -->
                    <div class="space-y-2">
                        <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.groups.spygrid') }}</h3>
                        <div :class="groupCardClass">
                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.spygridGridSize') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <label v-for="size in SPYGRID_GRID_SIZES" :key="size" :class="chipClass">
                                            <input v-model.number="settings.spygrid_grid_size" type="radio" name="game-spygrid-grid-size" :value="size" class="sr-only" />
                                            {{ $t('games.form.room.spygridCards', { n: size }) }}
                                        </label>
                                    </div>
                                </fieldset>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.spygridClueSeconds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <label v-for="seconds in SPYGRID_CLUE_SECONDS" :key="seconds ?? 'none'" :class="chipClass">
                                            <input v-model="settings.spygrid_clue_seconds" type="radio" name="game-spygrid-clue-seconds" :value="seconds" class="sr-only" />
                                            {{ seconds === null ? $t('games.form.room.unlimited') : $t('games.form.room.seconds', { n: seconds }) }}
                                        </label>
                                    </div>
                                </fieldset>
                            </div>

                            <div class="p-4">
                                <fieldset>
                                    <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.spygridGuessingSeconds') }}</legend>
                                    <div class="mt-2 flex flex-wrap gap-2">
                                        <label v-for="seconds in SPYGRID_GUESSING_SECONDS" :key="seconds ?? 'none'" :class="chipClass">
                                            <input v-model="settings.spygrid_guessing_seconds" type="radio" name="game-spygrid-guessing-seconds" :value="seconds" class="sr-only" />
                                            {{ seconds === null ? $t('games.form.room.unlimited') : $t('games.form.room.seconds', { n: seconds }) }}
                                        </label>
                                    </div>
                                </fieldset>
                            </div>
                        </div>
                    </div>
                </template>

                <template v-else>
                <!-- Group 1: Turn and word choice. -->
                <div class="space-y-2">
                    <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.groups.turn') }}</h3>
                    <div :class="groupCardClass">
                        <div class="p-4">
                            <fieldset>
                                <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.turnSeconds') }}</legend>
                                <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.turn_seconds ? true : undefined">
                                    <label v-for="seconds in ROOM_TURN_SECONDS" :key="seconds" :class="chipClass">
                                        <input v-model.number="settings.turn_seconds" type="radio" name="game-turn-seconds" :value="seconds" class="sr-only" />
                                        {{ $t('games.form.room.seconds', { n: seconds }) }}
                                    </label>
                                </div>
                            </fieldset>
                            <p v-if="errors.turn_seconds" :class="errorClass">{{ errors.turn_seconds }}</p>
                        </div>

                        <div>
                            <label :class="checkboxRowClass">
                                <input v-model="settings.random_word" type="checkbox" :class="[checkboxClass, 'mt-0.5']" />
                                <span>
                                    <span class="block font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.randomWord') }}</span>
                                    <span class="mt-1 block text-zinc-500 dark:text-zinc-400">{{ $t('games.form.room.randomWordHint') }}</span>
                                </span>
                            </label>

                            <fieldset
                                :disabled="settings.random_word"
                                class="space-y-4 border-t border-zinc-200/70 bg-white/60 p-4 transition-opacity duration-150 dark:border-zinc-800/80 dark:bg-zinc-900/40"
                                :class="{ 'opacity-45': settings.random_word }"
                            >
                                <div>
                                    <fieldset>
                                        <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.wordChoices') }}</legend>
                                        <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.word_choices ? true : undefined">
                                            <label v-for="count in wordChoices" :key="count" :class="chipClass">
                                                <input v-model.number="settings.word_choices" type="radio" name="game-word-choices" :value="count" class="sr-only" />
                                                {{ $t('games.form.room.words', count) }}
                                            </label>
                                        </div>
                                    </fieldset>
                                    <p v-if="errors.word_choices" :class="errorClass">{{ errors.word_choices }}</p>
                                </div>

                                <div>
                                    <fieldset>
                                        <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.choosingSeconds') }}</legend>
                                        <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.choosing_seconds ? true : undefined">
                                            <label v-for="seconds in ROOM_CHOOSING_SECONDS" :key="seconds" :class="chipClass">
                                                <input v-model.number="settings.choosing_seconds" type="radio" name="game-choosing-seconds" :value="seconds" class="sr-only" />
                                                {{ $t('games.form.room.seconds', { n: seconds }) }}
                                            </label>
                                        </div>
                                    </fieldset>
                                    <p v-if="errors.choosing_seconds" :class="errorClass">{{ errors.choosing_seconds }}</p>
                                </div>
                            </fieldset>
                        </div>
                    </div>
                </div>

                <!-- Group 2: Hints for guessers. -->
                <div class="space-y-2">
                    <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.groups.hints') }}</h3>
                    <div :class="groupCardClass">
                        <div class="p-4">
                            <fieldset>
                                <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.revealedLetters') }}</legend>
                                <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.revealed_letters ? true : undefined">
                                    <label v-for="count in revealedLetters" :key="count" :class="chipClass" :aria-label="$t('games.form.room.letters', count)">
                                        <input v-model.number="settings.revealed_letters" type="radio" name="game-revealed-letters" :value="count" class="sr-only" />
                                        {{ count === 0 ? $t('games.form.room.letters', 0) : count }}
                                    </label>
                                </div>
                            </fieldset>
                            <p v-if="errors.revealed_letters" :class="errorClass">{{ errors.revealed_letters }}</p>
                        </div>

                        <label :class="checkboxRowClass">
                            <input v-model="settings.shows_first_letter" type="checkbox" :class="[checkboxClass, 'mt-0.5']" />
                            <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.showsFirstLetter') }}</span>
                        </label>

                        <label :class="checkboxRowClass">
                            <input v-model="settings.shows_word_group" type="checkbox" :class="[checkboxClass, 'mt-0.5']" />
                            <span>
                                <span class="block font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.showsWordGroup') }}</span>
                                <span class="mt-1 block text-zinc-500 dark:text-zinc-400">{{ $t('games.form.room.showsWordGroupHint') }}</span>
                            </span>
                        </label>
                    </div>
                </div>

                <!-- Group 3: Who draws. -->
                <div class="space-y-2">
                    <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.groups.drawers') }}</h3>
                    <div :class="groupCardClass">
                        <label :class="checkboxRowClass">
                            <input v-model="settings.only_organizer_draws" type="checkbox" :class="[checkboxClass, 'mt-0.5']" />
                            <span>
                                <span class="block font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.onlyOrganizerDraws') }}</span>
                                <span class="mt-1 block text-zinc-500 dark:text-zinc-400">{{ $t('games.form.room.onlyOrganizerDrawsHint') }}</span>
                            </span>
                        </label>
                    </div>
                </div>
                </template>

            <!-- Words played. -->
            <div class="space-y-2">
                <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.groups.words') }}</h3>
                <div :class="groupCardClass">
                    <div class="p-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                            <label class="inline-flex cursor-pointer items-center gap-3">
                                <input v-model="settings.excludes_low_scored" type="checkbox" :class="checkboxClass" />
                                <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.words.excludeLowScored') }}</span>
                            </label>
                            <div
                                role="group"
                                :aria-label="$t('games.form.words.thresholdLabel')"
                                class="ml-7 inline-flex shrink-0 self-start overflow-hidden rounded-lg border border-zinc-300 bg-white dark:border-zinc-700 dark:bg-zinc-900 sm:ml-0 sm:self-auto"
                                :class="{ 'opacity-50': !settings.excludes_low_scored }"
                            >
                                <button
                                    type="button"
                                    :class="stepButtonClass"
                                    :aria-label="$t('games.form.words.lowerThreshold')"
                                    :disabled="!settings.excludes_low_scored"
                                    @click="settings.score_threshold--"
                                >
                                    <AppIcon name="minus" />
                                </button>
                                <span
                                    class="flex min-w-36 items-center justify-center border-x border-zinc-200 px-3 py-1 text-center text-sm text-zinc-700 tabular-nums dark:border-zinc-800 dark:text-zinc-200"
                                    aria-live="polite"
                                >
                                    {{ $t('games.form.words.threshold', { threshold }) }}
                                </span>
                                <button
                                    type="button"
                                    :class="stepButtonClass"
                                    :aria-label="$t('games.form.words.raiseThreshold')"
                                    :disabled="!settings.excludes_low_scored || settings.score_threshold >= SCORE_THRESHOLD_MAX"
                                    @click="settings.score_threshold++"
                                >
                                    <AppIcon name="plus" />
                                </button>
                            </div>
                        </div>
                        <p v-if="errors.score_threshold" :class="errorClass">{{ errors.score_threshold }}</p>
                    </div>
                </div>
            </div>
                </template>
        </div>
    </fieldset>
</template>
