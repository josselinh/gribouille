<script setup lang="ts">
import { computed, watch } from 'vue';
import { GAME_LINK_OPENS_MINUTES_BEFORE, type GamePlaceSettings } from '@/lib/games';
import { intlLocale } from '@/lib/i18n';
import { SKRIBBL_MAX_CHARACTERS } from '@/lib/wordExport';
import type { GameLocation } from '@/types/models';

/**
 * Where a game is played, changed until it starts (`isLocationLocked` once started): here, on Gribouille (not
 * available yet, shown "Soon"), on Skribbl.io or elsewhere; then the link of its room, optional, which still changes
 * once the game has started. Another place empties the link, made for the former one, and choosing Skribbl.io turns
 * on its limit of characters (see GameRulesFields).
 */
defineProps<{
    errors: Partial<Record<string, string>>;
    isLocationLocked?: boolean;
    /** Editing a game: tells that the place changes until it starts. */
    isEditing?: boolean;
}>();

const settings = defineModel<GamePlaceSettings>({ required: true });

const locations: { value: GameLocation; isAvailable: boolean }[] = [
    { value: 'gribouille', isAvailable: false },
    { value: 'skribbl', isAvailable: true },
    { value: 'other', isAvailable: true },
];

const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));

/** Skribbl.io always limits the characters, within its own limit, offered at first. */
watch(
    () => settings.value.location,
    (location) => {
        settings.value.room_url = '';
        if (location === 'skribbl') {
            settings.value.limits_characters = true;
            settings.value.max_characters = SKRIBBL_MAX_CHARACTERS;
        }
    },
);

const inputClass =
    'block rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 py-2 text-sm text-zinc-900 dark:text-zinc-100 shadow-xs focus:border-brand-500 dark:focus:border-brand-400 focus:ring-1 focus:ring-brand-500 dark:focus:ring-brand-400 focus:outline-none aria-invalid:border-red-500 disabled:opacity-60';
const errorClass = 'mt-1 text-sm text-red-600 dark:text-red-400';
</script>

<template>
    <fieldset :disabled="isLocationLocked" :class="{ 'opacity-60': isLocationLocked }">
        <legend class="sr-only">{{ $t('games.form.location.legend') }}</legend>
        <p v-if="isEditing" class="text-sm text-zinc-500 dark:text-zinc-400">{{ $t('games.form.location.help') }}</p>
        <div class="grid gap-2" :class="{ 'mt-2': isEditing }">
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
</template>
