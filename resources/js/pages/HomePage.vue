<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';
import { fetchGames } from '@/api/games';
import { fetchGroupCollectionSearchResults, fetchWordGroupSearchResults, type SearchParams } from '@/api/search';
import AppIcon, { type IconName } from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import CardListSection from '@/components/CardListSection.vue';
import GameCard from '@/components/GameCard.vue';
import GroupCollectionCard from '@/components/GroupCollectionCard.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { usePaginatedList } from '@/composables/usePaginatedList';
import { primaryButtonClass } from '@/lib/buttons';
import { preferredContentLanguage } from '@/lib/contentLanguage';
import { GAME_LINK_OPENS_MINUTES_BEFORE, GAME_MAX_CAPACITY } from '@/lib/games';
import { intlLocale } from '@/lib/i18n';
import { SKRIBBL_MAX_CHARACTERS, SKRIBBL_MAX_WORD_LENGTH, SKRIBBL_MIN_WORDS } from '@/lib/skribbl';
import { useAuthStore } from '@/stores/auth';

/**
 * Home page, for visitors and logged-in users alike: what the site does, how it works (up to planning a game), the next
 * games, the latest collections and groups (each only when there are some) in the language of the lists
 * (`preferredContentLanguage()`), then the questions people ask before using it, also read by search engines. The header
 * already has the links to log in and register.
 */
const PREVIEW_SIZE = 3;
/** What can be done on the site, each with its icon: not an order to follow, several steps being optional. */
const STEPS = [
    { key: 'find', icon: 'search' },
    { key: 'together', icon: 'shared' },
    { key: 'play', icon: 'copy' },
    { key: 'schedule', icon: 'calendar' },
] as const satisfies readonly { key: string; icon: IconName }[];
const QUESTIONS = ['customWords', 'limits', 'account', 'together', 'games', 'free', 'languages'] as const;

const { t } = useI18n();
const auth = useAuthStore();
usePageTitle(null);

/** Reloaded when the visitor switches the interface language, which changes the language of the lists. */
const language = computed(() => preferredContentLanguage());
/** What others share, as in the Explorer's catalogue: a logged-in user's own groups, private ones included, are left out. */
const show = computed(() => (auth.isVerified ? 'others' : 'all'));
/** The latest items of one kind shared in the language of the lists, as the Explorer's catalogue would list them. */
const latestParams = (): SearchParams => ({
    q: '',
    show: show.value,
    language: language.value,
    sort: 'recent',
    page: 1,
    perPage: PREVIEW_SIZE,
});
const latestGroupCollections = usePaginatedList(() => fetchGroupCollectionSearchResults(latestParams()), 'page', [language, show]);
const latestWordGroups = usePaginatedList(() => fetchWordGroupSearchResults(latestParams()), 'page', [language, show]);
/** The next games the user can see, their own included, ongoing ones first, neither cancelled nor suspended. */
const nextGames = usePaginatedList(
    () => fetchGames({ when: 'upcoming', language: language.value, page: 1, perPage: PREVIEW_SIZE }),
    'page',
    [language],
);

/** A link to the Explorer's full list of one kind, when there are more items than the preview shows. */
function seeAll(type: 'word-groups' | 'group-collections' | 'games', total: number | undefined, label: string) {
    return total !== undefined && total > PREVIEW_SIZE ? { label, to: { name: 'explore', query: { type } } } : undefined;
}

const seeAllGroupCollections = computed(() => {
    const total = latestGroupCollections.result.value?.meta.total;

    return seeAll('group-collections', total, t('search.seeAll.groupCollections', { count: total ?? 0 }));
});
const seeAllGames = computed(() => {
    const total = nextGames.result.value?.meta.total;

    return seeAll('games', total, t('search.seeAll.games', { count: total ?? 0 }));
});
const seeAllWordGroups = computed(() => {
    const total = latestWordGroups.result.value?.meta.total;

    return seeAll('word-groups', total, t('search.seeAll.wordGroups', { count: total ?? 0 }));
});

/** Skribbl.io's limits and those of the games, quoted by the answers. */
const limits = computed(() => {
    const format = (value: number) => new Intl.NumberFormat(intlLocale()).format(value);

    return {
        min: format(SKRIBBL_MIN_WORDS),
        length: format(SKRIBBL_MAX_WORD_LENGTH),
        max: format(SKRIBBL_MAX_CHARACTERS),
        players: format(GAME_MAX_CAPACITY),
        linkMinutes: format(GAME_LINK_OPENS_MINUTES_BEFORE),
    };
});
</script>

