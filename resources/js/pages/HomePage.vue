<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import type { RouteLocationRaw } from 'vue-router';
import { fetchGroupCollectionSearchResults, fetchWordGroupSearchResults, type SearchParams } from '@/api/search';
import AppIcon, { type IconName } from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import CardListSection from '@/components/CardListSection.vue';
import GameModeIcon from '@/components/GameModeIcon.vue';
import GroupCollectionCard from '@/components/GroupCollectionCard.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { usePaginatedList } from '@/composables/usePaginatedList';
import { accentButtonClass, primaryButtonClass } from '@/lib/buttons';
import { GAME_MAX_CAPACITY, ROOM_OPENS_MINUTES_BEFORE } from '@/lib/games';
import { intlLocale } from '@/lib/i18n';
import { currentSiteVersion } from '@/lib/siteVersion';
import { WORD_MAX_LENGTH } from '@/lib/words';
import { useAuthStore } from '@/stores/auth';
import type { PaginatedResponse } from '@/types/api';
import type { GroupCollection, WordGroup } from '@/types/models';

/**
 * Home page, for visitors and logged-in users alike: hero carousel presenting the three game modes with the two entry
 * buttons (browsing the lists, finding a game), the latest collections and groups mixed (only when there are some, with
 * a skeleton while loading to prevent layout shift), in the language of the version of the site
 * (`currentSiteVersion()`), how it works in a fixed grid, each step leading to its page (from the groups to playing a
 * prepared game), then the questions people ask before using it, also read by search engines. The header already has
 * the links to log in and register.
 */
const PREVIEW_SIZE = 3;
/**
 * What can be done on the site, each with its icon and the page doing it (guests creating a group are sent to the login
 * page by the router): not an order to follow, several steps being optional.
 */
const STEPS = [
    { key: 'find', icon: 'search', to: { name: 'explore' } },
    { key: 'together', icon: 'shared', to: { name: 'word-groups.create' } },
    { key: 'prepare', icon: 'games', to: { name: 'games.create' } },
    { key: 'play', icon: 'brush', to: { name: 'games.find' } },
] as const satisfies readonly { key: string; icon: IconName; to: RouteLocationRaw }[];
const MODES = ['guessing', 'telephone', 'impostor'] as const;
const QUESTIONS = ['customWords', 'playing', 'games', 'alerts', 'spectators', 'account', 'together', 'limits', 'languages', 'free'] as const;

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

/** The limits of words and of the games, quoted by the answers. */
const limits = computed(() => {
    const format = (value: number) => new Intl.NumberFormat(intlLocale()).format(value);

    return {
        length: format(WORD_MAX_LENGTH),
        players: format(GAME_MAX_CAPACITY),
        linkMinutes: format(ROOM_OPENS_MINUTES_BEFORE),
    };
});

/** Auto-advancing carousel for the game modes (5 s per slide, pauses on hover/focus). */
const MODE_INTERVAL_MS = 5000;
const activeMode = ref(0);
const isModePaused = ref(false);
let modeTimer: ReturnType<typeof setInterval> | undefined;

function startModeTimer(): void {
    stopModeTimer();
    if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
        return;
    }
    modeTimer = setInterval(() => {
        if (!isModePaused.value) {
            activeMode.value = (activeMode.value + 1) % MODES.length;
        }
    }, MODE_INTERVAL_MS);
}

function stopModeTimer(): void {
    if (modeTimer !== undefined) {
        clearInterval(modeTimer);
        modeTimer = undefined;
    }
}

function selectMode(index: number): void {
    activeMode.value = index;
    startModeTimer();
}

onMounted(startModeTimer);
onBeforeUnmount(stopModeTimer);
</script>

