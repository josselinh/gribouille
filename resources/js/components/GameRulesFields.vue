<script setup lang="ts">
import { computed } from 'vue';
import AppIcon from '@/components/AppIcon.vue';
import { ROOM_CHOOSING_SECONDS, ROOM_MAX_REVEALED_LETTERS, ROOM_MAX_WORD_CHOICES, ROOM_TURN_SECONDS, type GamePlaceSettings } from '@/lib/games';
import { intlLocale } from '@/lib/i18n';
import { EXPORT_MAX_CHARACTERS, EXPORT_MAX_DRAW_COUNT, SCORE_THRESHOLD_MAX, SKRIBBL_MAX_CHARACTERS, WORD_SEPARATORS } from '@/lib/wordExport';

/**
 * The rules of a game, changed until it starts or its room opens. On Gribouille, the settings of its room first: how
 * long a turn lasts, how many words the drawer picks from, how many letters are revealed, the name of the word's group
 * as a hint. Then how its words are exported: the separator, chosen elsewhere only (commas on Skribbl.io), then the
 * options, one per line, the box in one column and the value at the end: a limit of characters (always on Skribbl.io,
 * within its own, never on Gribouille), a number of words drawn at random, words scored too low left out, duplicates
 * removed, order shuffled (not on Gribouille, whose room draws the words at random).
 */
defineProps<{
    errors: Partial<Record<string, string>>;
}>();

const settings = defineModel<GamePlaceSettings>({ required: true });

const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));
/** The threshold with a true minus sign, as `Intl` writes a hyphen in some languages. */
const threshold = computed(() => numberFormat.value.format(settings.value.score_threshold).replace('-', '\u2212'));

const isSkribbl = computed(() => settings.value.location === 'skribbl');
const isOnGribouille = computed(() => settings.value.location === 'gribouille');
const wordChoices = Array.from({ length: ROOM_MAX_WORD_CHOICES }, (_, index) => index + 1);
const revealedLetters = Array.from({ length: ROOM_MAX_REVEALED_LETTERS + 1 }, (_, index) => index);
const maxCharacters = computed(() => (isSkribbl.value ? SKRIBBL_MAX_CHARACTERS : EXPORT_MAX_CHARACTERS));

const inputClass =
    'block rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 py-2 text-sm text-zinc-900 dark:text-zinc-100 shadow-xs focus:border-brand-500 dark:focus:border-brand-400 focus:ring-1 focus:ring-brand-500 dark:focus:ring-brand-400 focus:outline-none aria-invalid:border-red-500 disabled:opacity-60';
const numberInputClass = `${inputClass} w-24 text-right tabular-nums`;
const checkboxClass = 'size-4 pointer-coarse:size-5 rounded border-zinc-300 dark:border-zinc-700';
const stepButtonClass =
    'inline-flex size-8 items-center justify-center rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-600 dark:text-zinc-300 shadow-xs transition-colors hover:bg-zinc-50 dark:hover:bg-zinc-800 disabled:cursor-default disabled:opacity-40 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400';
/** A line of the options: the box and its label, then the value at the end (under it on phones). */
const rowClass = 'flex min-h-14 flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4';
const optionClass = 'inline-flex items-center gap-3';
/** The value of a line, lined up under its label on phones (past the box and its gap). */
const valueClass = 'ml-7 flex items-center gap-2 sm:ml-0';
const unitClass = 'w-20 text-zinc-500 dark:text-zinc-400';
const errorClass = 'pb-3 -mt-1 text-sm text-red-600 dark:text-red-400';
</script>

