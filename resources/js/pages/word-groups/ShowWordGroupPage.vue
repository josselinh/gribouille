<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { fetchWordGroup } from '@/api/wordGroups';
import { fetchWords } from '@/api/words';
import AppIcon from '@/components/AppIcon.vue';
import AddToCollectionButton from '@/components/AddToCollectionButton.vue';
import AppLayout from '@/components/AppLayout.vue';
import DuplicateButton from '@/components/DuplicateButton.vue';
import FavoriteButton from '@/components/FavoriteButton.vue';
import ItemHeader from '@/components/ItemHeader.vue';
import ItemHeaderSkeleton from '@/components/ItemHeaderSkeleton.vue';
import LeaveButton from '@/components/LeaveButton.vue';
import PendingAccessRequests from '@/components/PendingAccessRequests.vue';
import WordListItem from '@/components/WordListItem.vue';
import ListSearchField from '@/components/ListSearchField.vue';
import WordSortControl from '@/components/WordSortControl.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useWordOrder, WORD_SORT_DEFAULT_DIRECTIONS } from '@/composables/useWordOrder';
import { useListSearch } from '@/composables/useListSearch';
import { useBreadcrumb } from '@/lib/breadcrumb';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { restrictsContributionsToMembers } from '@/lib/contributions';
import { intlLocale } from '@/lib/i18n';
import { listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import { SKRIBBL_MAX_WORD_LENGTH } from '@/lib/skribbl';
import { currentSiteVersion, moveToSiteVersionOf } from '@/lib/siteVersion';
import { useAuthStore } from '@/stores/auth';
import { listWords } from '@/lib/wordList';
import type { WordsResponse } from '@/types/api';
import type { Word, WordGroup } from '@/types/models';

/**
 * Page of a group, made for reading: its title, the pending access requests (creator only), the actions that do not change it (prepare
 * a game with it, duplicate, add to a collection, leave), its words with their votes. Changing it happens on its edit page (`EditWordGroupPage`),
 * reached through "Manage" (creator) or "Contribute" (contributors).
 */
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();

/** Visitors (and unverified users, treated the same way by the API) see neither the authors nor their actions. */
const isMember = computed(() => auth.isVerified);
/** Visitors cannot sort by author: they do not see the authors. */
const { order, sortWords } = useWordOrder(() => (isMember.value ? [] : ['author']));
const { search, searchList } = useListSearch();

const wordGroupId = computed(() => String(route.params.id));

const wordGroup = ref<WordGroup | null>(null);
const groupStatus = ref<'loading' | 'loaded' | 'not-found' | 'failed'>('loading');
usePageTitle(() => wordGroup.value?.name);
useBreadcrumb(() => wordGroup.value?.name);

/** Whether the user can change something: everything for the creator, the words for a contributor. */
const canEdit = computed(() => wordGroup.value !== null && (wordGroup.value.can.update || wordGroup.value.can.add_word));

const words = ref<WordsResponse | null>(null);
const areWordsLoading = ref(false);
const haveWordsFailed = ref(false);

/** The words of the search, in the chosen order: the page searches and sorts the words it loaded. */
const shownWords = computed(() =>
    listWords(words.value?.data ?? [], { search: search.value, order: order.value, locale: intlLocale() }),
);

async function loadWordGroup(): Promise<void> {
    groupStatus.value = 'loading';
    try {
        wordGroup.value = await fetchWordGroup(wordGroupId.value);
        await moveToSiteVersionOf(router, wordGroup.value.language);
        groupStatus.value = 'loaded';
    } catch (error) {
        groupStatus.value = isAxiosError(error) && error.response?.status === 404 ? 'not-found' : 'failed';
    }
}

/** After leaving a public group, which stays visible: reloads it and its words, as the user's rights changed. */
async function onLeft(): Promise<void> {
    await Promise.all([loadWordGroup(), loadWords()]);
}

/** Numbers the loads: only the latest one is shown, as an earlier one may answer after it. */
let latestWordsLoad = 0;

async function loadWords(): Promise<void> {
    const load = ++latestWordsLoad;
    areWordsLoading.value = true;
    haveWordsFailed.value = false;
    try {
        const response = await fetchWords(wordGroupId.value);
        if (load === latestWordsLoad) {
            words.value = response;
        }
    } catch {
        if (load === latestWordsLoad) {
            haveWordsFailed.value = true;
        }
    } finally {
        if (load === latestWordsLoad) {
            areWordsLoading.value = false;
        }
    }
}

/** A group without words has nothing to play. */
const hasWords = computed(() => (words.value?.data.length ?? 0) > 0);

function onWordUpdated(updatedWord: Word): void {
    if (words.value) {
        words.value.data = words.value.data.map((word) => (word.id === updatedWord.id ? updatedWord : word));
    }
}

watch([wordGroupId, currentSiteVersion], loadWordGroup, { immediate: true });
watch(wordGroupId, loadWords, { immediate: true });
</script>

<template>
    <AppLayout>

        <ItemHeaderSkeleton v-if="groupStatus === 'loading'" class="mt-2" />

        <div v-else-if="groupStatus === 'not-found'" class="mt-4">
            <h1 class="text-2xl font-semibold">{{ $t('wordGroups.show.notFound.title') }}</h1>
            <p class="mt-2 text-zinc-500 dark:text-zinc-400">{{ $t('wordGroups.show.notFound.description') }}</p>
        </div>

        <p v-else-if="groupStatus === 'failed'" class="mt-4 text-red-600 dark:text-red-400">
            {{ $t('wordGroups.show.loadFailed') }}
            <button type="button" class="underline" @click="loadWordGroup">{{ $t('common.retry') }}</button>
        </p>

        <template v-else-if="wordGroup">
            <ItemHeader
                class="mt-2"
                :name="wordGroup.name"
                :visibility="wordGroup.visibility"
                :accepts-contributions="wordGroup.accepts_contributions"
                :contributions-members-only="wordGroup.contributions_members_only"
                kind="word-groups"
                :creator="wordGroup.creator"
                :updated-at="wordGroup.updated_at"
            >
                <template v-if="wordGroup.is_favorite !== undefined" #after-title>
                    <FavoriteButton
                        v-model="wordGroup.is_favorite"
                        kind="word-groups"
                        :id="wordGroup.id"
                        :name="wordGroup.name"
                    />
                </template>
                <template v-if="hasWords || canEdit || wordGroup.can.duplicate || isMember || wordGroup.can.leave" #actions>
                    <RouterLink
                        v-if="hasWords"
                        :to="{ name: 'games.prepare', query: { groups: wordGroup.id } }"
                        :class="primaryButtonClass"
                    >
                        <AppIcon name="games" />
                        {{ $t('wordGroups.show.prepareGame') }}
                    </RouterLink>
                    <RouterLink
                        v-if="canEdit"
                        :to="{ name: 'word-groups.edit', params: { id: wordGroup.id } }"
                        :class="secondaryButtonClass"
                    >
                        <AppIcon :name="wordGroup.can.update ? 'manage' : 'contribute'" />
                        {{ wordGroup.can.update ? $t('wordGroups.show.manage') : $t('wordGroups.show.contribute') }}
                    </RouterLink>
                    <DuplicateButton v-if="wordGroup.can.duplicate" kind="word-groups" :id="wordGroup.id" />
                    <AddToCollectionButton v-if="isMember" :word-group="wordGroup" />
                    <LeaveButton
                        v-if="wordGroup.can.leave"
                        kind="word-groups"
                        :id="wordGroup.id"
                        :visibility="wordGroup.visibility"
                        @left="onLeft"
                    />
                </template>
            </ItemHeader>

            <PendingAccessRequests v-if="wordGroup.can.manage_access" class="mt-4" kind="word-groups" :id="wordGroup.id" />

            <section class="mt-8" :class="listPanelClass" aria-labelledby="group-words-title">
                <div :class="listPanelHeaderClass">
                    <h2 id="group-words-title" class="text-lg font-semibold">
                        {{ $t('wordGroups.show.content') }}
                        <span v-if="words" class="font-normal text-zinc-500 dark:text-zinc-400">
                            ({{ $t('words.count', { n: new Intl.NumberFormat(intlLocale()).format(shownWords.length) }, shownWords.length) }})
                        </span>
                    </h2>
                </div>

                <!-- Like the Explorer: the search, then the sorting under it. -->
                <div v-if="words && words.data.length > 0" class="mt-4 flex flex-col gap-3">
                    <ListSearchField
                            :search="search"
                            :label="$t('words.search.label')"
                            :placeholder="$t('words.search.placeholder')"
                            :maxlength="SKRIBBL_MAX_WORD_LENGTH"
                            @search="searchList"
                        />
                    <WordSortControl
                                                :sort="order.sort"
                        :direction="order.direction"
                        :default-directions="WORD_SORT_DEFAULT_DIRECTIONS"
                        :show-author="isMember"
                        @sort="sortWords"
                    />
                </div>

                <template v-if="!wordGroup.can.add_word">
                    <!-- Plain text like the other contribution messages: the header has the links to log in and register. -->
                    <p v-if="!isMember && wordGroup.accepts_contributions" class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">
                        {{ auth.isAuthenticated
                                ? $t('guest.verifyEmail')
                                : $t(restrictsContributionsToMembers(wordGroup) ? 'guest.contributeMembersOnly.wordGroup' : 'guest.contribute.wordGroup') }}
                    </p>
                    <p v-else-if="restrictsContributionsToMembers(wordGroup)" class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $t('wordGroups.show.membersOnly') }}
                    </p>
                    <p v-else class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $t('wordGroups.show.closed') }}
                    </p>
                </template>

                <p v-if="haveWordsFailed" class="mt-4 text-red-600 dark:text-red-400">
                    {{ $t('exports.panel.loadFailed') }}
                    <button type="button" class="underline" @click="loadWords">{{ $t('common.retry') }}</button>
                </p>

                <p v-else-if="words && shownWords.length === 0" class="mt-4 rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 p-8 text-center text-zinc-500 dark:text-zinc-400">
                    {{ search ? $t('words.search.noResult', { q: search }) : $t('wordGroups.show.empty') }}
                </p>

                <template v-else-if="words">
                    <ul
                        class="mt-4 divide-y divide-zinc-100 dark:divide-zinc-800 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-xs"
                        :class="{ 'opacity-60': areWordsLoading }"
                    >
                        <WordListItem
                            v-for="word in shownWords"
                            :key="word.id"
                            :word="word"
                            @updated="onWordUpdated"
                        />
                    </ul>
                </template>
            </section>
        </template>
    </AppLayout>
</template>
