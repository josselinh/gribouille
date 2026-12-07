<script setup lang="ts">
import { computed, nextTick, onMounted, ref, useTemplateRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { fetchWordGroupsExport, type PreparedWordGroup } from '@/api/exports';
import { fetchGame } from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import GameForm from '@/components/GameForm.vue';
import SignInCallout from '@/components/SignInCallout.vue';
import SiteVersionNote from '@/components/SiteVersionNote.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import WordGroupPickerDialog from '@/components/WordGroupPickerDialog.vue';
import WordsExportButton from '@/components/WordsExportButton.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { accentButtonClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { GAME_MAX_WORD_GROUPS, preparedWordGroupIds } from '@/lib/games';
import { cardGridItemClass } from '@/lib/cards';
import { intlLocale } from '@/lib/i18n';
import { formPanelClass, listPanelHeaderClass } from '@/lib/sections';
import { currentSiteVersion } from '@/lib/siteVersion';
import { useAuthStore } from '@/stores/auth';
import type { Game, WordGroup } from '@/types/models';

/**
 * Page preparing a game in the language of the version of the site: the groups its words come from, chosen in a
 * dialog like the Explorer (`WordGroupPickerDialog`), one by one or from a collection, and taken out there too. The selection lives in the
 * address (`?groups=id,id`), so that it survives a reload and can be shared; nothing is saved. Its words are exported
 * for Skribbl.io, and members plan the game further down the page, the date and details unfolding under the groups,
 * which can still change meanwhile. A former game planned again (`?from=id`, with its groups) fills the details and
 * unfolds them from the start; a day chosen in the calendar of the games (`?date=YYYY-MM-DD`) is the date offered.
 */
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const { showToast } = useToasts();
const { t } = useI18n();

usePageTitle(() => t('games.prepare.title'));

/** The language of the game: that of the version of the site. */
const language = computed(() => currentSiteVersion());
/** The groups added, in the order they were added, with their words. */
const wordGroups = ref<PreparedWordGroup[]>([]);
const status = ref<'loading' | 'loaded' | 'failed'>('loading');
/** The groups being added, whose words are being loaded. */
const pendingIds = ref<string[]>([]);
const isPickerOpen = ref(false);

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
/** "3 groups · 120 words". */
const summary = computed(
    () =>
        `${t('games.prepare.selected', { n: wordGroups.value.length }, wordGroups.value.length)} · ${t(
            'games.prepare.wordsCount',
            { n: numberFormat.value.format(words.value.length) },
            words.value.length,
        )}`,
);

/** The day chosen in the calendar of the games, offered as the game's date; left out when malformed. */
const plannedDay = computed(() => (typeof route.query.date === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(route.query.date) ? route.query.date : undefined));

/** The former game planned again, whose details fill the form; left out when it cannot be loaded. */
const templateGame = ref<Game | null>(null);

async function loadTemplateGame(): Promise<void> {
    const id = typeof route.query.from === 'string' ? route.query.from : null;
    if (id === null || !auth.isVerified) {
        return;
    }
    try {
        templateGame.value = await fetchGame(id);
    } catch {
        templateGame.value = null;
    }
}

/**
 * Restores the selection of the address: the groups the user can still see, in the language of the game. With a former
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
        if (templateGame.value !== null && wordGroups.value.length > 0) {
            formKey.value++;
            isPlanning.value = true;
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

/**
 * Adds the groups not there yet, as many as the game still takes, once their words are loaded; tells when some did not
 * fit. Returns how many were added.
 */
async function add(added: WordGroup[]): Promise<number> {
    const fresh = added.filter((wordGroup) => !wordGroupIds.value.includes(wordGroup.id) && !pendingIds.value.includes(wordGroup.id));
    const room = GAME_MAX_WORD_GROUPS - wordGroups.value.length - pendingIds.value.length;
    const kept = fresh.slice(0, Math.max(room, 0)).map((wordGroup) => wordGroup.id);
    if (kept.length < fresh.length) {
        showToast(t('games.prepare.tooManyGroups', { max: GAME_MAX_WORD_GROUPS }), 'error', 6000);
    }
    if (kept.length === 0) {
        return 0;
    }
    pendingIds.value = [...pendingIds.value, ...kept];
    try {
        const loaded = await fetchWordGroupsExport(kept);
        const byId = new Map(loaded.map((wordGroup) => [wordGroup.id, wordGroup]));
        // In the order they were picked; a group removed meanwhile from the address' language is left out.
        const ready = kept.flatMap((id) => byId.get(id) ?? []).filter((wordGroup) => !wordGroupIds.value.includes(wordGroup.id));
        wordGroups.value = [...wordGroups.value, ...ready];

        return ready.length;
    } catch {
        showToast(t('games.prepare.addFailed'), 'error');

        return 0;
    } finally {
        pendingIds.value = pendingIds.value.filter((id) => !kept.includes(id));
    }
}

/** A group's card in the dialog: adds the group, or takes it out of the game (it can be added again at once). */
function toggle(wordGroup: WordGroup): void {
    if (wordGroupIds.value.includes(wordGroup.id)) {
        wordGroups.value = wordGroups.value.filter((selected) => selected.id !== wordGroup.id);
    } else {
        void add([wordGroup]);
    }
}

/** "Add all" in a collection opened in the dialog. */
async function addAll(added: WordGroup[]): Promise<void> {
    const count = await add(added);
    showToast(t('games.prepare.groupsAdded', { n: count }, count));
}

/* Planning, unfolded under the groups. */

const isPlanning = ref(false);
const isProcessing = ref(false);
/** Changed on each unfolding, so that the form is mounted again with its defaults. */
const formKey = ref(0);
const planSection = useTemplateRef<HTMLElement>('planSection');

/**
 * Unfolds the planning under the groups and scrolls to it. The focus goes to the section, which replaces the button,
 * rather than to the title field: that would bring up the keyboard on phones and select the offered title.
 */
async function startPlanning(): Promise<void> {
    formKey.value++;
    isPlanning.value = true;
    await nextTick();
    planSection.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    planSection.value?.focus({ preventScroll: true });
}

async function onPlanned(game: Game): Promise<void> {
    await router.push({ name: 'games.show', params: { id: game.id } });
    showToast(t('games.form.scheduled'));
}
</script>

<template>
    <AppLayout>
        <h1 class="mt-2 text-2xl font-semibold">{{ $t('games.prepare.title') }}</h1>
        <p class="mt-1 text-zinc-600 dark:text-zinc-400">{{ $t('games.prepare.description') }}</p>
        <SiteVersionNote class="mt-1" message="contentIn.items" />

        <section class="mt-6" :class="formPanelClass" aria-labelledby="prepare-content-title">
            <div :class="[listPanelHeaderClass, 'flex flex-wrap items-center justify-between gap-x-4 gap-y-2']">
                <h2 id="prepare-content-title" class="text-lg font-semibold">
                    {{ $t('games.prepare.content') }}
                    <span v-if="wordGroups.length > 0" class="text-base font-normal text-zinc-500 dark:text-zinc-400">({{ summary }})</span>
                </h2>
                <button
                    v-if="status === 'loaded'"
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
                <p v-if="status === 'loading'" class="text-sm text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>
                <p v-else-if="status === 'failed'" role="alert" class="text-sm text-red-600 dark:text-red-400">
                    {{ $t('games.prepare.restoreFailed') }}
                    <button type="button" class="underline" @click="restore">{{ $t('common.retry') }}</button>
                </p>
                <p
                    v-else-if="wordGroups.length === 0"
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
                    <div class="mt-4 flex flex-col sm:flex-row sm:justify-end">
                        <WordsExportButton :words="words" :may-contain-duplicates="wordGroups.length > 1" />
                    </div>
                </template>
            </div>
        </section>

        <template v-if="status === 'loaded' && (wordGroups.length > 0 || isPlanning)">
            <section v-if="isPlanning" ref="planSection" tabindex="-1" class="mt-6 scroll-mt-20 outline-none" :class="formPanelClass" aria-labelledby="plan-form-title">
                <div :class="listPanelHeaderClass">
                    <div>
                        <h2 id="plan-form-title" class="text-lg font-semibold">{{ $t('games.form.title.schedule') }}</h2>
                        <p class="mt-1 text-sm text-zinc-600 dark:text-zinc-400">{{ $t('games.prepare.planDescription') }}</p>
                    </div>
                </div>
                <GameForm
                    :key="formKey"
                    v-model:processing="isProcessing"
                    class="mt-4 text-sm"
                    form-id="plan-game-form"
                    :preparation="{ language, wordGroups: plannedWordGroups }"
                    :template="templateGame ?? undefined"
                    :day="plannedDay"
                    @saved="onPlanned"
                />
                <p v-if="wordGroups.length === 0" role="alert" class="mt-4 text-sm text-red-600 dark:text-red-400">{{ $t('games.prepare.planEmpty') }}</p>
                <div class="mt-6 flex flex-col-reverse gap-2 sm:flex-row sm:justify-end">
                    <button type="button" :class="secondaryButtonClass" :disabled="isProcessing" @click="isPlanning = false">
                        {{ $t('common.cancel') }}
                    </button>
                    <button
                        type="submit"
                        form="plan-game-form"
                        :disabled="isProcessing || wordGroups.length === 0 || pendingIds.length > 0"
                        :class="primaryButtonClass"
                    >
                        {{ isProcessing ? $t('games.form.processing') : $t('games.form.submit.schedule') }}
                    </button>
                </div>
            </section>
            <div v-else class="mt-6">
                <button v-if="auth.isVerified" type="button" :class="[accentButtonClass, 'w-full']" @click="startPlanning">
                    <AppIcon name="calendar" />
                    {{ $t('games.prepare.plan') }}
                    <AppIcon name="chevron-down" />
                </button>
                <SignInCallout v-else :message="auth.isAuthenticated ? $t('games.prepare.planVerify') : $t('games.prepare.planGuest')" />
            </div>
        </template>

        <WordGroupPickerDialog
            v-model:open="isPickerOpen"
            :title="$t('games.prepare.pickerTitle')"
            :language="language"
            :selected-ids="wordGroupIds"
            :pending-ids="pendingIds"
            :summary="summary"
            @toggle="toggle"
            @add-all="addAll"
        />
    </AppLayout>
</template>
