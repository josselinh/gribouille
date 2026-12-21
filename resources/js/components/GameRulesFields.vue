<script setup lang="ts">
import { computed, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import AppIcon from '@/components/AppIcon.vue';
import {
    IMPOSTOR_GUESSING_SECONDS,
    IMPOSTOR_LAPS,
    IMPOSTOR_TURN_SECONDS,
    IMPOSTOR_VOTING_SECONDS,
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
import { EXPORT_MAX_CHARACTERS, SCORE_THRESHOLD_MAX, SKRIBBL_MAX_CHARACTERS, WORD_SEPARATORS } from '@/lib/wordExport';

/**
 * The rules of a game, changed until it starts or its room opens. On Gribouille, a live preview of what guessers see
 * followed by the room's settings in clear groups (turn pacing & word choice, hints, who draws, and words played).
 * Elsewhere (Skribbl.io or another site), only the word export settings: separator, character limit, low-score cutoff,
 * duplicate removal, and shuffle order.
 */
defineProps<{
    errors: Partial<Record<string, string>>;
}>();

const settings = defineModel<GamePlaceSettings>({ required: true });

const { t } = useI18n();

const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));
/** The threshold with a true minus sign, as `Intl` writes a hyphen in some languages. */
const threshold = computed(() => numberFormat.value.format(settings.value.score_threshold).replace('-', '\u2212'));

const isSkribbl = computed(() => settings.value.location === 'skribbl');
const isOnGribouille = computed(() => settings.value.location === 'gribouille');
const isTelephone = computed(() => isOnGribouille.value && settings.value.mode === 'telephone');
const isImpostor = computed(() => isOnGribouille.value && settings.value.mode === 'impostor');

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
const maxCharacters = computed(() => (isSkribbl.value ? SKRIBBL_MAX_CHARACTERS : EXPORT_MAX_CHARACTERS));

/** Deterministic reveal order spread evenly across the sample clue word. */
const PREFERRED_REVEAL_ORDER = [3, 7, 1, 5, 2, 6, 4, 8];

