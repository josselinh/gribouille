<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { fetchWordGroupsExport, type ExportedWord } from '@/api/exports';
import {
    cancelGame,
    deleteGame,
    fetchGame,
    gameCalendarFileUrl,
    publishGameLink,
    registerForGame,
    unregisterFromGame,
    updateGameReminders,
    type GameReminders,
} from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import CountBadge from '@/components/CountBadge.vue';
import GameDateTime from '@/components/GameDateTime.vue';
import EditGameDialog from '@/components/EditGameDialog.vue';
import GameStatusBadge from '@/components/GameStatusBadge.vue';
import ItemHeaderSkeleton from '@/components/ItemHeaderSkeleton.vue';
import LoadError from '@/components/LoadError.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import ScrollingRow from '@/components/ScrollingRow.vue';
import ShareButton from '@/components/ShareButton.vue';
import SignInCallout from '@/components/SignInCallout.vue';
import UserLink from '@/components/UserLink.vue';
import VisibilityBadge from '@/components/VisibilityBadge.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import WordsExportButton from '@/components/WordsExportButton.vue';
import { useNow } from '@/composables/useNow';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { useBreadcrumb } from '@/lib/breadcrumb';
import { dangerButtonClass, labelHiddenOnPhonesClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { cardGridItemClass } from '@/lib/cards';
import { canStillRemind, deviceTimeZone, formatDuration, formatGameStart, GAME_LINK_OPENS_MINUTES_BEFORE, googleCalendarUrl } from '@/lib/games';
import { intlLocale } from '@/lib/i18n';
import { cardSectionHeaderClass, cardSectionTitleClass, listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import { currentSiteVersion, moveToSiteVersionOf } from '@/lib/siteVersion';
import { useAuthStore } from '@/stores/auth';
import type { Game } from '@/types/models';

/**
 * Page of a game: its title, when it starts (in its organizer's time zone, and for the device), the groups its words
 * come from (those the user can see), its visibility, seats and text; how it works (the link of the room comes shortly
 * before the start, the words may change until then); registering, the reminders chosen in a dialog, and the link once
 * published, for its players; publishing the link, sharing a private game, changing the date, cancelling and deleting,
 * for its organizer; adding it to a calendar; and its players.
 */
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const { showToast } = useToasts();
const { t } = useI18n();
const now = useNow();

const gameId = computed(() => String(route.params.id));
const game = ref<Game | null>(null);
const status = ref<'loading' | 'loaded' | 'not-found' | 'failed'>('loading');

/** Visitors (and unverified users, treated the same way by the API) see no names and cannot register. */
const isMember = computed(() => auth.isVerified);
/** Visitors get no `organizer`: both sides must be known, or a visitor would pass for the organizer. */
const isOrganizer = computed(() => auth.user !== null && game.value?.organizer !== undefined && game.value.organizer.id === auth.user.id);
const isRegistered = computed(() => game.value?.registration != null);
const isShowingPlayers = ref(false);
/** Words of the groups the user can see, duplicates included. */
const wordsCount = computed(() => game.value?.word_groups?.reduce((count, wordGroup) => count + (wordGroup.words_count ?? 0), 0) ?? 0);
const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));
/** Like the title the server gives the page (`seo.game.title`), for the previews of a shared link. */
usePageTitle(() => (game.value ? t('games.show.pageTitle', { name: game.value.title }) : null));
useBreadcrumb(() => game.value?.title ?? null);

const isStillToBePlayed = computed(() => game.value !== null && ['upcoming', 'ongoing'].includes(game.value.status));
const isLinkTime = computed(() => game.value !== null && new Date(game.value.link_opens_at) <= now.value && game.value.status !== 'past');

async function load(): Promise<void> {
    status.value = 'loading';
    try {
        game.value = await fetchGame(gameId.value);
        reminders.value = { ...(game.value.registration ?? { remind_day_before: false, remind_hour_before: false }) };
        linkInput.value = game.value.skribbl_url ?? '';
        await moveToSiteVersionOf(router, game.value.language);
        status.value = 'loaded';
    } catch (error) {
        status.value = isAxiosError(error) && error.response?.status === 404 ? 'not-found' : 'failed';
    }
}

