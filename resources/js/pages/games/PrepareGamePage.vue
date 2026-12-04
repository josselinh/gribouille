<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { fetchGroupCollectionExport, fetchWordGroupsExport, type PreparedWordGroup } from '@/api/exports';
import { fetchGroupCollectionSearchResults, fetchWordGroupSearchResults } from '@/api/search';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import ItemSearch from '@/components/ItemSearch.vue';
import LanguageField from '@/components/LanguageField.vue';
import SignInCallout from '@/components/SignInCallout.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import WordsExportButton from '@/components/WordsExportButton.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { accentButtonClass } from '@/lib/buttons';
import { isContentLocale, preferredContentLanguage } from '@/lib/contentLanguage';
import { GAME_MAX_WORD_GROUPS, preparedWordGroupIds } from '@/lib/games';
import { cardGridItemClass } from '@/lib/cards';
import { intlLocale } from '@/lib/i18n';
import { formPanelClass, listPanelHeaderClass } from '@/lib/sections';
import { useAuthStore } from '@/stores/auth';
import type { GroupCollection, Locale, WordGroup } from '@/types/models';

/**
 * Page preparing a game: its language, then the groups its words come from, added one by one or from a collection (its
 * groups the user can see). The selection lives in the address (`?lang=fr&groups=id,id`), so that it survives a reload
 * and can be shared; nothing is saved. Its words are exported for Skribbl.io, and members can plan the game.
 */
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const { showToast } = useToasts();
const { t } = useI18n();

usePageTitle(() => t('games.prepare.title'));

const language = ref<Locale>(isContentLocale(route.query.lang) ? route.query.lang : preferredContentLanguage());
/** The groups added, in the order they were added, with their words. */
const wordGroups = ref<PreparedWordGroup[]>([]);
const status = ref<'loading' | 'loaded' | 'failed'>('loading');
const isAdding = ref(false);

const wordGroupIds = computed(() => wordGroups.value.map((wordGroup) => wordGroup.id));
const isFull = computed(() => wordGroups.value.length >= GAME_MAX_WORD_GROUPS);
/** Words of every group, sorted by name, duplicates kept (the export options deal with them). */
const words = computed(() =>
    wordGroups.value.flatMap((wordGroup) => wordGroup.words).sort((a, b) => a.name.localeCompare(b.name, intlLocale())),
);

/** Restores the selection of the address: the groups the user can still see, in the language chosen. */
async function restore(): Promise<void> {
    const ids = preparedWordGroupIds(route.query.groups);
    status.value = 'loading';
    try {
        const loaded = ids.length > 0 ? await fetchWordGroupsExport(ids) : [];
        const byId = new Map(loaded.filter((wordGroup) => wordGroup.language === language.value).map((wordGroup) => [wordGroup.id, wordGroup]));
        wordGroups.value = ids.flatMap((id) => byId.get(id) ?? []);
        status.value = 'loaded';
    } catch {
        status.value = 'failed';
    }
}

onMounted(restore);

/** Keeps the address in step with the selection, without adding to the history. */
watch([language, wordGroupIds], () => {
    if (status.value !== 'loaded') {
        return;
    }
    void router.replace({ query: { lang: language.value, groups: wordGroupIds.value.join(',') || undefined } });
});

/** Groups are in one language: changing it empties the selection. */
watch(language, () => {
    if (wordGroups.value.length > 0) {
        wordGroups.value = [];
        showToast(t('games.prepare.languageChanged'));
    }
});

/** Adds the groups not there yet, as many as the game still takes; tells how many were added. */
function add(added: PreparedWordGroup[]): number {
    const fresh = added.filter((wordGroup) => !wordGroupIds.value.includes(wordGroup.id));
    const kept = fresh.slice(0, GAME_MAX_WORD_GROUPS - wordGroups.value.length);
    wordGroups.value = [...wordGroups.value, ...kept];
    if (kept.length < fresh.length) {
        showToast(t('games.prepare.tooManyGroups', { max: GAME_MAX_WORD_GROUPS }), 'error', 6000);
    }

    return kept.length;
}

async function searchWordGroups(query: string): Promise<WordGroup[]> {
    return (await fetchWordGroupSearchResults({ q: query, show: 'all', language: language.value, page: 1, perPage: 24 })).data;
}

async function searchGroupCollections(query: string): Promise<GroupCollection[]> {
    return (await fetchGroupCollectionSearchResults({ q: query, show: 'all', language: language.value, page: 1, perPage: 24 })).data;
}

async function addWordGroup(wordGroup: WordGroup): Promise<void> {
    isAdding.value = true;
    try {
        add(await fetchWordGroupsExport([wordGroup.id]));
    } catch {
        showToast(t('games.prepare.addFailed'), 'error');
    } finally {
        isAdding.value = false;
    }
}

async function addGroupCollection(groupCollection: GroupCollection): Promise<void> {
    isAdding.value = true;
    try {
        // The collection gives its groups; they are then loaded like the others, to be shown as cards.
        const ids = (await fetchGroupCollectionExport(groupCollection.id))
            .map((wordGroup) => wordGroup.id)
            .filter((id) => !wordGroupIds.value.includes(id));
        const room = GAME_MAX_WORD_GROUPS - wordGroups.value.length;
        const added = add(ids.length > 0 && room > 0 ? await fetchWordGroupsExport(ids.slice(0, room)) : []);
        if (ids.length > room) {
            showToast(t('games.prepare.tooManyGroups', { max: GAME_MAX_WORD_GROUPS }), 'error', 6000);
        }
        showToast(t('games.prepare.groupsAdded', { n: added }, added));
    } catch {
        showToast(t('games.prepare.addFailed'), 'error');
    } finally {
        isAdding.value = false;
    }
}

