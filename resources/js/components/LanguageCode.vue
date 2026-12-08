<script setup lang="ts">
import { computed } from 'vue';
import type { InterfaceLocale } from '@/types/models';

/**
 * Mark of a language, the same wherever one is offered (the interface's languages, `LocalePreview`; the versions of the
 * site, `SiteVersionSwitcher`): its code over a bar in colours taken from flags associated with it. Not a flag, a
 * language not being a country; the codes are not translated, each staying in its own language. Decorative, the
 * language's name being given next to it.
 */
const props = defineProps<{
    locale: InterfaceLocale;
}>();

const MARKS: Record<InterfaceLocale, { code: string; colors: string[] }> = {
    en: { code: 'EN', colors: ['#012169', '#c8102e'] },
    fr: { code: 'FR', colors: ['#0055a4', '#ffffff', '#ef4135'] },
    de: { code: 'DE', colors: ['#000000', '#dd0000', '#ffce00'] },
    zh: { code: '中', colors: ['#de2910', '#ffde00'] },
};

const mark = computed(() => MARKS[props.locale]);
</script>

<template>
    <span aria-hidden="true" class="inline-flex shrink-0 flex-col overflow-hidden rounded-sm bg-white ring-1 ring-zinc-300 dark:ring-zinc-600">
        <span class="px-1 text-center text-[11px] leading-4 font-semibold text-zinc-700">{{ mark.code }}</span>
        <span class="flex h-[3px]">
            <span v-for="color in mark.colors" :key="color" class="flex-1" :style="{ backgroundColor: color }" />
        </span>
    </span>
</template>
