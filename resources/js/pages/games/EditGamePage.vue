<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import { cancelGame, deleteGame, fetchGame, updateGameVisibility } from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import GameForm from '@/components/GameForm.vue';
import GameViewers from '@/components/GameViewers.vue';
import LoadError from '@/components/LoadError.vue';
import ShareButton from '@/components/ShareButton.vue';
import VisibilityField from '@/components/VisibilityField.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { itemCrumb, useBreadcrumb } from '@/lib/breadcrumb';
import { dangerButtonClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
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
/** The visibility chosen for a game over (see saveVisibility()). */
const visibility = ref<Visibility>('public');

const title = computed(() => t('games.edit.title'));
useBreadcrumb(
    () => (game.value ? title.value : null),
    () => (game.value ? itemCrumb('games.show', game.value.id, game.value.title) : null),
);
usePageTitle(() => (game.value ? t('games.edit.pageTitle', { title: title.value, name: game.value.title }) : null));

async function load(): Promise<void> {
    status.value = 'loading';
    try {
        game.value = await fetchGame(gameId.value);
        visibility.value = game.value.visibility;
        await moveToSiteVersionOf(router, game.value.language);
        status.value = 'loaded';
    } catch (error) {
        status.value = isAxiosError(error) && error.response?.status === 404 ? 'not-found' : 'failed';
    }
}

watch([gameId, currentSiteVersion], load, { immediate: true });

/** The form shows until the game ends; once started, its start, place and rules no longer change. */
const isEditable = computed(() => game.value?.can.update ?? false);
const hasStarted = computed(() => game.value !== null && game.value.can.update && !game.value.can.reschedule);
/** Shortly before it starts (its room opens on Gribouille), its place and rules no longer change. */
const hasLockedRules = computed(() => game.value !== null && game.value.can.update && !hasStarted.value && !game.value.can.edit_rules);
const isProcessing = ref(false);
const isRescheduling = ref(false);

function backToGame(id: string): void {
    void router.push({ name: 'games.show', params: { id } });
}

async function onSaved(savedGame: Game, wasRescheduled: boolean): Promise<void> {
    await router.push({ name: 'games.show', params: { id: savedGame.id } });
    showToast(wasRescheduled ? t('games.form.rescheduled') : t('games.form.edited'));
}

/* The visibility of a game over, the only thing that still changes. */
const isSavingVisibility = ref(false);
const visibilityError = ref<string | null>(null);
/** Once over, the visibility alone still changes, unless the game was cancelled. */
const isOver = computed(() => game.value?.status === 'past');
const changesVisibilityOnly = computed(() => game.value !== null && !game.value.can.update && game.value.can.change_visibility);

async function saveVisibility(): Promise<void> {
    if (!game.value) {
        return;
    }
    isSavingVisibility.value = true;
    visibilityError.value = null;
    try {
        await updateGameVisibility(game.value.id, visibility.value);
        await router.push({ name: 'games.show', params: { id: game.value.id } });
        showToast(t('games.form.edited'));
    } catch (error) {
        visibilityError.value = errorMessage(error, t('games.form.failed'));
    } finally {
        isSavingVisibility.value = false;
    }
}

/* Cancelling and deleting. */
const isConfirmingCancel = ref(false);
const isCancelling = ref(false);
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
                    <!-- One white panel: the form's sections, then its buttons. -->
                    <div class="mt-6" :class="listPanelClass">
                        <GameForm
                            v-model:processing="isProcessing"
                            v-model:rescheduling="isRescheduling"
                            class="text-sm"
                            form-id="edit-game-form"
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
                        <div class="mt-6 flex justify-end gap-2">
                            <button type="button" :class="secondaryButtonClass" :disabled="isProcessing" @click="backToGame(game.id)">
                                {{ $t('common.cancel') }}
                            </button>
                            <button type="submit" form="edit-game-form" :disabled="isProcessing" :class="primaryButtonClass">
                                {{
                                    isProcessing
                                        ? $t('games.form.processing')
                                        : isRescheduling
                                          ? $t('games.form.submit.reschedule')
                                          : $t('games.form.submit.edit')
                                }}
                            </button>
                        </div>
                    </div>
                </template>
                <template v-else-if="changesVisibilityOnly">
                    <p role="status" class="mt-4 rounded-lg bg-amber-50 dark:bg-amber-950/40 px-3 py-2 text-sm text-amber-800 dark:text-amber-200">
                        {{ $t('games.edit.over') }}
                    </p>
                    <form class="mt-6 text-sm" :class="listPanelClass" @submit.prevent="saveVisibility">
                        <VisibilityField
                            v-model="visibility"
                            :error="visibilityError ?? undefined"
                            :descriptions="{ public: $t('games.form.visibility.public'), private: $t('games.form.visibility.private') }"
                        />
                        <div class="mt-6 flex justify-end gap-2">
                            <button type="button" :class="secondaryButtonClass" :disabled="isSavingVisibility" @click="backToGame(game.id)">
                                {{ $t('common.cancel') }}
                            </button>
                            <button type="submit" :disabled="isSavingVisibility || visibility === game.visibility" :class="primaryButtonClass">
                                {{ isSavingVisibility ? $t('games.form.processing') : $t('games.form.submit.edit') }}
                            </button>
                        </div>
                    </form>
                </template>
                <p v-else class="mt-4 text-zinc-500 dark:text-zinc-400">{{ $t('games.edit.closed') }}</p>

                <section v-if="game.can.manage_viewers" :class="endingSectionClass" aria-labelledby="game-sharing-heading">
                    <div :class="listPanelHeaderClass">
                        <h2 id="game-sharing-heading" class="text-lg font-semibold">{{ $t('games.edit.sections.sharing') }}</h2>
                        <ShareButton v-if="game.can.share" kind="games" :id="game.id" :is-over="isOver" />
                    </div>
                    <p class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $t(game.can.share ? (isOver ? 'games.share.descriptionOver' : 'games.share.description') : 'games.share.full') }}
                    </p>
                    <GameViewers :game-id="game.id" :is-over="isOver" />
                </section>

                <section v-if="game.can.cancel || game.can.delete" :class="endingSectionClass" aria-labelledby="game-ending-heading">
                    <div :class="listPanelHeaderClass">
                        <h2 id="game-ending-heading" class="text-lg font-semibold">{{ $t('games.edit.sections.ending') }}</h2>
                    </div>
                    <ul class="mt-4 space-y-1 text-sm text-zinc-500 dark:text-zinc-400">
                        <li v-if="game.can.cancel">{{ $t('games.edit.cancelHelp') }}</li>
                        <li v-if="game.can.delete">{{ game.can.cancel ? $t('games.edit.deleteHelpActive') : $t('games.edit.deleteHelp') }}</li>
                    </ul>
                    <div class="mt-4 flex flex-wrap justify-end gap-2">
                        <button v-if="game.can.cancel" type="button" :class="dangerButtonClass" aria-haspopup="dialog" @click="actionError = null; isConfirmingCancel = true">
                            <AppIcon name="leave" />
                            {{ $t('games.cancel.button') }}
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
