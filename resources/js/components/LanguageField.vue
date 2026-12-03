<script setup lang="ts">
import { CONTENT_LOCALES } from '@/lib/contentLanguage';
import type { FavoriteKind, Locale } from '@/types/models';

/**
 * Language of the content of a group (its words) or of a collection (its groups), in the creation forms only:
 * it cannot be changed afterwards. Without `kind`, `legend` and `hint` give its texts (e.g. a prepared game).
 */
defineProps<{
    kind?: FavoriteKind;
    legend?: string;
    hint?: string;
    error?: string;
}>();

const model = defineModel<Locale>({ required: true });
</script>

<template>
    <fieldset>
        <legend class="text-sm font-medium">
            {{ legend ?? (kind === 'word-groups' ? $t('languages.field.wordGroup') : $t('languages.field.groupCollection')) }}
        </legend>
        <p class="text-sm text-zinc-500 dark:text-zinc-400">
            {{ hint ?? (kind === 'word-groups' ? $t('languages.field.wordGroupHint') : $t('languages.field.groupCollectionHint')) }}
        </p>
        <div
            class="mt-2 grid grid-cols-3 divide-x divide-zinc-300 dark:divide-zinc-700 overflow-hidden rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900"
        >
            <label
                v-for="language in CONTENT_LOCALES"
                :key="language"
                class="relative flex cursor-pointer flex-col items-center gap-0.5 px-2 py-2.5 text-zinc-900 dark:text-zinc-100 transition hover:bg-zinc-50 dark:hover:bg-zinc-800 has-checked:bg-brand-600 has-checked:text-white dark:has-checked:bg-brand-600 has-focus-visible:outline-2 has-focus-visible:-outline-offset-4 has-focus-visible:outline-brand-600 dark:has-focus-visible:outline-brand-400 has-checked:has-focus-visible:outline-white"
            >
                <input v-model="model" type="radio" :value="language" class="sr-only" />
                <span aria-hidden="true" class="text-sm font-semibold tracking-wide">{{ $t(`languages.codes.${language}`) }}</span>
                <span class="text-xs opacity-80">{{ $t(`languages.names.${language}`) }}</span>
            </label>
        </div>
        <p v-if="error" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ error }}</p>
    </fieldset>
</template>