watch([gameId, currentSiteVersion], load, { immediate: true });

/** The message of a refusal (game full meanwhile…), or a generic one. */
function errorMessage(error: unknown, fallback: string): string {
    if (isAxiosError(error) && error.response?.data?.message && [403, 422].includes(error.response.status)) {
        return String(error.response.data.message);
    }

    return fallback;
}

/* Registration and reminders. */
const reminders = ref<GameReminders>({ remind_day_before: false, remind_hour_before: false });
const isRegistering = ref(false);
const canRemindDayBefore = computed(() => game.value !== null && canStillRemind(game.value, 'day', now.value));
const canRemindHourBefore = computed(() => game.value !== null && canStillRemind(game.value, 'hour', now.value));

/** Whether a reminder can still be offered, which the dialog of the reminders needs. */
const canRemind = computed(() => isStillToBePlayed.value && (canRemindDayBefore.value || canRemindHourBefore.value));
/** The dialog of the reminders: before registering, or to change them once registered. */
const remindersDialog = ref<'register' | 'edit' | null>(null);
const isRemindersDialogOpen = computed({
    get: () => remindersDialog.value !== null,
    set: (isOpen) => {
        if (!isOpen) {
            remindersDialog.value = null;
        }
    },
});

/** "Register" asks for the reminders first, while one can still be sent; it registers at once otherwise. */
function startRegistration(): void {
    if (canRemind.value) {
        reminders.value = { remind_day_before: false, remind_hour_before: false };
        remindersDialog.value = 'register';
    } else {
        void register();
    }
}

/** Everyone opens the calendars from the actions of the game, until it is over; the registered players also their reminders. */
const hasRemindersButton = computed(() => isStillToBePlayed.value);
/** Whether the reminders can be changed in their dialog (registered players, while one can still be sent). */
const canEditReminders = computed(() => isRegistered.value && game.value !== null && game.value.can.update_registration && canRemind.value);

function editReminders(): void {
    reminders.value = { ...(game.value?.registration ?? { remind_day_before: false, remind_hour_before: false }) };
    remindersDialog.value = 'edit';
}

async function register(): Promise<void> {
    if (!game.value) {
        return;
    }
    isRegistering.value = true;
    try {
        await registerForGame(game.value.id, reminders.value);
        remindersDialog.value = null;
        await load();
        showToast(t('games.registration.done'));
    } catch (error) {
        remindersDialog.value = null;
        showToast(errorMessage(error, t('games.registration.failed')), 'error');
        await load();
    } finally {
        isRegistering.value = false;
    }
}

async function saveReminders(): Promise<void> {
    if (!game.value || !isRegistered.value) {
        return;
    }
    isRegistering.value = true;
    try {
        const saved = await updateGameReminders(game.value.id, reminders.value);
        game.value.registration = saved;
        remindersDialog.value = null;
        showToast(t('games.reminders.saved'));
    } catch {
        showToast(t('games.reminders.failed'), 'error');
    } finally {
        isRegistering.value = false;
    }
}

function confirmReminders(): void {
    void (remindersDialog.value === 'register' ? register() : saveReminders());
}

const isConfirmingUnregister = ref(false);
const isUnregistering = ref(false);

async function unregister(): Promise<void> {
    if (!game.value) {
        return;
    }
    isUnregistering.value = true;
    try {
        await unregisterFromGame(game.value.id);
        isConfirmingUnregister.value = false;
        await load();
        showToast(t('games.registration.unregistered'));
    } catch (error) {
        showToast(errorMessage(error, t('games.registration.failed')), 'error');
    } finally {
        isUnregistering.value = false;
    }
}

/* The link of the room, published by the organizer. */
const linkInput = ref('');
const linkError = ref<string | null>(null);
const isPublishing = ref(false);