<template>
    <fieldset>
        <legend class="sr-only">{{ $t('games.form.export.legend') }}</legend>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ $t(isOnGribouille ? 'games.form.room.help' : 'games.form.export.help') }}</p>

        <div class="mt-2 divide-y divide-zinc-200 text-sm dark:divide-zinc-800">
            <template v-if="isOnGribouille">
                <div :class="rowClass">
                    <label for="game-turn-seconds">{{ $t('games.form.room.turnSeconds') }}</label>
                    <select id="game-turn-seconds" v-model.number="settings.turn_seconds" :class="[inputClass, 'w-32']" :aria-invalid="errors.turn_seconds ? true : undefined">
                        <option v-for="seconds in ROOM_TURN_SECONDS" :key="seconds" :value="seconds">{{ $t('games.form.room.seconds', { n: seconds }) }}</option>
                    </select>
                </div>
                <p v-if="errors.turn_seconds" :class="errorClass">{{ errors.turn_seconds }}</p>

                <div :class="rowClass">
                    <label for="game-choosing-seconds">{{ $t('games.form.room.choosingSeconds') }}</label>
                    <select id="game-choosing-seconds" v-model.number="settings.choosing_seconds" :class="[inputClass, 'w-32']" :aria-invalid="errors.choosing_seconds ? true : undefined">
                        <option v-for="seconds in ROOM_CHOOSING_SECONDS" :key="seconds" :value="seconds">{{ $t('games.form.room.seconds', { n: seconds }) }}</option>
                    </select>
                </div>
                <p v-if="errors.choosing_seconds" :class="errorClass">{{ errors.choosing_seconds }}</p>

                <div :class="rowClass">
                    <label for="game-word-choices">{{ $t('games.form.room.wordChoices') }}</label>
                    <select id="game-word-choices" v-model.number="settings.word_choices" :class="[inputClass, 'w-32']" :aria-invalid="errors.word_choices ? true : undefined">
                        <option v-for="count in wordChoices" :key="count" :value="count">{{ $t('games.form.room.words', count) }}</option>
                    </select>
                </div>
                <p v-if="errors.word_choices" :class="errorClass">{{ errors.word_choices }}</p>

                <div :class="rowClass">
                    <label for="game-revealed-letters">{{ $t('games.form.room.revealedLetters') }}</label>
                    <select id="game-revealed-letters" v-model.number="settings.revealed_letters" :class="[inputClass, 'w-32']" :aria-invalid="errors.revealed_letters ? true : undefined">
                        <option v-for="count in revealedLetters" :key="count" :value="count">{{ $t('games.form.room.letters', count) }}</option>
                    </select>
                </div>
                <p v-if="errors.revealed_letters" :class="errorClass">{{ errors.revealed_letters }}</p>

                <div :class="rowClass">
                    <label :class="optionClass">
                        <input v-model="settings.shows_word_group" type="checkbox" :class="checkboxClass" />
                        <span>
                            {{ $t('games.form.room.showsWordGroup') }}
                            <span class="block text-zinc-500 dark:text-zinc-400">{{ $t('games.form.room.showsWordGroupHint') }}</span>
                        </span>
                    </label>
                </div>
            </template>

            <template v-if="settings.location === 'other'">
                <fieldset :class="rowClass">
                    <legend class="float-left sm:float-none">{{ $t('exports.list.separator.label') }}</legend>
                    <div class="flex items-center gap-4">
                        <label v-for="option in WORD_SEPARATORS" :key="option" class="inline-flex items-center gap-2">
                            <input v-model="settings.word_separator" type="radio" name="game-word-separator" :value="option" class="size-4 pointer-coarse:size-5 border-zinc-300 dark:border-zinc-700" />
                            {{ $t(`exports.list.separator.${option}`) }}
                        </label>
                    </div>
                </fieldset>
                <p v-if="errors.word_separator" :class="errorClass">{{ errors.word_separator }}</p>
            </template>

            <div v-if="!isOnGribouille" :class="rowClass">
                <label :class="[optionClass, { 'opacity-60': isSkribbl }]">
                    <input v-model="settings.limits_characters" type="checkbox" :class="checkboxClass" :disabled="isSkribbl" />
                    {{ $t('games.form.export.limitCharacters') }}
                </label>
                <span :class="valueClass">
                    <input
                        v-model.number="settings.max_characters"
                        type="number"
                        inputmode="numeric"
                        min="1"
                        :max="maxCharacters"
                        :disabled="!settings.limits_characters"
                        :aria-label="$t('games.form.export.maxCharacters')"
                        :aria-invalid="errors.max_characters ? true : undefined"
                        :class="numberInputClass"
                    />
                    <span :class="unitClass">{{ $t('games.form.export.charactersUnit') }}</span>
                </span>
            </div>
            <p v-if="errors.max_characters && !isOnGribouille" :class="errorClass">{{ errors.max_characters }}</p>

            <div :class="rowClass">
                <label :class="optionClass">
                    <input v-model="settings.draws_words" type="checkbox" :class="checkboxClass" />
                    {{ $t('games.form.export.drawWords') }}
                </label>
                <span :class="valueClass">
                    <input
                        v-model.number="settings.draw_count"
                        type="number"
                        inputmode="numeric"
                        min="1"
                        :max="EXPORT_MAX_DRAW_COUNT"
                        :disabled="!settings.draws_words"
                        :aria-label="$t('exports.list.drawLabel')"
                        :aria-invalid="errors.draw_count ? true : undefined"
                        :class="numberInputClass"
                    />
                    <span :class="unitClass">{{ $t('games.form.export.wordsUnit') }}</span>
                </span>
            </div>
            <p v-if="errors.draw_count" :class="errorClass">{{ errors.draw_count }}</p>

            <div :class="rowClass">
                <label :class="optionClass">
                    <input v-model="settings.excludes_low_scored" type="checkbox" :class="checkboxClass" />
                    {{ $t('exports.list.excludeLowScored') }}
                </label>
                <span role="group" :aria-label="$t('exports.list.thresholdLabel')" :class="[valueClass, { 'opacity-60': !settings.excludes_low_scored }]">
                    <button type="button" :class="stepButtonClass" :aria-label="$t('exports.list.lowerThreshold')" :disabled="!settings.excludes_low_scored" @click="settings.score_threshold--">
                        <AppIcon name="minus" />
                    </button>
                    <span class="w-36 text-center tabular-nums" aria-live="polite">{{ $t('exports.list.threshold', { threshold }) }}</span>
                    <button
                        type="button"
                        :class="stepButtonClass"
                        :aria-label="$t('exports.list.raiseThreshold')"
                        :disabled="!settings.excludes_low_scored || settings.score_threshold >= SCORE_THRESHOLD_MAX"
                        @click="settings.score_threshold++"
                    >
                        <AppIcon name="plus" />
                    </button>
                </span>
            </div>
            <p v-if="errors.score_threshold" :class="errorClass">{{ errors.score_threshold }}</p>

            <div :class="rowClass">
                <label :class="optionClass">
                    <input v-model="settings.removes_duplicates" type="checkbox" :class="checkboxClass" />
                    {{ $t('exports.list.deduplicate') }}
                </label>
            </div>

            <div v-if="!isOnGribouille" :class="rowClass">
                <label :class="optionClass">
                    <input v-model="settings.shuffles_words" type="checkbox" :class="checkboxClass" />
                    {{ $t('exports.list.shuffle') }}
                </label>
            </div>
        </div>
    </fieldset>
</template>
