<script setup lang="ts">
import { computed } from 'vue';
import type { InterfaceLocale } from '@/types/models';

/**
 * Content of a language's choice in the appearance menu, the height of the themes' and styles' pictures: a word to draw
 * in that language, in the style's display font, then the language's code over a bar in colours taken from flags
 * associated with it, and its name (slot). Not a flag, a language not being a country; the words and codes are not
 * translated, each staying in its own language.
 */
const props = defineProps<{
    locale: InterfaceLocale;
}>();

const MARKS: Record<InterfaceLocale, { word: string; code: string; colors: string[] }> = {
    en: { word: 'Cat', code: 'EN', colors: ['#012169', '#c8102e'] },
    fr: { word: 'Chat', code: 'FR', colors: ['#0055a4', '#ffffff', '#ef4135'] },
    de: { word: 'Katze', code: 'DE', colors: ['#000000', '#dd0000', '#ffce00'] },
    zh: { word: '猫', code: '中', colors: ['#de2910', '#ffde00'] },
};

const mark = computed(() => MARKS[props.locale]);
</script>

<template>
    <span aria-hidden="true" class="font-(family-name:--font-display) text-base leading-7 font-semibold text-zinc-900 dark:text-zinc-100">{{ mark.word }}</span>
    <span class="flex items-center gap-1.5">
        <span aria-hidden="true" class="flex flex-col overflow-hidden rounded-sm bg-white ring-1 ring-zinc-300 dark:ring-zinc-600">
            <span class="px-1 text-[11px] leading-4 font-semibold text-zinc-700">{{ mark.code }}</span>
            <span class="flex h-[3px]">
                <span v-for="color in mark.colors" :key="color" class="flex-1" :style="{ backgroundColor: color }" />
            </span>
        </span>
        <slot />
    </span>
</template>
