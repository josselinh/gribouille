<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import type { RouteLocationRaw } from 'vue-router';
import { fetchGroupCollectionSearchResults, fetchWordGroupSearchResults, type SearchParams } from '@/api/search';
import AppIcon, { type IconName } from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import CardListSection from '@/components/CardListSection.vue';
import GroupCollectionCard from '@/components/GroupCollectionCard.vue';
import HomeHeroPreview from '@/components/HomeHeroPreview.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { usePaginatedList } from '@/composables/usePaginatedList';
import { accentButtonClass, primaryButtonClass } from '@/lib/buttons';
import { GAME_LINK_OPENS_MINUTES_BEFORE, GAME_MAX_CAPACITY } from '@/lib/games';
import { intlLocale } from '@/lib/i18n';
import { SKRIBBL_MAX_CHARACTERS, SKRIBBL_MAX_WORD_LENGTH, SKRIBBL_MIN_WORDS } from '@/lib/skribbl';
import { currentSiteVersion } from '@/lib/siteVersion';
import { currentStyle, styleLogoUrl } from '@/lib/theme';
import { useAuthStore } from '@/stores/auth';
import type { PaginatedResponse } from '@/types/api';
import type { GroupCollection, WordGroup } from '@/types/models';

/**
 * Home page, for visitors and logged-in users alike: what the site does, with its two ways in (browsing the lists,
 * finding a game) beside a group of words as the site shows it (`HomeHeroPreview`, under them on phones), how it works, each step leading to its page (from the groups to playing a
 * prepared game), the latest collections and groups mixed (only when there are some), in the language of the version
 * of the site (`currentSiteVersion()`), then the questions people ask before using it, also read by search engines. The header
 * already has the links to log in and register.
 */
const PREVIEW_SIZE = 3;
/**
 * What can be done on the site, each with its icon and the page doing it (guests creating a group are sent to the login
 * page by the router): not an order to follow, several steps being optional.
 */
const STEPS = [
    { key: 'find', icon: 'search', to: { name: 'explore' } },
    { key: 'together', icon: 'shared', to: { name: 'word-groups.create' } },
    { key: 'prepare', icon: 'games', to: { name: 'games.prepare' } },
    { key: 'play', icon: 'copy', to: { name: 'games.find' } },
] as const satisfies readonly { key: string; icon: IconName; to: RouteLocationRaw }[];
const QUESTIONS = ['customWords', 'limits', 'account', 'together', 'games', 'free', 'languages'] as const;

const { t } = useI18n();
const auth = useAuthStore();
usePageTitle(null);

/** Reloaded for another version of the site (footer), whose language the lists are in. */
const language = computed(() => currentSiteVersion());
/** What others share, as in the Explorer's catalogue: a logged-in user's own groups, private ones included, are left out. */
const show = computed(() => (auth.isVerified ? 'others' : 'all'));
/** The latest items of one kind shared in the language of the version of the site, as the Explorer's catalogue would list them. */
const latestParams = (): SearchParams => ({
    q: '',
    show: show.value,
    language: language.value,
    sort: 'recent',
    page: 1,
    perPage: PREVIEW_SIZE,
});
/** A card of the latest items, a collection or a group. */
type LatestItem = { id: string; updatedAt: string } & (
    | { kind: 'group-collections'; groupCollection: GroupCollection }
    | { kind: 'word-groups'; wordGroup: WordGroup }
);

/**
 * The latest collections and groups mixed, as the Explorer would list them together: the latest ones of each kind,
 * merged by their last update, the first ones kept. The total counts both kinds.
 */
async function fetchLatestItems(): Promise<PaginatedResponse<LatestItem>> {
    const [groupCollections, wordGroups] = await Promise.all([
        fetchGroupCollectionSearchResults(latestParams()),
        fetchWordGroupSearchResults(latestParams()),
    ]);
    const items: LatestItem[] = [
        ...groupCollections.data.map((groupCollection) => ({
            id: groupCollection.id,
            updatedAt: groupCollection.updated_at ?? '',
            kind: 'group-collections' as const,
            groupCollection,
        })),
        ...wordGroups.data.map((wordGroup) => ({ id: wordGroup.id, updatedAt: wordGroup.updated_at ?? '', kind: 'word-groups' as const, wordGroup })),
    ];
    const latest = items.sort((a, b) => b.updatedAt.localeCompare(a.updatedAt)).slice(0, PREVIEW_SIZE);

    return { ...wordGroups, data: latest, meta: { ...wordGroups.meta, total: groupCollections.meta.total + wordGroups.meta.total } };
}

