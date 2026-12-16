<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { fetchWordGroupsExport, type PreparedWordGroup } from '@/api/exports';
import { fetchGame } from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import GameForm from '@/components/GameForm.vue';
import LoadError from '@/components/LoadError.vue';
import SiteVersionNote from '@/components/SiteVersionNote.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import WordGroupPickerDialog from '@/components/WordGroupPickerDialog.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { GAME_MAX_WORD_GROUPS, preparedWordGroupIds } from '@/lib/games';
import { cardGridItemClass } from '@/lib/cards';
import { intlLocale } from '@/lib/i18n';
import { listPanelClass } from '@/lib/sections';
import { currentSiteVersion } from '@/lib/siteVersion';
import type { Game, WordGroup } from '@/types/models';

/**
 * Page creating a game in the language of the version of the site: the groups its words come from, chosen in a
 * dialog like the Explorer (`WordGroupPickerDialog`), one by one or from a collection, and taken out there too. The selection lives in the
 * address (`?groups=id,id`), so that it survives a reload and can be shared; nothing is saved. Members plan the game
 * in the form under the groups, which can still change meanwhile: its date, details, place and export settings (the
 * words are exported on the page of the game once planned). A former game planned again (`?from=id`, with its groups)
 * fills its title, visibility and text; a day chosen in the calendar of the games (`?date=YYYY-MM-DD`) is the date offered.
 */
const route = useRoute();
const router = useRouter();
const { showToast } = useToasts();
const { t } = useI18n();

usePageTitle(() => t('games.prepare.title'));

/** The language of the game: that of the version of the site. */
const language = computed(() => currentSiteVersion());
/** The groups added, in the order they were added, with their words. */
const wordGroups = ref<PreparedWordGroup[]>([]);
const status = ref<'loading' | 'loaded' | 'failed'>('loading');
const isPickerOpen = ref(false);
const isSavingGroups = ref(false);
const draftWordGroups = ref<WordGroup[]>([]);
const draftWordGroupIds = computed(() => draftWordGroups.value.map((wordGroup) => wordGroup.id));

watch(isPickerOpen, (open) => {
    if (open) {
        draftWordGroups.value = [...wordGroups.value];
    }
});

const wordGroupIds = computed(() => wordGroups.value.map((wordGroup) => wordGroup.id));
/** The groups of the game planned, whose names make its title. */
const plannedWordGroups = computed(() =>
    wordGroups.value.map((wordGroup) => ({ id: wordGroup.id, name: wordGroup.name, wordsCount: wordGroup.words.length })),
);
/** Words of every group, sorted by name, duplicates kept (the export options deal with them). */
const words = computed(() =>
    wordGroups.value.flatMap((wordGroup) => wordGroup.words).sort((a, b) => a.name.localeCompare(b.name, intlLocale())),
);
const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));
const pickerWordsCount = computed(() => {
    const byId = new Map(wordGroups.value.map((wordGroup) => [wordGroup.id, wordGroup.words.length]));

    return draftWordGroups.value.reduce((total, wordGroup) => total + (byId.get(wordGroup.id) ?? wordGroup.words_count ?? 0), 0);
});
const pickerSummary = computed(
    () =>
        `${t('games.prepare.selected', { n: draftWordGroups.value.length }, draftWordGroups.value.length)} · ${t(
            'games.prepare.wordsCount',
            { n: numberFormat.value.format(pickerWordsCount.value) },
            pickerWordsCount.value,
        )}`,
);

/** The day chosen in the calendar of the games, offered as the game's date; left out when malformed. */
const plannedDay = computed(() => (typeof route.query.date === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(route.query.date) ? route.query.date : undefined));

/** The former game planned again, whose details fill the form; left out when it cannot be loaded. */
const templateGame = ref<Game | null>(null);

async function loadTemplateGame(): Promise<void> {
    const id = typeof route.query.from === 'string' ? route.query.from : null;
    if (id === null) {
        return;
    }
    try {
        templateGame.value = await fetchGame(id);
    } catch {
        templateGame.value = null;
    }
}

const summary = computed(
    () =>
        `${t('games.prepare.selected', { n: wordGroups.value.length }, wordGroups.value.length)} · ${t(
            'games.prepare.wordsCount',
            { n: numberFormat.value.format(words.value.length) },
            words.value.length,
        )}`,
);

/** Restores the selection of the address: the groups the user can still see, in the language of the game. With a former
 * game to plan again, the planning unfolds at once.
 */
async function restore(): Promise<void> {
    const ids = preparedWordGroupIds(route.query.groups);
    status.value = 'loading';
    try {
        const [loaded] = await Promise.all([ids.length > 0 ? fetchWordGroupsExport(ids) : Promise.resolve([]), loadTemplateGame()]);
        const byId = new Map(loaded.filter((wordGroup) => wordGroup.language === language.value).map((wordGroup) => [wordGroup.id, wordGroup]));
        wordGroups.value = ids.flatMap((id) => byId.get(id) ?? []);
        status.value = 'loaded';
        if (templateGame.value !== null) {
            formKey.value++;
        }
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
    void router.replace({ query: { ...route.query, groups: wordGroupIds.value.join(',') || undefined } });
});

/** Another version of the site (footer) keeps the groups of its language only. */
watch(language, restore);

/** Selects or unselects a group in the draft without loading or applying it yet. */
function toggleDraftWordGroup(wordGroup: WordGroup): void {
    if (draftWordGroupIds.value.includes(wordGroup.id)) {
        draftWordGroups.value = draftWordGroups.value.filter((selected) => selected.id !== wordGroup.id);

        return;
    }
    if (draftWordGroups.value.length >= GAME_MAX_WORD_GROUPS) {
        showToast(t('games.prepare.tooManyGroups', { max: GAME_MAX_WORD_GROUPS }), 'error', 6000);

        return;
    }
    draftWordGroups.value = [...draftWordGroups.value, wordGroup];
}

