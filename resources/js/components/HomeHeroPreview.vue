<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import AppIcon from '@/components/AppIcon.vue';
import CountBadge from '@/components/CountBadge.vue';
import VisibilityBadge from '@/components/VisibilityBadge.vue';
import WordVoteButtons from '@/components/WordVoteButtons.vue';
import { formatSkribblList } from '@/lib/skribbl';
import type { Word } from '@/types/models';

/**
 * Illustration of the home page's hero: a group of words as its page shows it, its first words with their votes, then
 * the list as it is pasted into a Skribbl.io room. Made of the real components, read-only, and hidden from screen
 * readers, the hero's text already saying what it shows.
 */
const SHOWN_WORDS = 5;

/** Thumbs up and down of the words shown, the best voted first. */
const VOTES: readonly (readonly [number, number])[] = [
    [14, 1],
    [11, 0],
    [9, 2],
    [6, 1],
    [4, 3],
];

const { t } = useI18n();

const words = computed(() => t('home.hero.preview.words').split(',').map((word) => word.trim()));

const shownWords = computed<Word[]>(() =>
    words.value.slice(0, SHOWN_WORDS).map((name, index) => ({
        id: `preview-${index}`,
        name,
        upvotes_count: VOTES[index]?.[0] ?? 0,
        downvotes_count: VOTES[index]?.[1] ?? 0,
        my_vote: null,
        created_at: null,
        updated_at: null,
        can: { update: false, delete: false, vote: false },
    })),
);

const hiddenWordsCount = computed(() => words.value.length - shownWords.value.length);
</script>

<template>
    <div aria-hidden="true" class="overflow-hidden rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 text-left shadow-sm">
        <div class="flex items-center justify-between gap-3 border-b border-zinc-200 dark:border-zinc-800 bg-brand-50 dark:bg-brand-950 px-4 py-3">
            <p class="min-w-0 truncate font-(family-name:--font-display) font-semibold">{{ $t('home.hero.preview.title') }}</p>
            <div class="flex shrink-0 items-center gap-1.5">
                <CountBadge :label="$t('words.count', words.length)" icon="word-groups" />
                <VisibilityBadge visibility="public" />
            </div>
        </div>
        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
            <li v-for="word in shownWords" :key="word.id" class="flex items-center justify-between gap-3 px-4 py-2">
                <p class="min-w-0 truncate text-sm font-medium">{{ word.name }}</p>
                <WordVoteButtons :word="word" readonly />
            </li>
        </ul>
        <p v-if="hiddenWordsCount > 0" class="border-t border-zinc-100 dark:border-zinc-800 px-4 py-2 text-sm text-zinc-500 dark:text-zinc-400">
            {{ $t('home.hero.preview.more', { n: hiddenWordsCount }, hiddenWordsCount) }}
        </p>
        <div class="border-t border-zinc-200 dark:border-zinc-800 bg-zinc-50 dark:bg-zinc-800/40 px-4 py-3">
            <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ $t('home.hero.preview.pasteLabel') }}</p>
            <div class="mt-2 flex items-center gap-3">
                <p class="min-w-0 flex-1 truncate rounded-md border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 py-1.5 font-mono text-xs text-zinc-700 dark:text-zinc-300">
                    {{ formatSkribblList(words) }}
                </p>
                <span class="inline-flex shrink-0 items-center gap-1.5 text-sm font-medium text-zinc-700 dark:text-zinc-300">
                    <AppIcon name="copy" />
                    {{ $t('common.copy') }}
                </span>
            </div>
        </div>
    </div>
</template>
