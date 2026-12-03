<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { fetchGroupCollectionExport, fetchWordGroupsExport, type ExportedWordGroup } from '@/api/exports';
import { fetchGroupCollectionSearchResults, fetchWordGroupSearchResults } from '@/api/search';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import GameFormDialog from '@/components/GameFormDialog.vue';
import ItemSearch from '@/components/ItemSearch.vue';
import LanguageField from '@/components/LanguageField.vue';
import WordListExport from '@/components/WordListExport.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { CONTENT_LOCALES, preferredContentLanguage } from '@/lib/contentLanguage';
import { intlLocale } from '@/lib/i18n';
import { listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import { useAuthStore } from '@/stores/auth';
import type { Game, GroupCollection, Locale, WordGroup } from '@/types/models';

/** As many groups as a game takes (`App\Models\Game::MAX_WORD_GROUPS`). */
const MAX_WORD_GROUPS = 50;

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

function isContentLocale(value: unknown): value is Locale {
    return CONTENT_LOCALES.includes(value as Locale);
}

const language = ref<Locale>(isContentLocale(route.query.lang) ? route.query.lang : preferredContentLanguage());
/** The groups added, in the order they were added, with their words. */
const wordGroups = ref<ExportedWordGroup[]>([]);
const status = ref<'loading' | 'loaded' | 'failed'>('loading');
const isAdding = ref(false);

const wordGroupIds = computed(() => wordGroups.value.map((wordGroup) => wordGroup.id));
const isFull = computed(() => wordGroups.value.length >= MAX_WORD_GROUPS);
/** Words of every group, sorted by name, duplicates kept (the export options deal with them). */
const words = computed(() =>
    wordGroups.value.flatMap((wordGroup) => wordGroup.words).sort((a, b) => a.name.localeCompare(b.name, intlLocale())),
);

/** Restores the selection of the address: the groups the user can still see, in the language chosen. */
async function restore(): Promise<void> {
    const ids = String(route.query.groups ?? '')
        .split(',')
        .filter(Boolean)
        .slice(0, MAX_WORD_GROUPS);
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
function add(added: ExportedWordGroup[]): number {
    const fresh = added.filter((wordGroup) => !wordGroupIds.value.includes(wordGroup.id));
    const kept = fresh.slice(0, MAX_WORD_GROUPS - wordGroups.value.length);
    wordGroups.value = [...wordGroups.value, ...kept];
    if (kept.length < fresh.length) {
        showToast(t('games.prepare.tooManyGroups', { max: MAX_WORD_GROUPS }), 'error', 6000);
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
        const added = add(await fetchGroupCollectionExport(groupCollection.id));
        showToast(t('games.prepare.groupsAdded', { n: added }, added));
    } catch {
        showToast(t('games.prepare.addFailed'), 'error');
    } finally {
        isAdding.value = false;
    }
}

function remove(id: string): void {
    wordGroups.value = wordGroups.value.filter((wordGroup) => wordGroup.id !== id);
}

const isExportOpen = ref(false);
const isPlanning = ref(false);

async function onPlanned(game: Game): Promise<void> {
    await router.push({ name: 'games.show', params: { id: game.id } });
    showToast(t('games.form.scheduled'));
}

const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));
</script>

<template>
    <AppLayout>
        <h1 class="mt-2 text-2xl font-semibold">{{ $t('games.prepare.title') }}</h1>
        <p class="mt-1 text-zinc-600 dark:text-zinc-400">{{ $t('games.prepare.description') }}</p>

        <section class="mt-6" :class="listPanelClass" aria-labelledby="prepare-content-title">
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
                    <ul class="mt-2 divide-y divide-zinc-100 dark:divide-zinc-800 rounded-lg border border-zinc-200 dark:border-zinc-800">
                        <li v-for="wordGroup in wordGroups" :key="wordGroup.id" class="flex items-center gap-3 px-3 py-2 text-sm">
                            <RouterLink
                                :to="{ name: 'word-groups.show', params: { id: wordGroup.id } }"
                                class="min-w-0 flex-1 truncate font-medium hover:underline"
                            >
                                {{ wordGroup.name }}
                            </RouterLink>
                            <span class="shrink-0 text-zinc-500 dark:text-zinc-400">
                                {{ $t('games.prepare.wordsCount', { n: numberFormat.format(wordGroup.words.length) }, wordGroup.words.length) }}
                            </span>
                            <button
                                type="button"
                                class="shrink-0 rounded p-1 text-zinc-500 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-red-600 dark:hover:text-red-400"
                                :aria-label="$t('games.prepare.remove', { name: wordGroup.name })"
                                @click="remove(wordGroup.id)"
                            >
                                <AppIcon name="delete" />
                            </button>
                        </li>
                    </ul>
                </div>
            </div>
        </section>

        <div v-if="wordGroups.length > 0" class="mt-6 flex flex-wrap gap-2">
            <button type="button" :class="primaryButtonClass" :aria-expanded="isExportOpen" aria-controls="prepare-export" @click="isExportOpen = !isExportOpen">
                <AppIcon name="export" />
                {{ $t('games.prepare.export') }}
                <!-- Points down while the panel is closed, up once it is open under the button. -->
                <svg
                    aria-hidden="true"
                    viewBox="0 0 20 20"
                    fill="currentColor"
                    class="size-4 transition-transform motion-reduce:transition-none"
                    :class="{ 'rotate-180': isExportOpen }"
                >
                    <path fill-rule="evenodd" d="M5.22 8.22a.75.75 0 0 1 1.06 0L10 11.94l3.72-3.72a.75.75 0 1 1 1.06 1.06l-4.25 4.25a.75.75 0 0 1-1.06 0L5.22 9.28a.75.75 0 0 1 0-1.06Z" clip-rule="evenodd" />
                </svg>
            </button>
            <button v-if="auth.isVerified" type="button" :class="secondaryButtonClass" aria-haspopup="dialog" @click="isPlanning = true">
                <AppIcon name="calendar" />
                {{ $t('games.prepare.plan') }}
            </button>
        </div>
        <p v-if="wordGroups.length > 0 && !auth.isVerified" class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
            {{ auth.isAuthenticated ? $t('games.prepare.planVerify') : $t('games.prepare.planGuest') }}
        </p>

        <!-- The panel slides down from the button. -->
        <Transition
            enter-active-class="transition duration-200 ease-out motion-reduce:transition-none"
            enter-from-class="-translate-y-2 opacity-0"
            leave-active-class="transition duration-150 ease-in motion-reduce:transition-none"
            leave-to-class="-translate-y-2 opacity-0"
        >
            <div v-if="isExportOpen && wordGroups.length > 0" id="prepare-export" class="mt-4 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4 shadow-sm">
                <WordListExport :words="words" :may-contain-duplicates="wordGroups.length > 1" />
            </div>
        </Transition>

        <GameFormDialog
            v-if="auth.isVerified"
            v-model:open="isPlanning"
            :preparation="{ language, wordGroupIds }"
            @saved="onPlanned"
        />
    </AppLayout>
</template>