/** Selects all missing groups from an opened collection in the draft, up to the maximum allowed. */
function addDraftWordGroups(added: WordGroup[]): void {
    const fresh = added.filter((wordGroup) => !draftWordGroupIds.value.includes(wordGroup.id));
    const room = GAME_MAX_WORD_GROUPS - draftWordGroups.value.length;
    const kept = fresh.slice(0, Math.max(room, 0));
    if (kept.length < fresh.length) {
        showToast(t('games.prepare.tooManyGroups', { max: GAME_MAX_WORD_GROUPS }), 'error', 6000);
    }
    if (kept.length > 0) {
        draftWordGroups.value = [...draftWordGroups.value, ...kept];
    }
}

/** Applies the draft selection to the game, loading the words of newly added groups before closing the dialog. */
async function applyWordGroups(): Promise<void> {
    if (isSavingGroups.value) {
        return;
    }
    const existingById = new Map(wordGroups.value.map((wordGroup) => [wordGroup.id, wordGroup]));
    const toAddIds = draftWordGroupIds.value.filter((id) => !existingById.has(id));

    if (toAddIds.length === 0) {
        wordGroups.value = draftWordGroupIds.value.flatMap((id) => existingById.get(id) ?? []);
        isPickerOpen.value = false;

        return;
    }

    isSavingGroups.value = true;
    try {
        const loaded = await fetchWordGroupsExport(toAddIds);
        const loadedById = new Map(loaded.map((wordGroup) => [wordGroup.id, wordGroup]));
        wordGroups.value = draftWordGroupIds.value.flatMap((id) => existingById.get(id) ?? loadedById.get(id) ?? []);
        isPickerOpen.value = false;
    } catch {
        showToast(t('games.prepare.addFailed'), 'error');
    } finally {
        isSavingGroups.value = false;
    }
}

/* Planning, under the groups. */

const isProcessing = ref(false);
/** Changed once a former game is loaded, so that the form is mounted again with its details. */
const formKey = ref(0);

async function onPlanned(game: Game): Promise<void> {
    await router.push({ name: 'games.show', params: { id: game.id } });
    showToast(t('games.form.scheduled'));
}
</script>

<template>
    <AppLayout>
        <h1 class="text-2xl font-semibold">{{ $t('games.prepare.title') }}</h1>
        <SiteVersionNote class="mt-1" message="createdIn.game" />

        <!-- One white panel: the form's sections, the words of the game, then the button creating it. -->
        <div class="mt-6" :class="listPanelClass">
            <p v-if="status === 'loading'" class="text-sm text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>
            <LoadError v-else-if="status === 'failed'" :message="$t('games.prepare.restoreFailed')" @retry="restore" />
            <template v-else>
                <div>
                    <GameForm
                        :key="formKey"
                        v-model:processing="isProcessing"
                        class="text-sm"
                        form-id="plan-game-form"
                        :preparation="{ language, wordGroups: plannedWordGroups }"
                        :template="templateGame ?? undefined"
                        :day="plannedDay"
                        @saved="onPlanned"
                    />
                    <section class="mt-6 border-t border-zinc-200 pt-6 dark:border-zinc-800" aria-labelledby="prepare-content-title">
                        <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-2">
                            <h2 id="prepare-content-title" class="text-base font-semibold">
                                {{ $t('games.prepare.content') }}
                                <span v-if="wordGroups.length > 0" class="font-normal text-zinc-500 dark:text-zinc-400">({{ summary }})</span>
                            </h2>
                            <button
                                type="button"
                                :class="secondaryButtonClass"
                                aria-haspopup="dialog"
                                @click="isPickerOpen = true"
                            >
                                <AppIcon :name="wordGroups.length === 0 ? 'plus' : 'manage'" />
                                {{ wordGroups.length === 0 ? $t('games.prepare.addGroups') : $t('games.prepare.manageGroups') }}
                            </button>
                        </div>

                        <div class="mt-4">
                            <p
                                v-if="wordGroups.length === 0"
                                class="rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 p-8 text-center text-sm text-zinc-500 dark:text-zinc-400"
                            >
                                {{ $t('games.prepare.empty') }}
                            </p>
                            <template v-else>
                                <ul class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                                    <li v-for="wordGroup in wordGroups" :key="wordGroup.id" :class="cardGridItemClass">
                                        <WordGroupCard :word-group="wordGroup" />
                                    </li>
                                </ul>
                            </template>
                        </div>
                    </section>
                    <div class="mt-6 flex justify-end">
                        <button
                            type="submit"
                            form="plan-game-form"
                            :disabled="isProcessing || wordGroups.length === 0 || isSavingGroups"
                            :class="primaryButtonClass"
                        >
                            {{ isProcessing ? $t('games.form.processing') : $t('games.form.submit.schedule') }}
                        </button>
                    </div>
                </div>
            </template>
        </div>

        <WordGroupPickerDialog
            v-model:open="isPickerOpen"
            :title="$t('games.prepare.pickerTitle')"
            :language="language"
            :selected-ids="draftWordGroupIds"
            :selected-groups="draftWordGroups"
            :pending-ids="[]"
            :summary="pickerSummary"
            is-confirmable
            :is-saving="isSavingGroups"
            :confirm-label="$t('games.find.filters.groups.apply')"
            @toggle="toggleDraftWordGroup"
            @add-all="addDraftWordGroups"
            @save="applyWordGroups"
        />
    </AppLayout>
</template>