/** Live simulation of the room's clue header reacting to the current Gribouille hint & pace options. */
const previewHint = computed(() => {
    const characters = Array.from(t('games.form.room.preview.word'));
    const nonSpaceIndices = characters.map((character, index) => (/\S/.test(character) ? index : -1)).filter((index) => index !== -1);
    const revealed = new Set<number>();

    if (settings.value.shows_first_letter && nonSpaceIndices.length > 1) {
        revealed.add(nonSpaceIndices[0]!);
    }

    const nonFirstIndices = nonSpaceIndices.filter((index) => index > 0);
    const orderedNonFirst = [
        ...PREFERRED_REVEAL_ORDER.filter((index) => nonFirstIndices.includes(index)),
        ...nonFirstIndices.filter((index) => !PREFERRED_REVEAL_ORDER.includes(index)),
    ];
    const revealCount = Math.min(settings.value.revealed_letters, Math.max(0, nonFirstIndices.length - 1));
    for (const index of orderedNonFirst.slice(0, revealCount)) {
        revealed.add(index);
    }

    return {
        lettersCount: nonSpaceIndices.length,
        characters: characters.map((character, index) => (/\s/.test(character) || revealed.has(index) ? character : null)),
    };
});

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
        <legend class="sr-only">{{ $t('games.form.export.legend') }}</legend>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ $t(isOnGribouille ? 'games.form.room.help' : 'games.form.export.help') }}</p>

        <div class="mt-4 space-y-5 text-sm">
            <template v-if="isOnGribouille">
                <!-- Game mode selector. -->
                <div class="space-y-2">
                    <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.groups.mode') }}</h3>
                    <div :class="groupCardClass" class="p-4">
                        <fieldset>
                            <legend class="sr-only">{{ $t('games.form.room.groups.mode') }}</legend>
                            <div class="grid gap-2 sm:grid-cols-2">
                                <label
                                    v-for="modeOption in (['guessing', 'telephone', 'impostor'] as const)"
                                    :key="modeOption"
                                    class="flex cursor-pointer items-start gap-3 rounded-lg border border-zinc-200 bg-white p-3 transition-colors hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-600 has-checked:border-brand-600 has-checked:bg-brand-50 dark:has-checked:border-brand-400 dark:has-checked:bg-brand-950/50"
                                >
                                    <input v-model="settings.mode" type="radio" name="game-mode" :value="modeOption" class="mt-0.5" />
                                    <span>
                                        <span class="block font-medium text-zinc-900 dark:text-zinc-100">{{ $t(`games.form.room.modes.${modeOption}.label`) }}</span>
                                        <span class="mt-0.5 block text-xs text-zinc-500 dark:text-zinc-400">{{ $t(`games.form.room.modes.${modeOption}.description`) }}</span>
                                    </span>
                                </label>
                            </div>
                        </fieldset>
                        <p v-if="errors.mode" :class="errorClass">{{ errors.mode }}</p>
                    </div>
                </div>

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
                                    <span class="mt-1 block text-zinc-500 dark:text-zinc-400">{{ $t('games.form.room.showsWordGroupTelephoneHint') }}</span>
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

                <template v-else>
                <!-- Signature live clue preview matching GameRoomPage's turn header. -->
                <div aria-hidden="true" class="rounded-xl border border-zinc-200 bg-zinc-50/80 p-4 dark:border-zinc-800 dark:bg-zinc-950/50">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ $t('games.form.room.preview.label') }}</span>
                        <span class="rounded-md bg-brand-50 px-2 py-0.5 text-xs font-medium tabular-nums text-brand-700 dark:bg-brand-950 dark:text-brand-300">
                            {{ $t('games.form.room.seconds', { n: settings.turn_seconds }) }}
                        </span>
                    </div>
                    <div class="mt-2 flex flex-wrap items-baseline gap-x-3 gap-y-1">
                        <span class="font-mono text-lg font-semibold tracking-[0.25em]">
                            <span
                                v-for="(character, index) in previewHint.characters"
                                :key="index"
                                :class="character !== null ? 'text-zinc-900 dark:text-zinc-100' : 'text-zinc-400 dark:text-zinc-500'"
                            >{{ character ?? '_' }}</span>
                        </span>
                        <span class="text-xs text-zinc-500 tabular-nums dark:text-zinc-400">{{ $t('room.turn.letters', previewHint.lettersCount) }}</span>
                        <span v-if="settings.shows_word_group" class="text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $t('room.turn.category', { name: $t('games.form.room.preview.group') }) }}
                        </span>
                    </div>
                    <p class="mt-2 text-xs text-zinc-500 tabular-nums dark:text-zinc-400">
                        {{
                            settings.random_word
                                ? $t('games.form.room.preview.randomWord')
                                : $t('games.form.room.preview.wordChoices', { n: settings.word_choices, seconds: settings.choosing_seconds }, settings.word_choices)
                        }}
                        ·
                        {{ $t(settings.only_organizer_draws ? 'games.form.room.preview.onlyOrganizerDraws' : 'games.form.room.preview.everyoneDraws') }}
                    </p>
                </div>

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
            </template>

            <!-- Group 4: Words played (and sole group for Skribbl / other sites). -->
            <div class="space-y-2">
                <h3 v-if="isOnGribouille" class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.room.groups.words') }}</h3>
                <div :class="groupCardClass">
                    <div v-if="settings.location === 'other'" class="p-4">
                        <fieldset>
                            <legend class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('exports.list.separator.label') }}</legend>
                            <div class="mt-2 flex flex-wrap gap-2" :aria-invalid="errors.word_separator ? true : undefined">
                                <label v-for="option in WORD_SEPARATORS" :key="option" :class="chipClass">
                                    <input v-model="settings.word_separator" type="radio" name="game-word-separator" :value="option" class="sr-only" />
                                    {{ $t(`exports.list.separator.${option}`) }}
                                </label>
                            </div>
                        </fieldset>
                        <p v-if="errors.word_separator" :class="errorClass">{{ errors.word_separator }}</p>
                    </div>

                    <div v-if="!isOnGribouille" class="p-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                            <label class="inline-flex cursor-pointer items-center gap-3 has-disabled:cursor-default has-disabled:opacity-60">
                                <input v-model="settings.limits_characters" type="checkbox" :class="checkboxClass" :disabled="isSkribbl" />
                                <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.export.limitCharacters') }}</span>
                            </label>
                            <div
                                class="ml-7 inline-flex h-9 shrink-0 self-start overflow-hidden rounded-lg border border-zinc-300 bg-white focus-within:border-brand-500 focus-within:ring-1 focus-within:ring-brand-500 dark:border-zinc-700 dark:bg-zinc-900 dark:focus-within:border-brand-400 dark:focus-within:ring-brand-400 sm:ml-0 sm:self-auto"
                                :class="{
                                    'border-red-500 focus-within:border-red-500 focus-within:ring-red-500': errors.max_characters,
                                    'opacity-50': !settings.limits_characters,
                                }"
                            >
                                <input
                                    v-model.number="settings.max_characters"
                                    type="number"
                                    inputmode="numeric"
                                    min="1"
                                    :max="maxCharacters"
                                    :disabled="!settings.limits_characters"
                                    :aria-label="$t('games.form.export.maxCharacters')"
                                    :aria-invalid="errors.max_characters ? true : undefined"
                                    class="h-full w-24 bg-transparent px-3 text-right text-sm text-zinc-900 tabular-nums focus:outline-none disabled:cursor-default dark:text-zinc-100"
                                />
                                <span class="flex items-center border-l border-zinc-200 bg-zinc-50 px-3 text-xs text-zinc-500 dark:border-zinc-800 dark:bg-zinc-800/60 dark:text-zinc-400">
                                    {{ $t('games.form.export.charactersUnit') }}
                                </span>
                            </div>
                        </div>
                        <p v-if="errors.max_characters" :class="errorClass">{{ errors.max_characters }}</p>
                    </div>

                    <div class="p-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                            <label class="inline-flex cursor-pointer items-center gap-3">
                                <input v-model="settings.excludes_low_scored" type="checkbox" :class="checkboxClass" />
                                <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $t('exports.list.excludeLowScored') }}</span>
                            </label>
                            <div
                                role="group"
                                :aria-label="$t('exports.list.thresholdLabel')"
                                class="ml-7 inline-flex shrink-0 self-start overflow-hidden rounded-lg border border-zinc-300 bg-white dark:border-zinc-700 dark:bg-zinc-900 sm:ml-0 sm:self-auto"
                                :class="{ 'opacity-50': !settings.excludes_low_scored }"
                            >
                                <button
                                    type="button"
                                    :class="stepButtonClass"
                                    :aria-label="$t('exports.list.lowerThreshold')"
                                    :disabled="!settings.excludes_low_scored"
                                    @click="settings.score_threshold--"
                                >
                                    <AppIcon name="minus" />
                                </button>
                                <span
                                    class="flex min-w-36 items-center justify-center border-x border-zinc-200 px-3 py-1 text-center text-sm text-zinc-700 tabular-nums dark:border-zinc-800 dark:text-zinc-200"
                                    aria-live="polite"
                                >
                                    {{ $t('exports.list.threshold', { threshold }) }}
                                </span>
                                <button
                                    type="button"
                                    :class="stepButtonClass"
                                    :aria-label="$t('exports.list.raiseThreshold')"
                                    :disabled="!settings.excludes_low_scored || settings.score_threshold >= SCORE_THRESHOLD_MAX"
                                    @click="settings.score_threshold++"
                                >
                                    <AppIcon name="plus" />
                                </button>
                            </div>
                        </div>
                        <p v-if="errors.score_threshold" :class="errorClass">{{ errors.score_threshold }}</p>
                    </div>

                    <label :class="checkboxRowClass">
                        <input v-model="settings.removes_duplicates" type="checkbox" :class="[checkboxClass, 'mt-0.5']" />
                        <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $t('exports.list.deduplicate') }}</span>
                    </label>

                    <label v-if="!isOnGribouille" :class="checkboxRowClass">
                        <input v-model="settings.shuffles_words" type="checkbox" :class="[checkboxClass, 'mt-0.5']" />
                        <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $t('exports.list.shuffle') }}</span>
                    </label>
                </div>
            </div>
        </div>
    </fieldset>
</template>
