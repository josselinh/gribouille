<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { planGame, rescheduleGame, type GamePayload } from '@/api/games';
import FormField from '@/components/FormField.vue';
import ModalDialog from '@/components/ModalDialog.vue';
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
    timeZoneCity,
} from '@/lib/games';
import type { Game, Locale, Visibility } from '@/types/models';

/**
 * Dialog planning a prepared game (`preparation`: its language and groups; the dialog asks its title and visibility),
 * or rescheduling a game (`game`: the new one replaces it with the same title, visibility and groups, its players being
 * told). The date and time are those of the device, whose time zone the game keeps. Emits the game planned.
 */
const isOpen = defineModel<boolean>('open', { required: true });

const props = defineProps<{
    preparation?: { language: Locale; wordGroupIds: string[] };
    game?: Game;
}>();

const emit = defineEmits<{ saved: [game: Game] }>();

const { t } = useI18n();
const auth = useAuthStore();
const timezone = deviceTimeZone();

/** A date input's value (`YYYY-MM-DD`) in the device's time zone. */
function dateValue(date: Date): string {
    const pad = (value: number) => String(value).padStart(2, '0');

    return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`;
}

/** Tomorrow at 20:00 by default; a rescheduled game keeps its time, a week later. */
function initialStart(): Date {
    if (props.game) {
        const start = new Date(props.game.scheduled_at);
        start.setDate(start.getDate() + 7);

        return start;
    }
    const start = new Date();
    start.setDate(start.getDate() + 1);
    start.setHours(20, 0, 0, 0);

    return start;
}

/** Title offered to a planned game, "{user}'s game", which the organizer keeps or replaces. */
const defaultTitle = computed(() => t('games.form.defaultTitle', { user: auth.user?.name ?? '' }));

/** Selects the offered title when the field gets the focus, so that typing replaces it. */
function selectDefaultTitle(event: FocusEvent): void {
    const input = event.target as HTMLInputElement;
    if (input.value === defaultTitle.value) {
        input.select();
    }
}

function initialData() {
    const start = initialStart();

    return {
        date: dateValue(start),
        time: `${String(start.getHours()).padStart(2, '0')}:${String(start.getMinutes()).padStart(2, '0')}`,
        duration_minutes: props.game?.duration_minutes ?? GAME_DEFAULT_DURATION_MINUTES,
        capacity: props.game?.capacity ?? GAME_DEFAULT_CAPACITY,
        description: props.game?.description ?? '',
        title: defaultTitle.value,
        visibility: 'public' as Visibility,
    };
}

const form = useForm(initialData());
const failure = ref<string | null>(null);

watch(isOpen, (open) => {
    if (open) {
        Object.assign(form.data, initialData());
        form.errors.value = {};
        failure.value = null;
    }
});

const minDate = computed(() => dateValue(new Date()));
const maxDate = computed(() => {
    const max = new Date();
    max.setMonth(max.getMonth() + GAME_MAX_MONTHS_AHEAD);

    return dateValue(max);
});
/** Durations offered, with the rescheduled game's own when it is not among them. */
const durations = computed(() =>
    [...new Set([...GAME_DURATIONS_MINUTES, form.data.duration_minutes])].sort((a, b) => a - b),
);

async function submit(): Promise<void> {
    failure.value = null;
    const payload: GamePayload = {
        scheduled_at: new Date(`${form.data.date}T${form.data.time}`).toISOString(),
        duration_minutes: Number(form.data.duration_minutes),
        capacity: Number(form.data.capacity),
        timezone,
        description: form.data.description,
    };
    try {
        await form.submit(async () => {
            const game = props.game
                ? await rescheduleGame(props.game.id, payload)
                : await planGame({
                      ...payload,
                      title: form.data.title,
                      visibility: form.data.visibility,
                      language: props.preparation!.language,
                      word_group_ids: props.preparation!.wordGroupIds,
                  });
            isOpen.value = false;
            emit('saved', game);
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
    <ModalDialog v-model:open="isOpen" :title="game ? $t('games.form.title.reschedule') : $t('games.form.title.schedule')" :is-dismissible="!form.isProcessing.value">
        <form id="game-form" class="space-y-4 text-zinc-900 dark:text-zinc-100" novalidate @submit.prevent="submit">
            <p v-if="game" class="text-zinc-600 dark:text-zinc-400">{{ $t('games.form.rescheduleNotice') }}</p>
            <template v-else>
                <FormField
                    id="game-title"
                    v-model="form.data.title"
                    :label="$t('games.form.gameTitle')"
                    :hint="$t('games.form.gameTitleHint')"
                    :error="form.errors.value.title"
                    required
                    @focusin="selectDefaultTitle"
                />
                <VisibilityField
                    v-model="form.data.visibility"
                    :error="form.errors.value.visibility"
                    :descriptions="{ public: $t('games.form.visibility.public'), private: $t('games.form.visibility.private') }"
                />
            </template>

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
                        :min="GAME_MIN_CAPACITY"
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

        <template #actions>
            <button
                type="button"
                :disabled="form.isProcessing.value"
                class="w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-4 py-2.5 text-sm font-medium text-zinc-900 dark:text-zinc-100 hover:bg-zinc-50 dark:hover:bg-zinc-800 disabled:opacity-60 sm:w-auto sm:py-2"
                @click="isOpen = false"
            >
                {{ $t('common.cancel') }}
            </button>
            <button
                type="submit"
                form="game-form"
                :disabled="form.isProcessing.value"
                class="w-full rounded-lg bg-brand-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-brand-700 disabled:opacity-60 sm:w-auto sm:py-2"
            >
                {{ form.isProcessing.value ? $t('games.form.processing') : game ? $t('games.form.submit.reschedule') : $t('games.form.submit.schedule') }}
            </button>
        </template>
    </ModalDialog>
</template>