/** The group whose removal is being confirmed. */
const removedWordGroup = ref<PreparedWordGroup | null>(null);

function confirmRemoval(): void {
    const id = removedWordGroup.value?.id;
    removedWordGroup.value = null;
    wordGroups.value = wordGroups.value.filter((wordGroup) => wordGroup.id !== id);
}


const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));
</script>

<template>
    <AppLayout>
        <h1 class="mt-2 text-2xl font-semibold">{{ $t('games.prepare.title') }}</h1>
        <p class="mt-1 text-zinc-600 dark:text-zinc-400">{{ $t('games.prepare.description') }}</p>

        <section class="mt-6" :class="formPanelClass" aria-labelledby="prepare-content-title">
            <div :class="listPanelHeaderClass">
                <h2 id="prepare-content-title" class="text-lg font-semibold">{{ $t('games.prepare.content') }}</h2>
            </div>

            <div class="mt-4 space-y-5">
                <LanguageField v-model="language" :legend="$t('games.prepare.language')" :hint="$t('games.prepare.languageHint')" />

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label for="prepare-word-group" class="block text-sm font-medium">{{ $t('games.prepare.addWordGroup') }}</label>
                        <ItemSearch
                            :key="`groups-${language}`"
                            class="mt-1"
                            input-id="prepare-word-group"
                            :search="searchWordGroups"
                            :placeholder="$t('wordGroups.search.placeholder')"
                            :empty-message="$t('wordGroups.search.empty')"
                            :excluded-ids="wordGroupIds"
                            :disabled="isAdding || isFull || status !== 'loaded'"
                            @select="addWordGroup"
                        />
                    </div>
                    <div>
                        <label for="prepare-group-collection" class="block text-sm font-medium">{{ $t('games.prepare.addGroupCollection') }}</label>
                        <ItemSearch
                            :key="`collections-${language}`"
                            class="mt-1"
                            input-id="prepare-group-collection"
                            :search="searchGroupCollections"
                            :placeholder="$t('games.prepare.groupCollectionPlaceholder')"
                            :empty-message="$t('games.prepare.groupCollectionEmpty')"
                            :disabled="isAdding || isFull || status !== 'loaded'"
                            @select="addGroupCollection"
                        />
                    </div>
                </div>

                <p v-if="status === 'loading'" class="text-sm text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>
                <p v-else-if="status === 'failed'" role="alert" class="text-sm text-red-600 dark:text-red-400">
                    {{ $t('games.prepare.restoreFailed') }}
                    <button type="button" class="underline" @click="restore">{{ $t('common.retry') }}</button>
                </p>
                <p v-else-if="wordGroups.length === 0" class="text-sm text-zinc-500 dark:text-zinc-400">{{ $t('games.prepare.empty') }}</p>
                <div v-else>
                    <h3 class="text-sm font-medium">
                        {{ $t('games.prepare.selected', { n: wordGroups.length }, wordGroups.length) }}
                        <span class="font-normal text-zinc-500 dark:text-zinc-400">
                            · {{ $t('games.prepare.wordsCount', { n: numberFormat.format(words.length) }, words.length) }}
                        </span>
                    </h3>
                    <ul class="mt-2 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                        <li v-for="wordGroup in wordGroups" :key="wordGroup.id" :class="cardGridItemClass">
                            <WordGroupCard :word-group="wordGroup">
                                <template #footer>
                                    <button
                                        type="button"
                                        class="relative z-10 inline-flex items-center gap-1.5 rounded font-medium hover:text-red-600 dark:hover:text-red-400"
                                        :aria-label="$t('games.prepare.remove', { name: wordGroup.name })"
                                        aria-haspopup="dialog"
                                        @click="removedWordGroup = wordGroup"
                                    >
                                        <AppIcon name="delete" />
                                        {{ $t('games.prepare.removeButton') }}
                                    </button>
                                </template>
                            </WordGroupCard>
                        </li>
                    </ul>
                    <div class="mt-4 flex flex-col sm:flex-row sm:justify-end">
                        <WordsExportButton :words="words" :may-contain-duplicates="wordGroups.length > 1" />
                    </div>
                </div>
            </div>
        </section>

        <div v-if="wordGroups.length > 0" class="mt-6">
            <RouterLink
                v-if="auth.isVerified"
                :to="{ name: 'games.plan', query: { lang: language, groups: wordGroupIds.join(',') } }"
                :class="[accentButtonClass, 'w-full']"
            >
                <AppIcon name="calendar" />
                {{ $t('games.prepare.plan') }}
            </RouterLink>
            <SignInCallout v-else :message="auth.isAuthenticated ? $t('games.prepare.planVerify') : $t('games.prepare.planGuest')" />
        </div>

        <ConfirmDialog
            :open="removedWordGroup !== null"
            :title="$t('games.prepare.removeConfirm.title', { name: removedWordGroup?.name ?? '' })"
            :message="$t('games.prepare.removeConfirm.message')"
            :confirm-label="$t('games.prepare.removeButton')"
            @update:open="removedWordGroup = null"
            @confirm="confirmRemoval"
        />
    </AppLayout>
</template>
