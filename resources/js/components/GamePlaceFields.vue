<script setup lang="ts">
import { computed } from 'vue';
import { GAME_LINK_OPENS_MINUTES_BEFORE, type GamePlaceSettings } from '@/lib/games';
import { intlLocale } from '@/lib/i18n';
import { EXPORT_MAX_CHARACTERS, EXPORT_MAX_DRAW_COUNT, SCORE_THRESHOLD_MAX, SKRIBBL_MAX_CHARACTERS, WORD_SEPARATORS } from '@/lib/wordExport';
import type { GameLocation } from '@/types/models';

/**
 * Where a game being planned is played and how its words are exported, never changed afterwards: here, on Gribouille
 * (not available yet, shown "Soon"), on Skribbl.io (commas, within its limit of characters) or elsewhere (the separator,
 * and optionally a limit of characters and a number of words drawn at random); the link of the room, optional; then the
 * options common to every place (words scored too low left out, duplicates removed, order shuffled).
 */
defineProps<{
    errors: Partial<Record<string, string>>;
}>();

const settings = defineModel<GamePlaceSettings>({ required: true });

const locations: { value: GameLocation; isAvailable: boolean }[] = [
    { value: 'gribouille', isAvailable: false },
    { value: 'skribbl', isAvailable: true },
    { value: 'other', isAvailable: true },
];

const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));

const inputClass =
    'block rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 py-2 text-sm text-zinc-900 dark:text-zinc-100 shadow-xs focus:border-brand-500 dark:focus:border-brand-400 focus:ring-1 focus:ring-brand-500 dark:focus:ring-brand-400 focus:outline-none aria-invalid:border-red-500 disabled:opacity-60';
const numberInputClass = `${inputClass} w-28 tabular-nums`;
const checkboxClass = 'size-4 pointer-coarse:size-5 rounded border-zinc-300 dark:border-zinc-700';
const stepButtonClass =
    'inline-flex size-6 items-center justify-center rounded-full border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-sm leading-none hover:bg-zinc-50 dark:hover:bg-zinc-800 disabled:cursor-default disabled:opacity-40 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400';
const errorClass = 'mt-1 text-sm text-red-600 dark:text-red-400';
</script>

