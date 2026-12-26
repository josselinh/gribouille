<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { planGame, rescheduleGame, updateGame, type GameDetailsPayload } from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import GameFormSection from '@/components/GameFormSection.vue';
import GameRulesFields from '@/components/GameRulesFields.vue';
import VisibilityField from '@/components/VisibilityField.vue';
import { useForm } from '@/composables/useForm';
import { listPillClass } from '@/lib/buttons';
import {
    deviceTimeZone,
    formatDuration,
    GAME_DEFAULT_CAPACITY,
    GAME_DEFAULT_DURATION_MINUTES,
    GAME_DESCRIPTION_MAX_LENGTH,
    GAME_DURATIONS_MINUTES,
    GAME_CHAMELEON_MIN_CAPACITY,
    GAME_CODENAMES_MIN_CAPACITY,
    GAME_IMPOSTOR_MIN_CAPACITY,
    GAME_INTERCEPT_MIN_CAPACITY,
    GAME_MAX_CAPACITY,
    GAME_MAX_MONTHS_AHEAD,
    GAME_MIN_CAPACITY,
    GAME_TELEPHONE_MIN_CAPACITY,
    GAME_TITLE_MAX_LENGTH,
    placePayload,
    placeSettingsOf,
    timeZoneCity,
} from '@/lib/games';
import { generateGameTitle, type TitleWordGroup } from '@/lib/generatedTitle';
import type { Game, Locale, Visibility } from '@/types/models';

/**
 * Form planning a prepared game (`preparation`: its language and groups; `template`: a former game planned again, whose
 * title, visibility and text fill the form, the rest starting from the defaults; `day`: the day it is planned on by default,
 * `YYYY-MM-DD`), with its rules (`GameRulesFields`), or editing a game (`game`) on its management page:
 * its details and rules are saved on it, unless its start or duration changes, which reschedules it (the new game
 * replaces it with the same groups, its players being told; `rescheduling` tells the parent meanwhile). Once the
 * game has started, its start and rules are disabled: its details, seats and duration still change (a longer or
 * shorter game, never rescheduled). The date and time are those of the device, whose time zone the game keeps. Emits
 * the game saved, and whether it was rescheduled. It goes inside the parent's white panel, its sections set apart by
 * thin lines (`GameFormSection`); its buttons belong to the parent, which places them at the bottom of that panel and
 * ties them to the form with `formId`; `processing` tells it while the game is saved. The fields start from their
 * values when the form is mounted.
 */
const isProcessing = defineModel<boolean>('processing', { default: false });
const isRescheduling = defineModel<boolean>('rescheduling', { default: false });

const props = defineProps<{
    formId: string;
    preparation?: { language: Locale; wordGroups: { id: string; name: string; wordsCount: number }[] };
    template?: Game;
    day?: string;
    game?: Game;
    /** When set (creation wizard), renders only the active step while keeping all state mounted. */
    step?: 1 | 2 | 3 | 4 | 5;
    /** When set (split edit page), renders and submits only this section of the game. */
    onlySection?: 'rules' | 'schedule' | 'details';
}>();

const emit = defineEmits<{ saved: [game: Game, wasRescheduled: boolean]; stepError: [step: 1 | 2 | 3 | 4 | 5] }>();

const { t } = useI18n();
const timezone = deviceTimeZone();