<template>
    <AppLayout>
        <section class="py-6 text-center sm:py-12">
            <h1 class="sr-only">{{ $t('home.hero.title') }}</h1>
            <div
                @mouseenter="isModePaused = true"
                @mouseleave="isModePaused = false"
                @focusin="isModePaused = true"
                @focusout="isModePaused = false"
            >
                <div class="overflow-hidden">
                    <ul
                        class="flex transition-transform duration-500 ease-out motion-reduce:transition-none"
                        :style="{ transform: `translateX(-${activeMode * 100}%)` }"
                    >
                        <li
                            v-for="(mode, index) in MODES"
                            :key="mode"
                            :aria-hidden="activeMode !== index ? 'true' : undefined"
                            class="flex w-full shrink-0 flex-col items-center px-2 py-1"
                        >
                            <GameModeIcon :mode="mode" class="mb-6 size-24 drop-shadow-sm sm:size-32" />
                            <h2 class="text-3xl font-semibold tracking-tight text-balance sm:text-4xl">{{ $t(`home.modes.${mode}.title`) }}</h2>
                            <p class="mx-auto mt-4 max-w-2xl text-lg text-pretty text-zinc-600 dark:text-zinc-400">
                                {{ $t(`home.modes.${mode}.description`) }}
                            </p>
                        </li>
                    </ul>
                </div>

                <div class="mt-6 flex items-center justify-center gap-2" role="group" :aria-label="$t('home.modes.title')">
                    <button
                        v-for="(mode, index) in MODES"
                        :key="mode"
                        type="button"
                        class="h-2 rounded-full transition-[width,background-color] duration-200 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400 motion-reduce:transition-none"
                        :class="
                            activeMode === index
                                ? 'w-6 bg-brand-600 dark:bg-brand-400'
                                : 'w-2 bg-zinc-300 dark:bg-zinc-600 hover:bg-zinc-400 dark:hover:bg-zinc-500'
                        "
                        :aria-label="$t(`home.modes.${mode}.title`)"
                        :aria-current="activeMode === index ? 'true' : undefined"
                        @click="selectMode(index)"
                    />
                </div>
            </div>
            <div class="mt-8 flex flex-col justify-center gap-3 sm:flex-row">
                <RouterLink :to="{ name: 'explore' }" :class="primaryButtonClass">
                    <AppIcon name="search" />
                    {{ $t('home.hero.explore') }}
                </RouterLink>
                <RouterLink :to="{ name: 'games.find' }" :class="accentButtonClass">
                    <AppIcon name="calendar" />
                    {{ $t('home.hero.findGame') }}
                </RouterLink>
            </div>
        </section>

        <CardListSection
            v-if="latestItems.isLoading.value || latestItems.result.value?.data.length"
            class="mt-12"
            section-id="latest-items"
            plain
            :title="$t('home.latest.lists')"
            :result="latestItems.result.value"
            :is-loading="latestItems.isLoading.value"
            :has-failed="latestItems.hasFailed.value"
            :see-all="seeAllItems"
            :paginated="false"
            :skeleton-count="PREVIEW_SIZE"
            @retry="latestItems.reload"
        >
            <template #item="{ item }">
                <GroupCollectionCard v-if="item.kind === 'group-collections'" :group-collection="item.groupCollection" />
                <WordGroupCard v-else :word-group="item.wordGroup" />
            </template>
        </CardListSection>

        <section aria-labelledby="how-it-works-title" class="mt-12">
            <h2 id="how-it-works-title" class="text-xl font-semibold">{{ $t('home.steps.title') }}</h2>
            <ul class="mt-4 grid gap-4 sm:grid-cols-2">
                <li
                    v-for="step in STEPS"
                    :key="step.key"
                    class="relative flex gap-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-5 shadow-xs transition-[border-color,box-shadow] hover:border-brand-300 dark:hover:border-brand-700 hover:shadow-sm has-[a:focus-visible]:outline-2 has-[a:focus-visible]:outline-brand-600 dark:has-[a:focus-visible]:outline-brand-400"
                >
                    <!-- `card-strip`: tinted in turn by the styles (app.css), like the title strips of cards; the icon stays in the ink
                         of the text, which goes with every tint. -->
                    <span
                        class="card-strip flex size-10 shrink-0 items-center justify-center rounded-full bg-brand-50 dark:bg-brand-950 text-zinc-700 dark:text-zinc-200"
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
