<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { planGame, rescheduleGame, updateGame, type GameDetailsPayload } from '@/api/games';
import FormField from '@/components/FormField.vue';
import VisibilityField from '@/components/VisibilityField.vue';
import { useForm } from '@/composables/useForm';
import { useAuthStore } from '@/stores/auth';
import {
    deviceTimeZone,
    formatDuration,
    GAME_DEFAULT_CAPACITY,
    GAME_DEFAULT_DURATION_MINUTES,
    GAME_DESCRIPTION_MAX_LENGTH,
    GAME_DURATIONS_MINUTES,
    GAME_MAX_CAPACITY,
    GAME_MAX_MONTHS_AHEAD,
    GAME_MIN_CAPACITY,
    gameTitleFromWordGroups,
    timeZoneCity,
} from '@/lib/games';
import type { Game, Locale, Visibility } from '@/types/models';

/**
 * Form planning a prepared game (`preparation`: its language and groups, whose names make the title offered; `template`:
 * a former game planned again, whose details fill the form, a week from now; `day`: the day it is planned on
 * by default, `YYYY-MM-DD`), or
 * editing a game (`game`): its details are saved on it, unless its start or duration changes, which reschedules it (the
 * new game replaces it with the same groups, its players being told; `rescheduling` tells the parent meanwhile). The
 * date and time are those of the device, whose time zone the game keeps. Emits the game saved, and whether it was
 * rescheduled. Its buttons belong to the parent, which places them where it wants and ties them to the form with
 * `formId`; `processing` tells it while the game is saved. The fields start from their values when the form is mounted.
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
const auth = useAuthStore();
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
 * The day asked (`day`), a week from now for a game planned again, or tomorrow by default, at the time offered by
 * `soonestStartOn`; a game edited starts from its own start.
 */
function initialStart(): Date {
    if (props.game) {
        return new Date(props.game.scheduled_at);
    }
    if (props.template) {
        const inAWeek = new Date();
        inAWeek.setDate(inAWeek.getDate() + 7);

        return soonestStartOn(dateValue(inAWeek));
    }
    if (props.day) {
        return soonestStartOn(props.day);
    }
    const tomorrow = new Date();
    tomorrow.setDate(tomorrow.getDate() + 1);

    return soonestStartOn(dateValue(tomorrow));
}

/**
 * Title offered to a planned game, which the organizer keeps or replaces: made of its groups' names, or "{user}'s
 * game" without groups.
 */
const offeredTitle = computed(
    () => gameTitleFromWordGroups(props.preparation?.wordGroups ?? []) ?? t('games.form.defaultTitle', { user: auth.user?.name ?? '' }),
);

/** Selects the offered title when the field gets the focus, so that typing replaces it. */
function selectOfferedTitle(event: FocusEvent): void {
    const input = event.target as HTMLInputElement;
    if (!props.game && !props.template && input.value === offeredTitle.value) {
        input.select();
    }
}

function initialData() {
    const start = initialStart();
    const source = props.game ?? props.template;

    return {
        date: dateValue(start),
        time: `${String(start.getHours()).padStart(2, '0')}:${String(start.getMinutes()).padStart(2, '0')}`,
        duration_minutes: source?.duration_minutes ?? GAME_DEFAULT_DURATION_MINUTES,
        capacity: source?.capacity ?? GAME_DEFAULT_CAPACITY,
        description: source?.description ?? '',
        title: source?.title ?? offeredTitle.value,
        visibility: source?.visibility ?? ('public' as Visibility),
    };
}

const form = useForm(initialData());
const failure = ref<string | null>(null);

/** The offered title follows the groups added or taken out, until the organizer changes it (or a former game gives it). */
watch(offeredTitle, (title, previousTitle) => {
    if (!props.game && !props.template && form.data.title === previousTitle) {
        form.data.title = title;
    }
});

const scheduledAt = computed(() => new Date(`${form.data.date}T${form.data.time}`));

/** A game edited is rescheduled when its start or duration changes. */
const changesDates = computed(
    () =>
        props.game !== undefined &&
        (scheduledAt.value.getTime() !== new Date(props.game.scheduled_at).getTime() || Number(form.data.duration_minutes) !== props.game.duration_minutes),
);
watch(changesDates, (changes) => (isRescheduling.value = changes), { immediate: true });

/** A game edited keeps a seat for each player registered; a rescheduled one starts without them. */
const minCapacity = computed(() => (props.game && !changesDates.value ? Math.max(GAME_MIN_CAPACITY, props.game.players_count) : GAME_MIN_CAPACITY));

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
    };
    const wasRescheduled = changesDates.value;
    try {
        await form.submit(async () => {
            if (props.game && !wasRescheduled) {
                emit('saved', await updateGame(props.game.id, details), false);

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
    <form :id="formId" class="space-y-4 text-zinc-900 dark:text-zinc-100" novalidate @submit.prevent="submit">
        <FormField
            id="game-title"
            v-model="form.data.title"
            :label="$t('games.form.gameTitle')"
            :hint="$t('games.form.gameTitleHint')"
            :error="form.errors.value.title"
            required
            @focusin="selectOfferedTitle"
        />
        <VisibilityField
            v-model="form.data.visibility"
            :error="form.errors.value.visibility"
            :descriptions="{ public: $t('games.form.visibility.public'), private: $t('games.form.visibility.private') }"
        />

        <div class="grid grid-cols-2 gap-3">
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
        </div>
        <p id="game-timezone" class="-mt-2 text-sm text-zinc-500 dark:text-zinc-400">
            {{ $t('games.form.timezone', { zone: timeZoneCity(timezone) }) }}
        </p>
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

        <p v-if="form.errors.value.word_group_ids" role="alert" class="text-red-600 dark:text-red-400">{{ form.errors.value.word_group_ids }}</p>
        <p v-if="failure" role="alert" class="text-red-600 dark:text-red-400">{{ failure }}</p>
    </form>
</template>