/** A date input's value (`YYYY-MM-DD`) in the device's time zone. */
function dateValue(date: Date): string {
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/**
 * The start offered on a day (`YYYY-MM-DD`): at least 30 minutes from now on the device, rounded up to the half hour
 * (14:27 → 15:00, 14:37 → 15:30), or the next day at 12:00 when that time falls after midnight.
 */
function soonestStartOn(day: string): Date {
    const start = new Date(`${day}T00:00`);
    const now = new Date();
    const hasSeconds = now.getSeconds() > 0 || now.getMilliseconds() > 0;
    const minutes = Math.ceil((now.getHours() * 60 + now.getMinutes() + (hasSeconds ? 1 : 0) + 30) / 30) * 30;
    if (minutes >= 24 * 60) {
        start.setDate(start.getDate() + 1);
        start.setHours(12, 0, 0, 0);
    } else {
        start.setHours(Math.floor(minutes / 60), minutes % 60, 0, 0);
    }

    return start;
}

/**
 * The day asked (`day`), or tomorrow by default, at the time offered by
 * `soonestStartOn`; a game edited starts from its own start.
 */
function initialStart(): Date {
    if (props.game) {
        return new Date(props.game.scheduled_at);
    }
    if (props.day) {
        return soonestStartOn(props.day);
    }
    const tomorrow = new Date();
    tomorrow.setDate(tomorrow.getDate() + 1);

    return soonestStartOn(dateValue(tomorrow));
}

function initialData() {
    const start = initialStart();
    const source = props.game ?? props.template;

    return {
        date: dateValue(start),
        time: `${String(start.getHours()).padStart(2, '0')}:${String(start.getMinutes()).padStart(2, '0')}`,
        duration_minutes: props.game?.duration_minutes ?? GAME_DEFAULT_DURATION_MINUTES,
        capacity: props.game?.capacity ?? GAME_DEFAULT_CAPACITY,
        description: source?.description ?? '',
        title: source?.title ?? '',
        visibility: source?.visibility ?? ('public' as Visibility),
    };
}

const form = useForm(initialData());
const failure = ref<string | null>(null);
/** A game started keeps its start, place and rules. */
const isLocked = computed(() => props.game !== undefined && !props.game.can.reschedule);
/** Its rules also stay once its room opened, which took them. */
const isRulesLocked = computed(() => props.game !== undefined && !props.game.can.edit_rules);
const place = reactive(props.game ? placeSettingsOf(props.game) : placeSettingsOf());

/** Minutes from now offered as quick starts. */
const SOON_MINUTES = 10;
const IN_AN_HOUR_MINUTES = 60;
/** Hour of the quick start "This evening", on the device's clock. */
const EVENING_HOUR = 20;

function setStart(start: Date): void {
    form.data.date = dateValue(start);
    form.data.time = `${String(start.getHours()).padStart(2, '0')}:${String(start.getMinutes()).padStart(2, '0')}`;
}

/** Sets the start `minutesFromNow` later, on the device's clock. */
function startIn(minutesFromNow: number): void {
    setStart(new Date(Date.now() + minutesFromNow * 60_000));
}

/** Sets the start to this evening at 20:00, or tomorrow evening once that time is past. */
function startThisEvening(): void {
    const start = new Date();
    start.setHours(EVENING_HOUR, 0, 0, 0);
    if (start.getTime() <= Date.now()) {
        start.setDate(start.getDate() + 1);
    }
    setStart(start);
}

const scheduledAt = computed(() => new Date(`${form.data.date}T${form.data.time}`));

const titleLanguage = computed<Locale>(() => props.preparation?.language ?? props.game?.language ?? 'en');
const titleWordGroups = computed<TitleWordGroup[]>(() => {
    if (props.preparation) {
        return props.preparation.wordGroups;
    }
    if (props.game?.word_groups) {
        return props.game.word_groups.map((wordGroup) => ({
            name: wordGroup.name,
            wordsCount: wordGroup.words_count ?? 0,
        }));
    }

    return [];
});
const autoTitle = computed(() => generateGameTitle(titleLanguage.value, scheduledAt.value, titleWordGroups.value));

/** When no other player is registered before the game starts, its start and duration change in place. */
const canChangeDateInPlace = computed(() => props.game !== undefined && !isLocked.value && props.game.players_count <= 1);
/** A game edited is rescheduled when its start or duration changes while other players are registered, until it starts. */
const changesDates = computed(
    () =>
        props.game !== undefined &&
        !isLocked.value &&
        !canChangeDateInPlace.value &&
        (scheduledAt.value.getTime() !== new Date(props.game.scheduled_at).getTime() || Number(form.data.duration_minutes) !== props.game.duration_minutes),
);
watch(changesDates, (changes) => (isRescheduling.value = changes), { immediate: true });

/** A game edited keeps a seat for each player registered; Telephone requires 3+, Impostor requires 4+. */
const modeMinCapacity = computed(() => {
    if (place.mode === 'codenames') {
        return GAME_CODENAMES_MIN_CAPACITY;
    }
    if (place.mode === 'chameleon') {
        return GAME_CHAMELEON_MIN_CAPACITY;
    }
    if (place.mode === 'intercept') {
        return GAME_INTERCEPT_MIN_CAPACITY;
    }
    if (place.mode === 'impostor') {
        return GAME_IMPOSTOR_MIN_CAPACITY;
    }
    if (place.mode === 'telephone') {
        return GAME_TELEPHONE_MIN_CAPACITY;
    }

    return GAME_MIN_CAPACITY;
});
const minCapacity = computed(() =>
    props.game && !changesDates.value ? Math.max(modeMinCapacity.value, props.game.players_count) : modeMinCapacity.value,
);
watch(
    () => place.mode,
    () => {
        if (Number(form.data.capacity) < modeMinCapacity.value) {
            form.data.capacity = modeMinCapacity.value;
        }
    },
);

watch(form.isProcessing, (processing) => {
    isProcessing.value = processing;
});

const minDate = computed(() => dateValue(new Date()));
const maxDate = computed(() => {
    const max = new Date();
    max.setMonth(max.getMonth() + GAME_MAX_MONTHS_AHEAD);

    return dateValue(max);
});
/** Durations offered, with the edited or former game's own when it is not among them. */
const durations = computed(() =>
    [...new Set([...GAME_DURATIONS_MINUTES, form.data.duration_minutes])].sort((a, b) => a - b),
);

async function submit(): Promise<void> {
    failure.value = null;
    const base = props.game;
    const details: GameDetailsPayload = props.onlySection && base
        ? {
              title: props.onlySection === 'details' ? form.data.title : base.title,
              visibility: props.onlySection === 'details' ? form.data.visibility : base.visibility,
              capacity: props.onlySection === 'rules' ? Number(form.data.capacity) : base.capacity,
              description: props.onlySection === 'details' ? form.data.description : (base.description ?? ''),
              ...placePayload(props.onlySection === 'rules' ? place : placeSettingsOf(base)),
          }
        : {
              title: form.data.title,
              visibility: form.data.visibility,
              capacity: Number(form.data.capacity),
              description: form.data.description,
              ...placePayload(place),
          };
    const wasRescheduled = changesDates.value;
    try {
        await form.submit(async () => {
            if (props.game && !wasRescheduled) {
                const scheduleUpdate = isLocked.value
                    ? { duration_minutes: Number(form.data.duration_minutes) }
                    : canChangeDateInPlace.value && (!props.onlySection || props.onlySection === 'schedule')
                      ? {
                            scheduled_at: scheduledAt.value.toISOString(),
                            duration_minutes: Number(form.data.duration_minutes),
                            timezone,
                        }
                      : {};
                emit('saved', await updateGame(props.game.id, { ...details, ...scheduleUpdate }), false);

                return;
            }
            const payload = {
                ...details,
                scheduled_at: scheduledAt.value.toISOString(),
                duration_minutes: Number(form.data.duration_minutes),
                timezone,
            };
            const game = props.game
                ? await rescheduleGame(props.game.id, payload)
                : await planGame({
                      ...payload,
                      language: props.preparation!.language,
                      word_group_ids: props.preparation!.wordGroups.map((wordGroup) => wordGroup.id),
                  });
            emit('saved', game, wasRescheduled);
        });
    } catch (error) {
        if (props.step !== undefined) {
            const errorStep = firstErrorStep(form.errors.value);
            if (errorStep !== null) {
                emit('stepError', errorStep);
            }
        }
        failure.value = isAxiosError(error) && error.response?.status === 403 && error.response.data?.message
            ? String(error.response.data.message)
            : t('games.form.failed');
    }
}

function firstErrorStep(errors: Partial<Record<string, string>>): 1 | 2 | 3 | 4 | 5 | null {
    if (errors.mode) {
        return 1;
    }
    if (errors.capacity || errors.turn_seconds || errors.description_seconds || errors.max_chain_steps || errors.impostor_laps || errors.voting_seconds || errors.guessing_seconds || errors.intercept_rounds || errors.intercept_clues_count || errors.intercept_max_guesses || errors.intercept_clue_reveal_mode || errors.intercept_guessers_per_team || errors.word_choices || errors.choosing_seconds || errors.revealed_letters || errors.score_threshold) {
        return 2;
    }
    if (errors.word_group_ids) {
        return 3;
    }
    if (errors.scheduled_at || errors.duration_minutes) {
        return 4;
    }
    if (errors.title || errors.visibility || errors.description) {
        return 5;
    }

    return null;
}

const inputClass =
    'mt-1 block w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 py-2 text-sm text-zinc-900 dark:text-zinc-100 shadow-xs focus:border-brand-500 dark:focus:border-brand-400 focus:ring-1 focus:ring-brand-500 dark:focus:ring-brand-400 focus:outline-none aria-invalid:border-red-500';
const groupCardClass =
    'divide-y divide-zinc-200/80 overflow-hidden rounded-xl border border-zinc-200 bg-zinc-50/60 dark:divide-zinc-800 dark:border-zinc-800 dark:bg-zinc-950/40';
const stepButtonClass =
    'inline-flex size-9 items-center justify-center text-zinc-600 transition-colors duration-150 hover:bg-zinc-100 active:scale-[0.97] disabled:cursor-default disabled:opacity-40 disabled:hover:bg-transparent dark:text-zinc-300 dark:hover:bg-zinc-800 dark:disabled:hover:bg-transparent focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400';

function changeCapacity(delta: number): void {
    const next = Math.min(GAME_MAX_CAPACITY, Math.max(minCapacity.value, Number(form.data.capacity) + delta));
    form.data.capacity = next;
}
</script>

<template>
    <form :id="formId" class="space-y-6 text-zinc-900 dark:text-zinc-100" novalidate @submit.prevent="submit">
        <template v-if="step !== undefined">
            <div v-show="step === 1">
                <GameRulesFields v-model="place" :errors="form.errors.value" :is-mode-locked="props.game !== undefined" section="mode" />
            </div>

            <div v-show="step === 2" class="space-y-5">
                <GameRulesFields v-model="place" :errors="form.errors.value" section="settings" />
                <div class="space-y-2">
                    <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.capacity') }}</h3>
                    <div :class="groupCardClass">
                        <div class="p-4">
                            <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                                <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.maxPlayers') }}</span>
                                <div
                                    role="group"
                                    :aria-label="$t('games.form.maxPlayers')"
                                    class="inline-flex shrink-0 self-start overflow-hidden rounded-lg border border-zinc-300 bg-white dark:border-zinc-700 dark:bg-zinc-900 sm:self-auto"
                                >
                                    <button
                                        type="button"
                                        :class="stepButtonClass"
                                        :aria-label="$t('games.form.lowerCapacity')"
                                        :disabled="form.data.capacity <= minCapacity"
                                        @click="changeCapacity(-1)"
                                    >
                                        <AppIcon name="minus" />
                                    </button>
                                    <span
                                        class="flex min-w-16 items-center justify-center border-x border-zinc-200 px-3 py-1 text-center text-sm text-zinc-700 tabular-nums dark:border-zinc-800 dark:text-zinc-200"
                                        aria-live="polite"
                                    >
                                        {{ form.data.capacity }}
                                    </span>
                                    <button
                                        type="button"
                                        :class="stepButtonClass"
                                        :aria-label="$t('games.form.raiseCapacity')"
                                        :disabled="form.data.capacity >= GAME_MAX_CAPACITY"
                                        @click="changeCapacity(1)"
                                    >
                                        <AppIcon name="plus" />
                                    </button>
                                </div>
                            </div>
                            <p v-if="form.errors.value.capacity" id="game-capacity-error" class="mt-2 text-sm text-red-600 dark:text-red-400">
                                {{ form.errors.value.capacity }}
                            </p>
                        </div>
                    </div>
                </div>
            </div>

            <div v-show="step === 3">
                <slot name="groups" />
            </div>
        </template>

        <template v-else-if="!onlySection || onlySection === 'rules'">
            <GameFormSection id="game-form-rules" :title="$t('games.form.sections.rules')" :is-locked="isRulesLocked">
                <GameRulesFields v-model="place" :errors="form.errors.value" :is-mode-locked="props.game !== undefined" />
            </GameFormSection>
            <div class="space-y-2">
                <h3 class="text-sm font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.capacity') }}</h3>
                <div :class="groupCardClass">
                    <div class="p-4">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-4">
                            <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $t('games.form.maxPlayers') }}</span>
                            <div
                                role="group"
                                :aria-label="$t('games.form.maxPlayers')"
                                class="inline-flex shrink-0 self-start overflow-hidden rounded-lg border border-zinc-300 bg-white dark:border-zinc-700 dark:bg-zinc-900 sm:self-auto"
                            >
                                <button
                                    type="button"
                                    :class="stepButtonClass"
                                    :aria-label="$t('games.form.lowerCapacity')"
                                    :disabled="form.data.capacity <= minCapacity"
                                    @click="changeCapacity(-1)"
                                >
                                    <AppIcon name="minus" />
                                </button>
                                <span
                                    class="flex min-w-16 items-center justify-center border-x border-zinc-200 px-3 py-1 text-center text-sm text-zinc-700 tabular-nums dark:border-zinc-800 dark:text-zinc-200"
                                    aria-live="polite"
                                >
                                    {{ form.data.capacity }}
                                </span>
                                <button
                                    type="button"
                                    :class="stepButtonClass"
                                    :aria-label="$t('games.form.raiseCapacity')"
                                    :disabled="form.data.capacity >= GAME_MAX_CAPACITY"
                                    @click="changeCapacity(1)"
                                >
                                    <AppIcon name="plus" />
                                </button>
                            </div>
                        </div>
                        <p v-if="form.errors.value.capacity" id="game-capacity-error" class="mt-2 text-sm text-red-600 dark:text-red-400">
                            {{ form.errors.value.capacity }}
                        </p>
                    </div>
                </div>
            </div>
        </template>

        <div v-show="onlySection ? onlySection === 'schedule' : (step === undefined || step === 4)">
        <GameFormSection id="game-form-schedule" :title="$t('games.form.sections.schedule')">
            <fieldset :disabled="isLocked" class="grid grid-cols-2 gap-3" :class="{ 'opacity-60': isLocked }">
                <div>
                    <label for="game-date" class="block text-sm font-medium">{{ $t('games.form.date') }}</label>
                    <input
                        id="game-date"
                        v-model="form.data.date"
                        type="date"
                        required
                        :min="minDate"
                        :max="maxDate"
                        :class="inputClass"
                        :aria-invalid="form.errors.value.scheduled_at ? true : undefined"
                        aria-describedby="game-date-error game-timezone"
                    />
                </div>
                <div>
                    <label for="game-time" class="block text-sm font-medium">{{ $t('games.form.time') }}</label>
                    <input
                        id="game-time"
                        v-model="form.data.time"
                        type="time"
                        required
                        :class="inputClass"
                        :aria-invalid="form.errors.value.scheduled_at ? true : undefined"
                        aria-describedby="game-date-error game-timezone"
                    />
                </div>
            </fieldset>
            <div class="-mt-2 flex flex-wrap items-center justify-between gap-2">
                <p id="game-timezone" class="text-sm text-zinc-500 dark:text-zinc-400">
                    {{ $t('games.form.timezone', { zone: timeZoneCity(timezone) }) }}
                </p>
                <div v-if="!isLocked" class="ml-auto flex flex-wrap justify-end gap-1.5">
                    <button type="button" :class="listPillClass(false)" @click="startIn(0)">
                        {{ $t('games.form.rightNow') }}
                    </button>
                    <button type="button" :class="listPillClass(false)" @click="startIn(SOON_MINUTES)">
                        {{ $t('games.form.inMinutes', { n: SOON_MINUTES }) }}
                    </button>
                    <button type="button" :class="listPillClass(false)" @click="startIn(IN_AN_HOUR_MINUTES)">
                        {{ $t('games.form.inAnHour') }}
                    </button>
                    <button type="button" :class="listPillClass(false)" @click="startThisEvening">
                        {{ $t('games.form.thisEvening') }}
                    </button>
                </div>
            </div>
            <p v-if="form.errors.value.scheduled_at" id="game-date-error" class="-mt-2 text-sm text-red-600 dark:text-red-400">
                {{ form.errors.value.scheduled_at }}
            </p>

            <div class="sm:max-w-xs">
                <label for="game-duration" class="block text-sm font-medium">{{ $t('games.form.duration') }}</label>
                <select id="game-duration" v-model.number="form.data.duration_minutes" :class="inputClass">
                    <option v-for="minutes in durations" :key="minutes" :value="minutes">{{ formatDuration(minutes) }}</option>
                </select>
            </div>
            <p v-if="form.errors.value.duration_minutes" id="game-duration-error" class="-mt-2 text-sm text-red-600 dark:text-red-400">
                {{ form.errors.value.duration_minutes }}
            </p>
        </GameFormSection>
        </div>

        <div v-show="onlySection ? onlySection === 'details' : (step === undefined || step === 5)">
        <GameFormSection id="game-form-details" :title="$t('games.form.sections.details')">
            <div>
                <label for="game-title" class="block text-sm font-medium">{{ $t('games.form.gameTitle') }}</label>
                <input
                    id="game-title"
                    v-model="form.data.title"
                    type="text"
                    :maxlength="GAME_TITLE_MAX_LENGTH"
                    :placeholder="autoTitle"
                    :class="inputClass"
                    :aria-invalid="form.errors.value.title ? true : undefined"
                    aria-describedby="game-title-hint game-title-error"
                />
                <p id="game-title-hint" class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ $t('games.form.gameTitleHint') }}</p>
                <p v-if="form.errors.value.title" id="game-title-error" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ form.errors.value.title }}</p>
            </div>
            <VisibilityField
                v-model="form.data.visibility"
                :error="form.errors.value.visibility"
                :descriptions="{ public: $t('games.form.visibility.public'), private: $t('games.form.visibility.private') }"
            />
            <div>
                <label for="game-description" class="block text-sm font-medium">{{ $t('games.form.description') }}</label>
                <textarea
                    id="game-description"
                    v-model="form.data.description"
                    rows="3"
                    :maxlength="GAME_DESCRIPTION_MAX_LENGTH"
                    :placeholder="$t('games.form.descriptionPlaceholder')"
                    :class="[inputClass, 'resize-y']"
                    :aria-invalid="form.errors.value.description ? true : undefined"
                    aria-describedby="game-description-error"
                ></textarea>
                <p v-if="form.errors.value.description" id="game-description-error" class="mt-1 text-sm text-red-600 dark:text-red-400">
                    {{ form.errors.value.description }}
                </p>
            </div>
        </GameFormSection>
        </div>

        <p v-if="form.errors.value.word_group_ids" role="alert" class="text-red-600 dark:text-red-400">{{ form.errors.value.word_group_ids }}</p>
        <p v-if="failure" role="alert" class="text-red-600 dark:text-red-400">{{ failure }}</p>
    </form>
</template>