async function publishLink(): Promise<void> {
    if (!game.value) {
        return;
    }
    isPublishing.value = true;
    linkError.value = null;
    try {
        game.value = await publishGameLink(game.value.id, linkInput.value);
        showToast(t('games.publish.published'));
    } catch (error) {
        if (isAxiosError(error) && error.response?.status === 422) {
            linkError.value = String(error.response.data?.errors?.url?.[0] ?? error.response.data?.message);
        } else {
            linkError.value = errorMessage(error, t('games.publish.failed'));
        }
    } finally {
        isPublishing.value = false;
    }
}

/* The words of the groups the user can see, reloaded on each opening of the export so that it has the latest ones. */
const exportedWords = ref<ExportedWord[]>([]);
const isLoadingWords = ref(false);
const hasWordsFailed = ref(false);

async function loadWords(): Promise<void> {
    if (!game.value?.word_groups?.length) {
        return;
    }
    isLoadingWords.value = true;
    hasWordsFailed.value = false;
    try {
        const wordGroups = await fetchWordGroupsExport(game.value.word_groups.map((wordGroup) => wordGroup.id));
        exportedWords.value = wordGroups.flatMap((wordGroup) => wordGroup.words).sort((a, b) => a.name.localeCompare(b.name, intlLocale()));
    } catch {
        hasWordsFailed.value = true;
    } finally {
        isLoadingWords.value = false;
    }
}

/* Calendars. */
const pageUrl = computed(() => (game.value ? new URL(router.resolve({ name: 'games.show', params: { id: game.value.id } }).href, window.location.origin).href : ''));

/* The organizer's actions. */
const isEditing = ref(false);
const isConfirmingCancel = ref(false);
const isCancelling = ref(false);
const isConfirmingDelete = ref(false);
const isDeleting = ref(false);
const actionError = ref<string | null>(null);

