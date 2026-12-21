<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { planGame, rescheduleGame, updateGame, type GameDetailsPayload } from '@/api/games';
import GameFormSection from '@/components/GameFormSection.vue';
import GameLocationFields from '@/components/GameLocationFields.vue';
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
    GAME_IMPOSTOR_MIN_CAPACITY,
    GAME_MAX_CAPACITY,
    GAME_MAX_MONTHS_AHEAD,
    GAME_MIN_CAPACITY,
    GAME_TELEPHONE_MIN_CAPACITY,
    GAME_TITLE_MAX_LENGTH,
    placePayload,
    placeSettingsOf,
    timeZoneCity,
} from '@/lib/games';
import type { Game, Locale, Visibility } from '@/types/models';

/**
 * Form planning a prepared game (`preparation`: its language and groups; `template`: a former game planned again, whose
 * title, visibility and text fill the form, the rest starting from the defaults; `day`: the day it is planned on by default,
 * `YYYY-MM-DD`), with where it is played and how its words are exported (`GameLocationFields`, `GameRulesFields`), or
 * editing a game (`game`) on its management page: its details, place, link and rules are saved on it, unless its start
 * or duration changes, which reschedules it (the new game replaces it with the same groups, without the link, its
 * players being told; `rescheduling` tells the parent meanwhile). Once the game has started, its start, place and
 * rules are disabled: its details, seats, link and duration still change (a longer or shorter game, never
 * rescheduled). The date and time are those of the device, whose time zone the game keeps. Emits the game saved, and
 * whether it was rescheduled. It goes inside the parent's white panel, its sections set apart by thin lines
 * (`GameFormSection`); its buttons belong to the parent, which places them at the bottom of that panel and ties them to
 * the form with `formId`; `processing` tells it while the game is saved. The fields start from their values when the
 * form is mounted.
 */
const isProcessing = defineModel<boolean>('processing', { default: false });
const isRescheduling = defineModel<boolean>('rescheduling', { default: false });

const props = defineProps<{
    formId: string;
    preparation?: { language: Locale; wordGroups: { id: string; name: string; wordsCount: number }[] };
    template?: Game;
    day?: string;
    game?: Game;
}>();

const emit = defineEmits<{ saved: [game: Game, wasRescheduled: boolean] }>();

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
/** Its place and rules also stay once its room on Gribouille opened, which took them. */
const isRulesLocked = computed(() => props.game !== undefined && !props.game.can.edit_rules);
const place = reactive(props.game ? placeSettingsOf(props.game, true) : placeSettingsOf());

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

/** A game edited is rescheduled when its start or duration changes, until it starts. */
const changesDates = computed(
    () =>
        props.game !== undefined &&
        !isLocked.value &&
        (scheduledAt.value.getTime() !== new Date(props.game.scheduled_at).getTime() || Number(form.data.duration_minutes) !== props.game.duration_minutes),
);
watch(changesDates, (changes) => (isRescheduling.value = changes), { immediate: true });

/** A game edited keeps a seat for each player registered; Telephone requires 3+, Impostor requires 4+. */
const modeMinCapacity = computed(() => {
    if (place.location !== 'gribouille') {
        return GAME_MIN_CAPACITY;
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
    () => [place.location, place.mode] as const,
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
    const details: GameDetailsPayload = {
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
                emit('saved', await updateGame(props.game.id, isLocked.value ? { ...details, duration_minutes: Number(form.data.duration_minutes) } : details), false);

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
        failure.value = isAxiosError(error) && error.response?.status === 403 && error.response.data?.message
            ? String(error.response.data.message)
            : t('games.form.failed');
    }
}

const inputClass =
    'mt-1 block w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 py-2 text-sm text-zinc-900 dark:text-zinc-100 shadow-xs focus:border-brand-500 dark:focus:border-brand-400 focus:ring-1 focus:ring-brand-500 dark:focus:ring-brand-400 focus:outline-none aria-invalid:border-red-500';
</script>

<template>
    <form :id="formId" class="space-y-6 text-zinc-900 dark:text-zinc-100" novalidate @submit.prevent="submit">
        <GameFormSection id="game-form-details" :title="$t('games.form.sections.details')">
            <div>
                <label for="game-title" class="block text-sm font-medium">{{ $t('games.form.gameTitle') }}</label>
                <input
                    id="game-title"
                    v-model="form.data.title"
                    type="text"
                    :maxlength="GAME_TITLE_MAX_LENGTH"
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

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label for="game-duration" class="block text-sm font-medium">{{ $t('games.form.duration') }}</label>
                    <select id="game-duration" v-model.number="form.data.duration_minutes" :class="inputClass">
                        <option v-for="minutes in durations" :key="minutes" :value="minutes">{{ formatDuration(minutes) }}</option>
                    </select>
                </div>
                <div>
                    <label for="game-capacity" class="block text-sm font-medium">{{ $t('games.form.capacity') }}</label>
                    <input
                        id="game-capacity"
                        v-model.number="form.data.capacity"
                        type="number"
                        inputmode="numeric"
                        required
                        :min="minCapacity"
                        :max="GAME_MAX_CAPACITY"
                        :class="inputClass"
                        :aria-invalid="form.errors.value.capacity ? true : undefined"
                        aria-describedby="game-capacity-hint game-capacity-error"
                    />
                </div>
            </div>
            <p id="game-capacity-hint" class="-mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                {{ $t('games.form.capacityHint', { max: GAME_MAX_CAPACITY }) }}
            </p>
            <p v-if="form.errors.value.capacity || form.errors.value.duration_minutes" id="game-capacity-error" class="-mt-2 text-sm text-red-600 dark:text-red-400">
                {{ form.errors.value.capacity ?? form.errors.value.duration_minutes }}
            </p>
        </GameFormSection>

        <GameFormSection id="game-form-location" :title="$t('games.form.sections.location')">
            <GameLocationFields v-model="place" :errors="form.errors.value" :is-location-locked="isRulesLocked" :is-editing="game !== undefined" />
        </GameFormSection>

        <GameFormSection id="game-form-rules" :title="$t('games.form.sections.rules')" :is-locked="isRulesLocked">
            <GameRulesFields v-model="place" :errors="form.errors.value" />
        </GameFormSection>

        <p v-if="form.errors.value.word_group_ids" role="alert" class="text-red-600 dark:text-red-400">{{ form.errors.value.word_group_ids }}</p>
        <p v-if="failure" role="alert" class="text-red-600 dark:text-red-400">{{ failure }}</p>
    </form>
</template>