<template>
    <div class="space-y-4">
        <fieldset>
            <legend class="text-sm font-medium">{{ $t('games.form.location.legend') }}</legend>
            <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ $t('games.form.location.help') }}</p>
            <div class="mt-2 grid gap-2">
                <label
                    v-for="location in locations"
                    :key="location.value"
                    class="flex items-start gap-3 rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 p-3 has-checked:border-zinc-700 dark:has-checked:border-zinc-300 has-checked:bg-zinc-50 dark:has-checked:bg-zinc-800"
                    :class="location.isAvailable ? 'cursor-pointer' : 'cursor-not-allowed opacity-60'"
                >
                    <input v-model="settings.location" type="radio" name="game-location" :value="location.value" :disabled="!location.isAvailable" class="mt-1" />
                    <span>
                        <span class="flex flex-wrap items-center gap-2 text-sm font-medium">
                            {{ $t(`games.form.location.${location.value}.label`) }}
                            <span
                                v-if="!location.isAvailable"
                                class="rounded-full border border-zinc-300 dark:border-zinc-700 px-2 py-0.5 text-xs font-normal text-zinc-600 dark:text-zinc-400"
                            >
                                {{ $t('games.form.location.soon') }}
                            </span>
                        </span>
                        <span class="block text-sm text-zinc-500 dark:text-zinc-400">
                            {{ $t(`games.form.location.${location.value}.description`, { max: numberFormat.format(SKRIBBL_MAX_CHARACTERS) }) }}
                        </span>
                    </span>
                </label>
            </div>
            <p v-if="errors.location" :class="errorClass">{{ errors.location }}</p>
        </fieldset>

        <div>
            <label for="game-room-url" class="block text-sm font-medium">{{ $t('games.form.roomUrl.label') }}</label>
            <input
                id="game-room-url"
                v-model="settings.room_url"
                type="url"
                inputmode="url"
                :placeholder="settings.location === 'skribbl' ? 'https://skribbl.io/?…' : 'https://…'"
                :class="[inputClass, 'mt-1 w-full']"
                :aria-invalid="errors.room_url ? true : undefined"
                aria-describedby="game-room-url-hint game-room-url-error"
            />
            <p id="game-room-url-hint" class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                {{ $t('games.form.roomUrl.hint', { minutes: GAME_LINK_OPENS_MINUTES_BEFORE }) }}
            </p>
            <p v-if="errors.room_url" id="game-room-url-error" :class="errorClass">{{ errors.room_url }}</p>
        </div>

        <fieldset class="space-y-3">
            <legend class="text-sm font-medium">{{ $t('games.form.export.legend') }}</legend>
            <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ $t('games.form.export.help') }}</p>

            <template v-if="settings.location === 'other'">
                <fieldset class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
                    <legend class="float-left mr-1 text-zinc-600 dark:text-zinc-400">{{ $t('exports.list.separator.label') }}</legend>
                    <label v-for="option in WORD_SEPARATORS" :key="option" class="inline-flex items-center gap-2">
                        <input v-model="settings.word_separator" type="radio" name="game-word-separator" :value="option" class="size-4 pointer-coarse:size-5 border-zinc-300 dark:border-zinc-700" />
                        {{ $t(`exports.list.separator.${option}`) }}
                    </label>
                </fieldset>
                <p v-if="errors.word_separator" :class="errorClass">{{ errors.word_separator }}</p>

                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <label class="inline-flex items-center gap-2">
                        <input v-model="settings.limits_characters" type="checkbox" :class="checkboxClass" />
                        {{ $t('games.form.export.limitCharacters') }}
                    </label>
                    <input
                        v-model.number="settings.max_characters"
                        type="number"
                        inputmode="numeric"
                        min="1"
                        :max="EXPORT_MAX_CHARACTERS"
                        :disabled="!settings.limits_characters"
                        :aria-label="$t('games.form.export.maxCharacters')"
                        :aria-invalid="errors.max_characters ? true : undefined"
                        :class="numberInputClass"
                    />
                    <span>{{ $t('games.form.export.charactersUnit') }}</span>
                </div>
                <p v-if="errors.max_characters" :class="errorClass">{{ errors.max_characters }}</p>

                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <label class="inline-flex items-center gap-2">
                        <input v-model="settings.draws_words" type="checkbox" :class="checkboxClass" />
                        {{ $t('games.form.export.drawWords') }}
                    </label>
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
                    <span>{{ $t('games.form.export.wordsUnit') }}</span>
                </div>
                <p v-if="errors.draw_count" :class="errorClass">{{ errors.draw_count }}</p>
            </template>

            <div class="flex flex-wrap items-center gap-x-6 gap-y-2 text-sm">
                <div class="inline-flex flex-wrap items-center gap-x-3 gap-y-1">
                    <label class="inline-flex items-center gap-2">
                        <input v-model="settings.excludes_low_scored" type="checkbox" :class="checkboxClass" />
                        {{ $t('exports.list.excludeLowScored') }}
                    </label>
                    <span v-if="settings.excludes_low_scored" role="group" :aria-label="$t('exports.list.thresholdLabel')" class="inline-flex items-center gap-1.5">
                        <button type="button" :class="stepButtonClass" :aria-label="$t('exports.list.lowerThreshold')" @click="settings.score_threshold--">−</button>
                        <span class="tabular-nums" aria-live="polite">
                            {{ $t('exports.list.threshold', { threshold: numberFormat.format(settings.score_threshold) }) }}
                        </span>
                        <button
                            type="button"
                            :class="stepButtonClass"
                            :aria-label="$t('exports.list.raiseThreshold')"
                            :disabled="settings.score_threshold >= SCORE_THRESHOLD_MAX"
                            @click="settings.score_threshold++"
                        >
                            +
                        </button>
                    </span>
                </div>
                <label class="inline-flex items-center gap-2">
                    <input v-model="settings.removes_duplicates" type="checkbox" :class="checkboxClass" />
                    {{ $t('exports.list.deduplicate') }}
                </label>
                <label class="inline-flex items-center gap-2">
                    <input v-model="settings.shuffles_words" type="checkbox" :class="checkboxClass" />
                    {{ $t('exports.list.shuffle') }}
                </label>
            </div>
            <p v-if="errors.score_threshold" :class="errorClass">{{ errors.score_threshold }}</p>
        </fieldset>
    </div>
</template>