<template>
    <AppLayout>
        <section class="py-6 text-center sm:py-12">
            <h1 class="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">{{ $t('home.hero.title') }}</h1>
            <p class="mx-auto mt-4 max-w-2xl text-lg text-pretty text-zinc-600 dark:text-zinc-400">{{ $t('home.hero.subtitle') }}</p>
            <div class="mt-8 flex justify-center">
                <RouterLink :to="{ name: 'explore' }" :class="primaryButtonClass">
                    <AppIcon name="search" />
                    {{ $t('home.hero.explore') }}
                </RouterLink>
            </div>
        </section>

        <section aria-labelledby="how-it-works-title" class="mt-8">
            <h2 id="how-it-works-title" class="text-xl font-semibold">{{ $t('home.steps.title') }}</h2>
            <ul class="mt-4 grid gap-4 sm:grid-cols-2">
                <li
                    v-for="step in STEPS"
                    :key="step.key"
                    class="flex gap-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-5 shadow-xs"
                >
                    <!-- `card-strip`: tinted in turn by the "Colourful" style (app.css), like the title strips of cards. -->
                    <span
                        class="card-strip flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-50 dark:bg-brand-950 text-brand-700 dark:text-brand-300"
                    >
                        <AppIcon :name="step.icon" class="size-5!" />
                    </span>
                    <div>
                        <h3 class="font-semibold">{{ $t(`home.steps.${step.key}.title`) }}</h3>
                        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $t(`home.steps.${step.key}.description`) }}</p>
                    </div>
                </li>
            </ul>
        </section>

        <CardListSection
            v-if="nextGames.result.value?.data.length"
            class="mt-12"
            section-id="next-games"
            :title="$t('home.latest.games')"
            :result="nextGames.result.value"
            :is-loading="nextGames.isLoading.value"
            :has-failed="nextGames.hasFailed.value"
            :see-all="seeAllGames"
            :paginated="false"
            @retry="nextGames.reload"
        >
            <template #item="{ item }">
                <GameCard :game="item" />
            </template>
        </CardListSection>

        <CardListSection
            v-if="latestGroupCollections.result.value?.data.length"
            class="mt-12"
            section-id="latest-group-collections"
            :title="$t('home.latest.groupCollections')"
            :result="latestGroupCollections.result.value"
            :is-loading="latestGroupCollections.isLoading.value"
            :has-failed="latestGroupCollections.hasFailed.value"
            :see-all="seeAllGroupCollections"
            :paginated="false"
            @retry="latestGroupCollections.reload"
        >
            <template #item="{ item }">
                <GroupCollectionCard :group-collection="item" />
            </template>
        </CardListSection>

        <CardListSection
            v-if="latestWordGroups.result.value?.data.length"
            class="mt-12"
            section-id="latest-word-groups"
            :title="$t('home.latest.wordGroups')"
            :result="latestWordGroups.result.value"
            :is-loading="latestWordGroups.isLoading.value"
            :has-failed="latestWordGroups.hasFailed.value"
            :see-all="seeAllWordGroups"
            :paginated="false"
            @retry="latestWordGroups.reload"
        >
            <template #item="{ item }">
                <WordGroupCard :word-group="item" />
            </template>
        </CardListSection>

        <section aria-labelledby="faq-title" class="mt-12">
            <h2 id="faq-title" class="text-xl font-semibold">{{ $t('home.faq.title') }}</h2>
            <div
                class="-mx-4 mt-4 divide-y divide-zinc-200 dark:divide-zinc-800 border-y border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-xs sm:mx-0 sm:rounded-xl sm:border"
            >
                <details v-for="question in QUESTIONS" :key="question" class="group px-4 py-4 sm:px-6">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-medium [&::-webkit-details-marker]:hidden">
                        {{ $t(`home.faq.${question}.question`) }}
                        <AppIcon name="arrow-down" class="shrink-0 text-zinc-400 dark:text-zinc-500 transition group-open:rotate-180 motion-reduce:transition-none" />
                    </summary>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">{{ $t(`home.faq.${question}.answer`, limits) }}</p>
                </details>
            </div>
        </section>
    </AppLayout>
</template>