const latestItems = usePaginatedList(fetchLatestItems, 'page', [language, show]);

/** A link to the Explorer listing every kind, when there are more items than the preview shows. */
const seeAllItems = computed(() => {
    const total = latestItems.result.value?.meta.total;

    return total !== undefined && total > PREVIEW_SIZE ? { label: t('search.seeAll.lists', { count: total }), to: { name: 'explore' } } : undefined;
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
        <section class="grid items-center gap-12 py-6 sm:py-12 lg:grid-cols-[1fr_minmax(0,26rem)]">
            <div class="text-center lg:text-left">
                <img :src="styleLogoUrl(currentStyle())" alt="" class="mx-auto mb-6 size-24 drop-shadow-sm lg:mx-0 lg:size-20" />
                <h1 class="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">{{ $t('home.hero.title') }}</h1>
                <p class="mx-auto mt-4 max-w-2xl text-lg text-pretty text-zinc-600 dark:text-zinc-400 lg:mx-0">{{ $t('home.hero.subtitle') }}</p>
                <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row lg:justify-start">
                    <RouterLink :to="{ name: 'explore' }" :class="primaryButtonClass">
                        <AppIcon name="search" />
                        {{ $t('home.hero.explore') }}
                    </RouterLink>
                    <RouterLink :to="{ name: 'games.find' }" :class="accentButtonClass">
                        <AppIcon name="calendar" />
                        {{ $t('home.hero.findGame') }}
                    </RouterLink>
                </div>
            </div>
            <HomeHeroPreview class="mx-auto w-full max-w-md lg:max-w-none" />
        </section>

        <section aria-labelledby="how-it-works-title" class="mt-12">
            <h2 id="how-it-works-title" class="text-xl font-semibold">{{ $t('home.steps.title') }}</h2>
            <ul class="mt-4 grid gap-4 sm:grid-cols-2">
                <li
                    v-for="step in STEPS"
                    :key="step.key"
                    class="relative flex gap-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-5 shadow-xs transition-[border-color,box-shadow] hover:border-brand-300 dark:hover:border-brand-700 hover:shadow-sm has-[a:focus-visible]:outline-2 has-[a:focus-visible]:outline-brand-600 dark:has-[a:focus-visible]:outline-brand-400"
                >
                    <!-- `card-strip`: tinted in turn by the "Colourful" style (app.css), like the title strips of cards; `step-icon`: the
                         Christmas style gives the icon the colour of its strip. -->
                    <span
                        class="card-strip step-icon flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-50 dark:bg-brand-950 text-brand-700 dark:text-brand-300"
                    >
                        <AppIcon :name="step.icon" class="size-5!" />
                    </span>
                    <div>
                        <!-- The title's link is stretched over the whole card, like the cards of groups. -->
                        <h3 class="font-semibold">
                            <RouterLink :to="step.to" class="after:absolute after:inset-0 after:rounded-xl focus-visible:outline-none">
                                {{ $t(`home.steps.${step.key}.title`) }}
                            </RouterLink>
                        </h3>
                        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $t(`home.steps.${step.key}.description`) }}</p>
                    </div>
                </li>
            </ul>
        </section>

        <CardListSection
            v-if="latestItems.result.value?.data.length"
            class="mt-12"
            section-id="latest-items"
            plain
            :title="$t('home.latest.lists')"
            :result="latestItems.result.value"
            :is-loading="latestItems.isLoading.value"
            :has-failed="latestItems.hasFailed.value"
            :see-all="seeAllItems"
            :paginated="false"
            @retry="latestItems.reload"
        >
            <template #item="{ item }">
                <GroupCollectionCard v-if="item.kind === 'group-collections'" :group-collection="item.groupCollection" />
                <WordGroupCard v-else :word-group="item.wordGroup" />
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
                        <AppIcon name="arrow-down" class="shrink-0 text-zinc-400 dark:text-zinc-500 transition-transform group-open:rotate-180 motion-reduce:transition-none" />
                    </summary>
                    <p class="mt-2 text-sm text-zinc-600 dark:text-zinc-400">{{ $t(`home.faq.${question}.answer`, limits) }}</p>
                </details>
            </div>
        </section>
    </AppLayout>
</template>
