<script setup lang="ts">
import { computed } from 'vue';
import LanguageCode from '@/components/LanguageCode.vue';
import type { InterfaceLocale } from '@/types/models';

/**
 * Content of a language's choice in the appearance menu, the height of the themes' and styles' pictures: a word to draw
 * in that language, in the style's display font, then the language's mark (`LanguageCode`) and its name (slot). The
 * words are not translated, each staying in its own language, and are hidden from screen readers, which read the name.
 */
const props = defineProps<{
    locale: InterfaceLocale;
}>();

const WORDS: Record<InterfaceLocale, string> = { en: 'Cat', fr: 'Chat', de: 'Katze', zh: '猫' };

const word = computed(() => WORDS[props.locale]);
</script>

<template>
    <span aria-hidden="true" class="font-(family-name:--font-display) text-base leading-7 font-semibold text-zinc-900 dark:text-zinc-100">{{ word }}</span>
    <span class="flex items-center gap-1.5">
        <LanguageCode :locale="locale" />
        <slot />
    </span>
</template>
