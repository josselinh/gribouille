<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { cancelGame, deleteGame, endGame, fetchGame, transferGameAndLeave, updateGameDetails } from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import GameForm from '@/components/GameForm.vue';
import GameFormSection from '@/components/GameFormSection.vue';
import GameViewers from '@/components/GameViewers.vue';
import LoadError from '@/components/LoadError.vue';
import ShareButton from '@/components/ShareButton.vue';
import VisibilityField from '@/components/VisibilityField.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { itemCrumb, useBreadcrumb } from '@/lib/breadcrumb';
import { dangerButtonClass, primaryButtonClass } from '@/lib/buttons';
import { GAME_DESCRIPTION_MAX_LENGTH, GAME_TITLE_MAX_LENGTH } from '@/lib/games';
import { generateGameTitle } from '@/lib/generatedTitle';
import { listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import { currentSiteVersion, moveToSiteVersionOf } from '@/lib/siteVersion';
import type { Game, Visibility } from '@/types/models';

/**
 * Page managing a game, for its organizer, like the edit pages of groups and collections: its details, dates, place,
 * link and rules (`GameForm`) until it starts, then its details, seats, link and duration until it ends; changing its
 * start or duration before it starts reschedules it, which the page warns about. A private game still to be played with
 * seats left is shared from its "Sharing" section, as groups and collections are, which also lists the users who see it
 * through its link, to take it away from them (`GameViewers`); once over, it is still shared there, so that others see
 * its results, while only its visibility changes. Its last section cancels the game
 * while it is to come or ongoing, and deletes it at any time, its players being told while it is still to be played.
 * Saving goes back to the page of the game (of the new one when rescheduled).
 */
const route = useRoute();
const router = useRouter();
const { showToast } = useToasts();
const { t } = useI18n();

const gameId = computed(() => String(route.params.id));
const game = ref<Game | null>(null);
const status = ref<'loading' | 'loaded' | 'not-found' | 'failed'>('loading');
/** The details edited for a game over or cancelled (see saveDetails()). */
const detailsTitle = ref('');
const detailsDescription = ref('');
const visibility = ref<Visibility>('public');

const title = computed(() => t('games.edit.title'));
useBreadcrumb(
    () => (game.value ? title.value : null),
    () => (game.value ? itemCrumb('games.show', game.value.id, game.value.title) : null),
);
usePageTitle(() => (game.value ? t('games.edit.pageTitle', { title: title.value, name: game.value.title }) : null));

function syncDetailsFields(loadedGame: Game): void {
    detailsTitle.value = loadedGame.title;
    detailsDescription.value = loadedGame.description ?? '';
    visibility.value = loadedGame.visibility;
}

async function load(): Promise<void> {
    status.value = 'loading';
    try {
        game.value = await fetchGame(gameId.value);
        syncDetailsFields(game.value);
        await moveToSiteVersionOf(router, game.value.language);
        status.value = 'loaded';
    } catch (error) {
        status.value = isAxiosError(error) && error.response?.status === 404 ? 'not-found' : 'failed';
    }
}

watch([gameId, currentSiteVersion], load, { immediate: true });

/** The form shows until the game ends; once started, its start, place and rules no longer change. */
const isEditable = computed(() => game.value?.can.update ?? false);
const canEditSchedule = computed(() => isEditable.value && game.value !== null && game.value.players_count <= 1);
const changesDetailsOnly = computed(() => game.value !== null && !game.value.can.update && game.value.can.update_details);
const hasStarted = computed(() => game.value !== null && game.value.can.update && !game.value.can.reschedule);
/** Shortly before it starts (its room opens on Gribouille), its place and rules no longer change. */
const hasLockedRules = computed(() => game.value !== null && game.value.can.update && !hasStarted.value && !game.value.can.edit_rules);
const isRulesProcessing = ref(false);
const isScheduleProcessing = ref(false);
const isDetailsProcessing = ref(false);
const isRescheduling = ref(false);

type EditTab = 'rules' | 'schedule' | 'details' | 'ending';
const activeTab = ref<EditTab>('rules');
const hasEndingActions = computed(
    () => Boolean(game.value && (game.value.can.cancel || game.value.can.transfer_and_leave || game.value.can.end || game.value.can.delete)),
);
const editTabs = computed<{ key: EditTab; labelKey: string }[]>(() => [
    ...(isEditable.value
        ? [
              { key: 'rules' as const, labelKey: 'games.form.sections.rules' },
              ...(canEditSchedule.value ? [{ key: 'schedule' as const, labelKey: 'games.form.sections.schedule' }] : []),
              { key: 'details' as const, labelKey: 'games.form.sections.details' },
          ]
        : changesDetailsOnly.value
          ? [{ key: 'details' as const, labelKey: 'games.form.sections.details' }]
          : []),
    ...(hasEndingActions.value ? [{ key: 'ending' as const, labelKey: 'games.edit.sections.ending' }] : []),
]);

watch(
    editTabs,
    (tabs) => {
        if (tabs.length > 0 && !tabs.some((tab) => tab.key === activeTab.value)) {
            activeTab.value = tabs[0]!.key;
        }
    },
    { immediate: true },
);

function backToGame(id: string): void {
    void router.push({ name: 'games.show', params: { id } });
}

async function onSaved(savedGame: Game, wasRescheduled: boolean): Promise<void> {
    game.value = savedGame;
    syncDetailsFields(savedGame);
    if (wasRescheduled) {
        await router.replace({ name: 'games.edit', params: { id: savedGame.id } });
    }
    showToast(wasRescheduled ? t('games.form.rescheduled') : t('games.form.edited'));
}

/* The title, description and visibility of a game over or cancelled. */
const isSavingDetails = ref(false);
const detailsErrors = ref<Partial<Record<'title' | 'description' | 'visibility', string>>>({});
const detailsFailure = ref<string | null>(null);
/** Once over or cancelled, the title, description and visibility still change. */
const isOver = computed(() => game.value?.status === 'past');
const autoTitle = computed(() =>
    game.value
        ? generateGameTitle(
              game.value.language,
              new Date(game.value.scheduled_at),
              (game.value.word_groups ?? []).map((group) => ({ name: group.name, wordsCount: group.words_count ?? 0 })),
          )
        : '',
);
const hasDetailsChanges = computed(
    () =>
        game.value !== null &&
        (detailsTitle.value !== game.value.title ||
            detailsDescription.value !== (game.value.description ?? '') ||
            visibility.value !== game.value.visibility),
);
const inputClass =
    'mt-1 block w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 py-2 text-sm text-zinc-900 dark:text-zinc-100 shadow-xs focus:border-brand-500 dark:focus:border-brand-400 focus:ring-1 focus:ring-brand-500 dark:focus:ring-brand-400 focus:outline-none aria-invalid:border-red-500';

async function saveDetails(): Promise<void> {
    if (!game.value) {
        return;
    }
    isSavingDetails.value = true;
    detailsErrors.value = {};
    detailsFailure.value = null;
    try {
        const updated = await updateGameDetails(game.value.id, {
            title: detailsTitle.value,
            description: detailsDescription.value,
            visibility: visibility.value,
        });
        game.value = updated;
        syncDetailsFields(updated);
        showToast(t('games.form.edited'));
    } catch (error) {
        if (isAxiosError(error) && error.response?.status === 422 && error.response.data?.errors) {
            const rawErrors = error.response.data.errors as Record<string, string[]>;
            detailsErrors.value = {
                title: rawErrors.title?.[0],
                description: rawErrors.description?.[0],
                visibility: rawErrors.visibility?.[0],
            };
        } else {
            detailsFailure.value = errorMessage(error, t('games.form.failed'));
        }
    } finally {
        isSavingDetails.value = false;
    }
}

/* Cancelling, transferring, ending and deleting. */
const isConfirmingCancel = ref(false);
const isCancelling = ref(false);
const isConfirmingTransfer = ref(false);
const isTransferring = ref(false);
const isConfirmingEnd = ref(false);
const isEnding = ref(false);
const isConfirmingDelete = ref(false);
const isDeleting = ref(false);
const actionError = ref<string | null>(null);

/** The message of a refusal, or a generic one. */
function errorMessage(error: unknown, fallback: string): string {
    if (isAxiosError(error) && error.response?.data?.message && [403, 422].includes(error.response.status)) {
        return String(error.response.data.message);
    }

    return fallback;
}

async function cancel(): Promise<void> {
    if (!game.value) {
        return;
    }
    isCancelling.value = true;
    actionError.value = null;
    try {
        await cancelGame(game.value.id);
        isConfirmingCancel.value = false;
        await router.push({ name: 'games.show', params: { id: game.value.id } });
        showToast(t('games.cancel.done'));
    } catch (error) {
        actionError.value = errorMessage(error, t('games.cancel.failed'));
    } finally {
        isCancelling.value = false;
    }
}

async function transferAndLeave(): Promise<void> {
    if (!game.value) {
        return;
    }
    isTransferring.value = true;
    actionError.value = null;
    const isPrivate = game.value.visibility === 'private';
    const id = game.value.id;
    try {
        await transferGameAndLeave(id);
        isConfirmingTransfer.value = false;
        await router.push(isPrivate ? { name: 'home' } : { name: 'games.show', params: { id } });
        showToast(t('games.transfer.done'));
    } catch (error) {
        actionError.value = errorMessage(error, t('games.transfer.failed'));
    } finally {
        isTransferring.value = false;
    }
}

async function end(): Promise<void> {
    if (!game.value) {
        return;
    }
    isEnding.value = true;
    actionError.value = null;
    try {
        await endGame(game.value.id);
        isConfirmingEnd.value = false;
        await router.push({ name: 'games.show', params: { id: game.value.id } });
        showToast(t('games.end.ended'));
    } catch (error) {
        actionError.value = errorMessage(error, t('games.form.failed'));
    } finally {
        isEnding.value = false;
    }
}

async function remove(): Promise<void> {
    if (!game.value) {
        return;
    }
    isDeleting.value = true;
    actionError.value = null;
    try {
        await deleteGame(game.value.id);
        isConfirmingDelete.value = false;
        await router.push({ name: 'home' });
        showToast(t('games.delete.done'));
    } catch (error) {
        actionError.value = errorMessage(error, t('games.delete.failed'));
    } finally {
        isDeleting.value = false;
    }
}

/** Sharing, cancelling or deleting, like the sections of the edit pages of groups and collections. */
const endingSectionClass = `mt-6 ${listPanelClass}`;
</script>

<template>
    <AppLayout>
        <p v-if="status === 'loading'" class="mt-4 text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>

        <div v-else-if="status === 'not-found'" class="mt-4">
            <h1 class="text-2xl font-semibold">{{ $t('games.show.notFound.title') }}</h1>
            <p class="mt-2 text-zinc-500 dark:text-zinc-400">{{ $t('games.show.notFound.description') }}</p>
        </div>

        <LoadError v-else-if="status === 'failed'" class="mt-4" :message="$t('games.show.loadFailed')" @retry="load" />

        <template v-else-if="game">
            <h1 class="text-2xl font-semibold">{{ title }}</h1>

            <p v-if="!game.is_organizer" class="mt-4 text-zinc-500 dark:text-zinc-400">{{ $t('games.edit.forbidden') }}</p>

            <template v-else>
                <template v-if="isEditable">
                    <p
                        v-if="hasStarted"
                        role="status"
                        class="mt-4 rounded-lg bg-amber-50 dark:bg-amber-950/40 px-3 py-2 text-sm text-amber-800 dark:text-amber-200"
                    >
                        {{ $t('games.edit.started') }}
                    </p>
                    <p
                        v-else-if="hasLockedRules"
                        role="status"
                        class="mt-4 rounded-lg bg-amber-50 dark:bg-amber-950/40 px-3 py-2 text-sm text-amber-800 dark:text-amber-200"
                    >
                        {{ $t('games.edit.rulesLocked') }}
                    </p>
                    <!-- Tabbed panel: rules, date & players, presentation, ending actions. -->
                    <div class="mt-6" :class="listPanelClass">
                        <nav class="mb-6 border-b border-zinc-200 pb-4 dark:border-zinc-800" :aria-label="title">
                            <div class="flex flex-wrap gap-2" role="tablist">
                                <button
                                    v-for="tab in editTabs"
                                    :key="tab.key"
                                    type="button"
                                    role="tab"
                                    :aria-selected="activeTab === tab.key"
                                    class="inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                                    :class="
                                        activeTab === tab.key
                                            ? 'border-brand-600 bg-brand-50 text-brand-800 dark:border-brand-400 dark:bg-brand-950/70 dark:text-brand-200'
                                            : 'border-zinc-200 bg-white text-zinc-600 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800'
                                    "
                                    @click="activeTab = tab.key"
                                >
                                    {{ $t(tab.labelKey) }}
                                </button>
                            </div>
                        </nav>

                        <div v-show="activeTab === 'rules'" role="tabpanel">
                            <GameForm
                                v-model:processing="isRulesProcessing"
                                class="text-sm"
                                form-id="edit-game-rules-form"
                                only-section="rules"
                                :game="game"
                                @saved="onSaved"
                            />
                            <div class="mt-6 flex justify-end">
                                <button type="submit" form="edit-game-rules-form" :disabled="isRulesProcessing" :class="primaryButtonClass">
                                    {{ isRulesProcessing ? $t('games.form.processing') : $t('games.form.submit.edit') }}
                                </button>
                            </div>
                        </div>

                        <div v-if="canEditSchedule" v-show="activeTab === 'schedule'" role="tabpanel">
                            <GameForm
                                v-model:processing="isScheduleProcessing"
                                v-model:rescheduling="isRescheduling"
                                class="text-sm"
                                form-id="edit-game-schedule-form"
                                only-section="schedule"
                                :game="game"
                                @saved="onSaved"
                            />
                            <p
                                v-if="isRescheduling"
                                role="status"
                                class="mt-4 rounded-lg bg-amber-50 dark:bg-amber-950/40 px-3 py-2 text-sm text-amber-800 dark:text-amber-200"
                            >
                                {{ $t('games.form.rescheduleNotice') }}
                            </p>
                            <div class="mt-6 flex justify-end">
                                <button type="submit" form="edit-game-schedule-form" :disabled="isScheduleProcessing" :class="primaryButtonClass">
                                    {{
                                        isScheduleProcessing
                                            ? $t('games.form.processing')
                                            : isRescheduling
                                              ? $t('games.form.submit.reschedule')
                                              : $t('games.form.submit.edit')
                                    }}
                                </button>
                            </div>
                        </div>

                        <div v-show="activeTab === 'details'" role="tabpanel">
                            <GameForm
                                v-model:processing="isDetailsProcessing"
                                class="text-sm"
                                form-id="edit-game-details-form"
                                only-section="details"
                                :game="game"
                                @saved="onSaved"
                            />
                            <div class="mt-6 flex justify-end">
                                <button type="submit" form="edit-game-details-form" :disabled="isDetailsProcessing" :class="primaryButtonClass">
                                    {{ isDetailsProcessing ? $t('games.form.processing') : $t('games.form.submit.edit') }}
                                </button>
                            </div>
                            <section v-if="game.can.manage_viewers" class="mt-6 border-t border-zinc-200 pt-6 dark:border-zinc-800" aria-labelledby="game-sharing-heading">
                                <div :class="listPanelHeaderClass">
                                    <h2 id="game-sharing-heading" class="text-lg font-semibold">{{ $t('games.edit.sections.sharing') }}</h2>
                                    <ShareButton v-if="game.can.share" kind="games" :id="game.id" :is-over="isOver" />
                                </div>
                                <p class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">
                                    {{ $t(game.can.share ? (isOver ? 'games.share.descriptionOver' : 'games.share.description') : 'games.share.full') }}
                                </p>
                                <GameViewers :game-id="game.id" :is-over="isOver" />
                            </section>
                        </div>

                        <div v-if="hasEndingActions" v-show="activeTab === 'ending'" role="tabpanel">
                            <ul class="space-y-1 text-sm text-zinc-500 dark:text-zinc-400">
                                <li v-if="game.can.cancel">{{ $t('games.edit.cancelHelp') }}</li>
                                <li v-if="game.can.transfer_and_leave">{{ $t('games.edit.transferHelp') }}</li>
                                <li v-if="game.can.end">{{ $t('games.edit.endHelp') }}</li>
                                <li v-if="game.can.delete">{{ game.can.cancel ? $t('games.edit.deleteHelpActive') : $t('games.edit.deleteHelp') }}</li>
                            </ul>
                            <div class="mt-6 flex flex-wrap justify-end gap-2">
                                <button v-if="game.can.cancel" type="button" :class="dangerButtonClass" aria-haspopup="dialog" @click="actionError = null; isConfirmingCancel = true">
                                    <AppIcon name="leave" />
                                    {{ $t('games.cancel.button') }}
                                </button>
                                <button v-if="game.can.transfer_and_leave" type="button" :class="dangerButtonClass" aria-haspopup="dialog" @click="actionError = null; isConfirmingTransfer = true">
                                    <AppIcon name="leave" />
                                    {{ $t('games.transfer.button') }}
                                </button>
                                <button v-if="game.can.end" type="button" :class="dangerButtonClass" aria-haspopup="dialog" @click="actionError = null; isConfirmingEnd = true">
                                    <AppIcon name="stop" />
                                    {{ $t('games.end.button') }}
                                </button>
                                <button v-if="game.can.delete" type="button" :class="dangerButtonClass" aria-haspopup="dialog" @click="actionError = null; isConfirmingDelete = true">
                                    <AppIcon name="delete" />
                                    {{ $t('games.delete.button') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </template>
                <template v-else-if="changesDetailsOnly">
                    <div class="mt-6" :class="listPanelClass">
                        <nav class="mb-6 border-b border-zinc-200 pb-4 dark:border-zinc-800" :aria-label="title">
                            <div class="flex flex-wrap gap-2" role="tablist">
                                <button
                                    v-for="tab in editTabs"
                                    :key="tab.key"
                                    type="button"
                                    role="tab"
                                    :aria-selected="activeTab === tab.key"
                                    class="inline-flex items-center gap-2 rounded-full border px-3 py-1.5 text-xs font-medium transition-colors focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                                    :class="
                                        activeTab === tab.key
                                            ? 'border-brand-600 bg-brand-50 text-brand-800 dark:border-brand-400 dark:bg-brand-950/70 dark:text-brand-200'
                                            : 'border-zinc-200 bg-white text-zinc-600 hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800'
                                    "
                                    @click="activeTab = tab.key"
                                >
                                    {{ $t(tab.labelKey) }}
                                </button>
                            </div>
                        </nav>

                        <div v-show="activeTab === 'details'" role="tabpanel">
                            <form class="text-sm" @submit.prevent="saveDetails">
                                <GameFormSection id="game-form-details" :title="$t('games.form.sections.details')">
                                    <div>
                                        <label for="game-title" class="block text-sm font-medium">{{ $t('games.form.gameTitle') }}</label>
                                        <input
                                            id="game-title"
                                            v-model="detailsTitle"
                                            type="text"
                                            :maxlength="GAME_TITLE_MAX_LENGTH"
                                            :placeholder="autoTitle"
                                            :class="inputClass"
                                            :aria-invalid="detailsErrors.title ? true : undefined"
                                            aria-describedby="game-title-hint game-title-error"
                                        />
                                        <p id="game-title-hint" class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ $t('games.form.gameTitleHint') }}</p>
                                        <p v-if="detailsErrors.title" id="game-title-error" class="mt-1 text-sm text-red-600 dark:text-red-400">
                                            {{ detailsErrors.title }}
                                        </p>
                                    </div>
                                    <VisibilityField
                                        v-model="visibility"
                                        :error="detailsErrors.visibility"
                                        :descriptions="{ public: $t('games.form.visibility.public'), private: $t('games.form.visibility.private') }"
                                    />
                                    <div>
                                        <label for="game-description" class="block text-sm font-medium">{{ $t('games.form.description') }}</label>
                                        <textarea
                                            id="game-description"
                                            v-model="detailsDescription"
                                            rows="3"
                                            :maxlength="GAME_DESCRIPTION_MAX_LENGTH"
                                            :placeholder="$t('games.form.descriptionPlaceholder')"
                                            :class="[inputClass, 'resize-y']"
                                            :aria-invalid="detailsErrors.description ? true : undefined"
                                            aria-describedby="game-description-error"
                                        ></textarea>
                                        <p v-if="detailsErrors.description" id="game-description-error" class="mt-1 text-sm text-red-600 dark:text-red-400">
                                            {{ detailsErrors.description }}
                                        </p>
                                    </div>
                                </GameFormSection>
                                <p v-if="detailsFailure" role="alert" class="mt-4 text-red-600 dark:text-red-400">{{ detailsFailure }}</p>
                                <div class="mt-6 flex justify-end">
                                    <button type="submit" :disabled="isSavingDetails || !hasDetailsChanges" :class="primaryButtonClass">
                                        {{ isSavingDetails ? $t('games.form.processing') : $t('games.form.submit.edit') }}
                                    </button>
                                </div>
                            </form>
                            <section v-if="game.can.manage_viewers" class="mt-6 border-t border-zinc-200 pt-6 dark:border-zinc-800" aria-labelledby="game-sharing-heading">
                                <div :class="listPanelHeaderClass">
                                    <h2 id="game-sharing-heading" class="text-lg font-semibold">{{ $t('games.edit.sections.sharing') }}</h2>
                                    <ShareButton v-if="game.can.share" kind="games" :id="game.id" :is-over="isOver" />
                                </div>
                                <p class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">
                                    {{ $t(game.can.share ? (isOver ? 'games.share.descriptionOver' : 'games.share.description') : 'games.share.full') }}
                                </p>
                                <GameViewers :game-id="game.id" :is-over="isOver" />
                            </section>
                        </div>

                        <div v-if="hasEndingActions" v-show="activeTab === 'ending'" role="tabpanel">
                            <ul class="space-y-1 text-sm text-zinc-500 dark:text-zinc-400">
                                <li v-if="game.can.delete">{{ $t('games.edit.deleteHelp') }}</li>
                            </ul>
                            <div class="mt-6 flex flex-wrap justify-end gap-2">
                                <button v-if="game.can.delete" type="button" :class="dangerButtonClass" aria-haspopup="dialog" @click="actionError = null; isConfirmingDelete = true">
                                    <AppIcon name="delete" />
                                    {{ $t('games.delete.button') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </template>
                <p v-else class="mt-4 text-zinc-500 dark:text-zinc-400">{{ $t('games.edit.closed') }}</p>

                <section
                    v-if="!isEditable && !changesDetailsOnly && hasEndingActions"
                    :class="endingSectionClass"
                    aria-labelledby="game-ending-heading"
                >
                    <div :class="listPanelHeaderClass">
                        <h2 id="game-ending-heading" class="text-lg font-semibold">{{ $t('games.edit.sections.ending') }}</h2>
                    </div>
                    <ul class="mt-4 space-y-1 text-sm text-zinc-500 dark:text-zinc-400">
                        <li v-if="game.can.cancel">{{ $t('games.edit.cancelHelp') }}</li>
                        <li v-if="game.can.transfer_and_leave">{{ $t('games.edit.transferHelp') }}</li>
                        <li v-if="game.can.end">{{ $t('games.edit.endHelp') }}</li>
                        <li v-if="game.can.delete">{{ game.can.cancel ? $t('games.edit.deleteHelpActive') : $t('games.edit.deleteHelp') }}</li>
                    </ul>
                    <div class="mt-4 flex flex-wrap justify-end gap-2">
                        <button v-if="game.can.cancel" type="button" :class="dangerButtonClass" aria-haspopup="dialog" @click="actionError = null; isConfirmingCancel = true">
                            <AppIcon name="leave" />
                            {{ $t('games.cancel.button') }}
                        </button>
                        <button v-if="game.can.transfer_and_leave" type="button" :class="dangerButtonClass" aria-haspopup="dialog" @click="actionError = null; isConfirmingTransfer = true">
                            <AppIcon name="leave" />
                            {{ $t('games.transfer.button') }}
                        </button>
                        <button v-if="game.can.end" type="button" :class="dangerButtonClass" aria-haspopup="dialog" @click="actionError = null; isConfirmingEnd = true">
                            <AppIcon name="stop" />
                            {{ $t('games.end.button') }}
                        </button>
                        <button v-if="game.can.delete" type="button" :class="dangerButtonClass" aria-haspopup="dialog" @click="actionError = null; isConfirmingDelete = true">
                            <AppIcon name="delete" />
                            {{ $t('games.delete.button') }}
                        </button>
                    </div>
                </section>
            </template>

            <ConfirmDialog
                v-model:open="isConfirmingCancel"
                :title="$t('games.cancel.confirmTitle')"
                :message="$t('games.cancel.confirmMessage')"
                :confirm-label="$t('games.cancel.button')"
                :processing-label="$t('games.cancel.processing')"
                :is-processing="isCancelling"
                :error="actionError"
                @confirm="cancel"
            />
            <ConfirmDialog
                v-model:open="isConfirmingTransfer"
                :title="$t('games.transfer.confirmTitle')"
                :message="$t('games.transfer.confirmMessage')"
                :confirm-label="$t('games.transfer.button')"
                :processing-label="$t('games.transfer.processing')"
                :is-processing="isTransferring"
                :error="actionError"
                @confirm="transferAndLeave"
            />
            <ConfirmDialog
                v-model:open="isConfirmingEnd"
                :title="$t('games.end.title')"
                :message="$t('games.end.messageRoom')"
                :confirm-label="$t('games.end.button')"
                :processing-label="$t('games.form.processing')"
                :is-processing="isEnding"
                :error="actionError"
                @confirm="end"
            />
            <ConfirmDialog
                v-model:open="isConfirmingDelete"
                :title="$t('games.delete.confirmTitle')"
                :message="$t('games.delete.confirmMessage')"
                :confirm-label="$t('games.delete.button')"
                :processing-label="$t('games.delete.processing')"
                :is-processing="isDeleting"
                :error="actionError"
                @confirm="remove"
            />
        </template>
    </AppLayout>
</template>