/** A rescheduled game leads to the one replacing it; an edited one is shown again. */
async function onEdited(savedGame: Game, wasRescheduled: boolean): Promise<void> {
    if (wasRescheduled) {
        await router.push({ name: 'games.show', params: { id: savedGame.id } });
        showToast(t('games.form.rescheduled'));

        return;
    }
    game.value = savedGame;
    showToast(t('games.form.edited'));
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
        await load();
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

/**
 * The organizer plans a game over or cancelled (not rescheduled) again on the page preparing a game, with its groups they
 * can still see and its details.
 */
const replanLink = computed(() => {
    const current = game.value;
    const isFinished = current !== null && (current.status === 'past' || (current.status === 'cancelled' && current.rescheduled_to_id === null));
    if (!isFinished || !isOrganizer.value || !current.word_groups?.length) {
        return null;
    }

    return { name: 'games.prepare', query: { groups: current.word_groups.map((wordGroup) => wordGroup.id).join(','), from: current.id } };
});

/*
 * What a player does first, at the start of the title card's actions: registering, unregistering, opening the room once
 * registered. The organizer, told so next to the badges and publishing the link further down, does none of them.
 */
const canOpenRoom = computed(() => isRegistered.value && isStillToBePlayed.value && !isOrganizer.value && Boolean(game.value?.skribbl_url));
const canUnregister = computed(() => !isOrganizer.value && (game.value?.can.unregister ?? false));

/**
 * Message of the title card about joining the game while it is still to be played: how visitors register, when the
 * link of the room comes for a registered player, or why one can no longer register.
 */
const playerNotice = computed<'sign-in' | 'link-not-yet' | 'closed' | null>(() => {
    if (game.value === null || isOrganizer.value || !isStillToBePlayed.value) {
        return null;
    }
    if (!isMember.value) {
        return 'sign-in';
    }
    if (isRegistered.value) {
        return game.value.skribbl_url ? null : 'link-not-yet';
    }

    return game.value.can.register ? null : 'closed';
});

const hasActions = computed(
    () =>
        game.value !== null &&
        (canOpenRoom.value ||
            game.value.can.register ||
            canUnregister.value ||
            hasRemindersButton.value ||
            game.value.can.share ||
            game.value.can.update ||
            game.value.can.cancel ||
            game.value.can.delete ||
            replanLink.value !== null),
);
const inputClass =
    'block w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 py-2 text-sm shadow-xs focus:border-brand-500 dark:focus:border-brand-400 focus:ring-1 focus:ring-brand-500 dark:focus:ring-brand-400 focus:outline-none aria-invalid:border-red-500';
</script>

<template>
    <AppLayout>
        <ItemHeaderSkeleton v-if="status === 'loading'" class="mt-2" />

        <div v-else-if="status === 'not-found'" class="mt-4">
            <h1 class="text-2xl font-semibold">{{ $t('games.show.notFound.title') }}</h1>
            <p class="mt-2 text-zinc-500 dark:text-zinc-400">{{ $t('games.show.notFound.description') }}</p>
        </div>

        <LoadError v-else-if="status === 'failed'" class="mt-4" :message="$t('games.show.loadFailed')" @retry="load" />

        <template v-else-if="game">
            <!-- Title card, built like ItemHeader. -->
            <div class="mt-2 rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 shadow-xs">
                <header class="flex items-start gap-2 rounded-t-xl border-b border-zinc-200 dark:border-zinc-800 bg-zinc-100 dark:bg-zinc-800/70 px-4 py-3">
                    <h1 class="min-w-0 flex-1 text-2xl font-semibold break-words">{{ game.title }}</h1>
                </header>
                <div class="space-y-2 px-4 py-3">
                    <p class="font-medium">
                        <GameDateTime :scheduled-at="game.scheduled_at" :timezone="game.timezone" />
                        <span class="font-normal text-zinc-500 dark:text-zinc-400">
                            · {{ $t('games.show.duration', { duration: formatDuration(game.duration_minutes) }) }}
                        </span>
                    </p>
                    <div class="flex flex-wrap items-center gap-1.5">
                        <VisibilityBadge :visibility="game.visibility" />
                        <!-- Members open the list of the players; visitors, never given their names, only see the count. -->
                        <button
                            v-if="game.players"
                            type="button"
                            class="inline-flex shrink-0 items-center rounded-md bg-zinc-100 dark:bg-zinc-800 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:text-zinc-300 tabular-nums underline decoration-dotted underline-offset-2 hover:bg-zinc-200 dark:hover:bg-zinc-700 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                            aria-haspopup="dialog"
                            @click="isShowingPlayers = true"
                        >
                            {{ $t('games.seats', { taken: game.players_count, capacity: game.capacity }) }}
                        </button>
                        <CountBadge v-else :label="$t('games.seats', { taken: game.players_count, capacity: game.capacity })" />
                        <GameStatusBadge :status="game.status" />
                        <span
                            v-if="isRegistered"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-zinc-100 dark:bg-zinc-800 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:text-zinc-300"
                        >
                            <span aria-hidden="true" class="size-1.5 shrink-0 rounded-full bg-brand-600 dark:bg-brand-400" />
                            {{ isOrganizer ? $t('games.registration.organizer') : $t('games.registered') }}
                        </span>
                    </div>
                    <p v-if="game.organizer" class="text-sm text-zinc-600 dark:text-zinc-400">
                        <i18n-t keypath="games.organizedBy" scope="global">
                            <template #user><UserLink :user="game.organizer" /></template>
                        </i18n-t>
                    </p>
                    <p v-if="game.description" class="text-sm whitespace-pre-line break-words">{{ game.description }}</p>
                </div>
                <!-- How to join the game: how visitors register, when the link comes, or why registering is closed. -->
                <div v-if="playerNotice" class="border-t border-zinc-200 dark:border-zinc-800 px-4 py-3">
                    <SignInCallout
                        v-if="playerNotice === 'sign-in'"
                        :message="auth.isAuthenticated ? $t('games.registration.verifyEmail') : $t('games.registration.guest')"
                    />
                    <p v-else-if="playerNotice === 'link-not-yet'" class="text-sm">
                        <span class="font-medium">{{ $t('games.join.notYet') }}</span>
                        <span v-if="!isLinkTime" class="text-zinc-500 dark:text-zinc-400">
                            · {{ $t('games.join.opensAt', { time: formatGameStart(game.link_opens_at, deviceTimeZone()) }) }}
                        </span>
                    </p>
                    <p v-else class="text-sm text-zinc-500 dark:text-zinc-400">
                        {{ game.players_count >= game.capacity ? $t('games.registration.full') : $t('games.registration.closed') }}
                    </p>
                </div>
                <div v-if="hasActions" class="border-t border-zinc-200 dark:border-zinc-800 px-4 py-3">
                    <ScrollingRow class="gap-2 *:shrink-0 [&>:not(dialog)]:whitespace-nowrap">
                        <a v-if="canOpenRoom" :href="game.skribbl_url!" target="_blank" rel="noopener noreferrer" :class="primaryButtonClass">
                            <AppIcon name="link" />
                            {{ $t('games.join.open') }}
                        </a>
                        <button
                            v-if="game.can.register"
                            type="button"
                            :disabled="isRegistering"
                            :class="primaryButtonClass"
                            :aria-haspopup="canRemind ? 'dialog' : undefined"
                            @click="startRegistration"
                        >
                            <AppIcon name="check" />
                            {{ $t('games.registration.register') }}
                        </button>
                        <ShareButton v-if="game.can.share" kind="games" :id="game.id" />
                        <button v-if="hasRemindersButton" type="button" :class="secondaryButtonClass" aria-haspopup="dialog" @click="editReminders">
                            <AppIcon name="bell" />
                            {{ $t('games.reminders.button') }}
                        </button>
                        <button v-if="canUnregister" type="button" :class="secondaryButtonClass" aria-haspopup="dialog" @click="isConfirmingUnregister = true">
                            <AppIcon name="leave" />
                            {{ $t('games.registration.unregister') }}
                        </button>
                        <button v-if="game.can.update" type="button" :class="secondaryButtonClass" aria-haspopup="dialog" @click="isEditing = true">
                            <AppIcon name="manage" />
                            {{ $t('games.edit.button') }}
                        </button>
                        <RouterLink v-if="replanLink" :to="replanLink" :class="secondaryButtonClass">
                            <AppIcon name="calendar" />
                            {{ $t('games.replan.button') }}
                        </RouterLink>
                        <button v-if="game.can.cancel" type="button" :class="dangerButtonClass" aria-haspopup="dialog" @click="actionError = null; isConfirmingCancel = true">
                            <AppIcon name="leave" />
                            <span :class="labelHiddenOnPhonesClass">{{ $t('games.cancel.button') }}</span>
                        </button>
                        <button v-if="game.can.delete" type="button" :class="dangerButtonClass" aria-haspopup="dialog" @click="actionError = null; isConfirmingDelete = true">
                            <AppIcon name="delete" />
                            <span :class="labelHiddenOnPhonesClass">{{ $t('games.delete.button') }}</span>
                        </button>
                    </ScrollingRow>
                </div>
            </div>

            <p
                v-if="game.status === 'cancelled'"
                role="status"
                class="mt-4 rounded-xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 p-4 text-sm text-red-800 dark:text-red-300"
            >
                {{ game.rescheduled_to_id ? $t('games.show.rescheduled') : $t('games.show.cancelled') }}
                <RouterLink v-if="game.rescheduled_to_id" :to="{ name: 'games.show', params: { id: game.rescheduled_to_id } }" class="font-medium underline">
                    {{ $t('games.show.seeNewGame') }}
                </RouterLink>
            </p>

            <!-- Joining the game: how it works, and the link of the room published by the organizer. -->
            <section class="mt-4" :class="listPanelClass" aria-labelledby="game-join-title">
                <div :class="listPanelHeaderClass">
                    <h2 id="game-join-title" class="text-lg font-semibold">{{ $t('games.join.title') }}</h2>
                </div>

                <ul class="mt-4 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                    <li>{{ $t('games.join.howLink', { minutes: GAME_LINK_OPENS_MINUTES_BEFORE }) }}</li>
                    <li>{{ $t('games.join.howWords') }}</li>
                </ul>

                <!-- Publishing the link of the room, for the organizer (the players open it from the title card). -->
                <div v-if="isOrganizer && isStillToBePlayed" class="mt-4 rounded-lg border border-zinc-200 dark:border-zinc-800 p-4">
                    <p v-if="!game.skribbl_url" class="text-sm">
                        <span class="font-medium">{{ $t('games.join.notYet') }}</span>
                        <span v-if="!isLinkTime" class="text-zinc-500 dark:text-zinc-400">
                            · {{ $t('games.join.opensAt', { time: formatGameStart(game.link_opens_at, deviceTimeZone()) }) }}
                        </span>
                    </p>
                    <form v-if="game.can.publish_link" :class="{ 'mt-4': !game.skribbl_url }" novalidate @submit.prevent="publishLink">
                        <label for="game-link" class="block text-sm font-medium">{{ $t('games.publish.label') }}</label>
                        <p id="game-link-hint" class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">{{ $t('games.publish.hint') }}</p>
                        <div class="mt-2 flex flex-col gap-2 sm:flex-row">
                            <input
                                id="game-link"
                                v-model="linkInput"
                                type="url"
                                inputmode="url"
                                placeholder="https://skribbl.io/?…"
                                :class="inputClass"
                                :aria-invalid="linkError ? true : undefined"
                                aria-describedby="game-link-hint game-link-error"
                            />
                            <button type="submit" :disabled="isPublishing || !linkInput.trim()" :class="primaryButtonClass">
                                {{ game.skribbl_url ? $t('games.publish.update') : $t('games.publish.submit') }}
                            </button>
                        </div>
                        <p v-if="linkError" id="game-link-error" class="mt-1 text-sm text-red-600 dark:text-red-400">{{ linkError }}</p>
                    </form>
                    <p v-else-if="!isLinkTime" class="mt-2 text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $t('games.publish.later', { minutes: GAME_LINK_OPENS_MINUTES_BEFORE }) }}
                    </p>
                </div>
            </section>

            <!-- The groups the words come from; the organizer also gets the words to paste into the Skribbl.io room. -->
            <section v-if="game.word_groups?.length" class="mt-12" aria-labelledby="game-words-title">
                <div :class="cardSectionHeaderClass">
                    <h2 id="game-words-title" :class="cardSectionTitleClass">
                        {{ $t('games.words.title') }}
                        <span class="font-normal text-zinc-500 dark:text-zinc-400">
                            ({{ $t('games.prepare.selected', { n: game.word_groups.length }, game.word_groups.length) }},
                            {{ $t('games.prepare.wordsCount', { n: numberFormat.format(wordsCount) }, wordsCount) }})
                        </span>
                    </h2>
                </div>
                <ul class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <li v-for="wordGroup in game.word_groups" :key="wordGroup.id" :class="cardGridItemClass">
                        <WordGroupCard :word-group="wordGroup" />
                    </li>
                </ul>
                <div v-if="isOrganizer" class="mt-4 flex flex-col sm:flex-row sm:justify-end">
                    <WordsExportButton
                        :words="exportedWords"
                        :may-contain-duplicates="game.word_groups.length > 1"
                        :is-loading="isLoadingWords"
                        :has-failed="hasWordsFailed"
                        @open="loadWords"
                        @retry="loadWords"
                    />
                </div>
            </section>

            <ModalDialog v-if="game.players" v-model:open="isShowingPlayers" :title="`${$t('games.players.title')} (${game.players_count} / ${game.capacity})`">
                <ul class="mt-2 flex flex-wrap gap-2 text-zinc-900 dark:text-zinc-100">
                    <li
                        v-for="player in game.players"
                        :key="player.id"
                        class="rounded-full border border-zinc-200 dark:border-zinc-800 px-3 py-1 text-sm"
                    >
                        <UserLink :user="player" />
                        <span v-if="player.id === game.organizer?.id" class="text-zinc-500 dark:text-zinc-400"> · {{ $t('games.players.organizer') }}</span>
                    </li>
                </ul>
                <template #actions>
                    <button type="button" :class="secondaryButtonClass" @click="isShowingPlayers = false">{{ $t('common.close') }}</button>
                </template>
            </ModalDialog>

            <EditGameDialog v-if="game.can.update" v-model:open="isEditing" :game="game" @saved="onEdited" />
            <ModalDialog
                v-model:open="isRemindersDialogOpen"
                :title="remindersDialog === 'register' ? $t('games.registration.dialogTitle') : $t('games.reminders.button')"
                :is-dismissible="!isRegistering"
            >
                <form v-if="remindersDialog === 'register' || canEditReminders" id="game-reminders" class="text-zinc-900 dark:text-zinc-100" @submit.prevent="confirmReminders">
                    <fieldset>
                        <legend class="text-sm font-medium">{{ $t('games.reminders.legend') }}</legend>
                        <div class="mt-2 space-y-2 text-sm">
                            <label v-if="canRemindDayBefore" class="flex items-center gap-2">
                                <input v-model="reminders.remind_day_before" type="checkbox" />
                                {{ $t('games.reminders.day') }}
                            </label>
                            <label v-if="canRemindHourBefore" class="flex items-center gap-2">
                                <input v-model="reminders.remind_hour_before" type="checkbox" />
                                {{ $t('games.reminders.hour') }}
                            </label>
                        </div>
                    </fieldset>
                    <p class="mt-3 text-sm text-zinc-500 dark:text-zinc-400">
                        <i18n-t keypath="games.reminders.hint" scope="global">
                            <template #preferences>
                                <RouterLink :to="{ name: 'emails' }" class="underline">{{ $t('games.reminders.preferences') }}</RouterLink>
                            </template>
                        </i18n-t>
                    </p>
                </form>
                <div v-if="remindersDialog === 'edit'" :class="{ 'mt-6': canEditReminders }" class="text-zinc-900 dark:text-zinc-100">
                    <h3 class="text-sm font-medium">{{ $t('games.calendar.title') }}</h3>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <a :href="googleCalendarUrl(game, pageUrl)" target="_blank" rel="noopener noreferrer" :class="secondaryButtonClass">
                            <AppIcon name="calendar" />
                            {{ $t('games.calendar.google') }}
                        </a>
                        <a :href="gameCalendarFileUrl(game.id)" download :class="secondaryButtonClass">
                            <AppIcon name="export" />
                            {{ $t('games.calendar.ics') }}
                        </a>
                    </div>
                </div>
                <template #actions>
                    <button type="button" :disabled="isRegistering" :class="secondaryButtonClass" class="w-full sm:w-auto" @click="remindersDialog = null">
                        {{ remindersDialog === 'edit' && !canEditReminders ? $t('common.close') : $t('common.cancel') }}
                    </button>
                    <button
                        v-if="remindersDialog === 'register' || canEditReminders"
                        type="submit"
                        form="game-reminders"
                        :disabled="isRegistering"
                        :class="primaryButtonClass"
                        class="w-full sm:w-auto"
                    >
                        {{ remindersDialog === 'register' ? $t('games.registration.register') : $t('games.reminders.save') }}
                    </button>
                </template>
            </ModalDialog>
            <ConfirmDialog
                v-model:open="isConfirmingUnregister"
                :title="$t('games.registration.confirmTitle')"
                :message="$t('games.registration.confirmMessage')"
                :confirm-label="$t('games.registration.unregister')"
                :is-processing="isUnregistering"
                @confirm="unregister"
            />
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
