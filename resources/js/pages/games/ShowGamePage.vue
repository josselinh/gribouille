<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { fetchWordGroupsExport, type ExportedWord } from '@/api/exports';
import { openGamePlay } from '@/api/gamePlays';
import {
    fetchGame,
    gameCalendarFileUrl,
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
import GamePlayResults from '@/components/GamePlayResults.vue';
import GameStatusBadge from '@/components/GameStatusBadge.vue';
import ItemHeaderSkeleton from '@/components/ItemHeaderSkeleton.vue';
import LoadError from '@/components/LoadError.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import ScrollingRow from '@/components/ScrollingRow.vue';
import SignInCallout from '@/components/SignInCallout.vue';
import UserLink from '@/components/UserLink.vue';
import VisibilityBadge from '@/components/VisibilityBadge.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import WordsExportButton from '@/components/WordsExportButton.vue';
import { useNow } from '@/composables/useNow';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { useBreadcrumb } from '@/lib/breadcrumb';
import { primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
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
 * published, for its players; the link as published and "Manage" (the page managing the game: its details, place,
 * link and rules, sharing a private game, cancelling and deleting it), for its organizer; adding it to a calendar; and
 * its players.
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
/** Left out for visitors, who never organize. */
const isOrganizer = computed(() => game.value?.is_organizer === true);
const isRegistered = computed(() => game.value?.registration != null);
const isShowingPlayers = ref(false);
/** Words of the groups the user can see, duplicates included. */
const wordsCount = computed(() => game.value?.word_groups?.reduce((count, wordGroup) => count + (wordGroup.words_count ?? 0), 0) ?? 0);
const numberFormat = computed(() => new Intl.NumberFormat(intlLocale()));

/**
 * What the export settings change for the players, set when the game was planned: the limit of characters, the words
 * drawn, those scored too low left out, duplicates removed (the order and separator only matter to the organizer).
 */
const wordRules = computed(() => {
    const settings = game.value?.export;
    if (!settings) {
        return [];
    }
    const format = numberFormat.value;

    return [
        settings.max_characters !== null ? t('games.rules.maxCharacters', { n: format.format(settings.max_characters) }) : null,
        settings.draw_count !== null ? t('games.rules.drawCount', { n: format.format(settings.draw_count) }, settings.draw_count) : null,
        /* A true minus sign, as `Intl` writes a hyphen in some languages. */
        settings.score_threshold !== null ? t('games.rules.lowScored', { threshold: format.format(settings.score_threshold).replace('-', '\u2212') }) : null,
        settings.removes_duplicates ? t('games.rules.deduplicated') : null,
    ].filter((rule): rule is string => rule !== null);
});
/** On Gribouille, how its room plays, before what its settings change of the words. */
const roomRules = computed(() => {
    const room = game.value?.room;
    if (!room) {
        return [];
    }

    return [
        t('games.rules.turnSeconds', { n: room.turn_seconds }),
        t('games.rules.choosingSeconds', { n: room.choosing_seconds }),
        t('games.rules.wordChoices', { n: room.word_choices }, room.word_choices),
        t('games.rules.revealedLetters', { n: room.revealed_letters }, room.revealed_letters),
        room.shows_word_group ? t('games.rules.showsWordGroup') : null,
    ].filter((rule): rule is string => rule !== null);
});
const rules = computed(() => [...roomRules.value, ...(wordRules.value.length > 0 || roomRules.value.length === 0 ? wordRules.value : [t('games.rules.none')])]);
/** Like the title the server gives the page (`seo.game.title`), for the previews of a shared link. */
usePageTitle(() => (game.value ? t(`games.show.pageTitle.${game.value.location}`, { name: game.value.title }) : null));
useBreadcrumb(() => game.value?.title ?? null);

const isStillToBePlayed = computed(() => game.value !== null && ['upcoming', 'ongoing'].includes(game.value.status));
const isLinkTime = computed(() => game.value !== null && new Date(game.value.link_opens_at) <= now.value && game.value.status !== 'past');

async function load(): Promise<void> {
    status.value = 'loading';
    try {
        game.value = await fetchGame(gameId.value);
        reminders.value = { ...(game.value.registration ?? { remind_day_before: false, remind_hour_before: false }) };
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

/**
 * The organizer plans a game over or cancelled (not rescheduled) again on the page creating a game, with its groups they
 * can still see and its details.
 */
const replanLink = computed(() => {
    const current = game.value;
    const isFinished = current !== null && (current.status === 'past' || (current.status === 'cancelled' && current.rescheduled_to_id === null));
    if (!isFinished || !isOrganizer.value || !current.word_groups?.length) {
        return null;
    }

    return { name: 'games.create', query: { groups: current.word_groups.map((wordGroup) => wordGroup.id).join(','), from: current.id } };
});

/*
 * What a player does first, at the start of the title card's actions: registering, unregistering, opening the room once
 * registered. The organizer, told so next to the badges and managing the link on the page managing the game, does none
 * of them.
 */
/** The room opens from 30 minutes before the start, for the players and the organizer alike (who has its link at once). */
const canOpenRoom = computed(() => isRegistered.value && isStillToBePlayed.value && isLinkTime.value && Boolean(game.value?.room_url));
const canUnregister = computed(() => !isOrganizer.value && (game.value?.can.unregister ?? false));

/* A game played on Gribouille has a room of its own, which its organizer opens and its players enter. */
const isOnGribouille = computed(() => game.value?.location === 'gribouille');
const canEnterRoom = computed(() => isOnGribouille.value && game.value?.can.play === true && game.value.play != null && game.value.play.status !== 'ended');
/** Whoever sees the game watches its open room, a player too (on a TV, for example). */
const canWatchRoom = computed(() => isOnGribouille.value && game.value?.can.watch === true && game.value.play != null && game.value.play.status !== 'ended');
const isOpeningRoom = ref(false);

async function openRoom(): Promise<void> {
    if (game.value === null) {
        return;
    }
    isOpeningRoom.value = true;
    try {
        await openGamePlay(game.value.id);
        await router.push({ name: 'games.play', params: { id: game.value.id } });
    } catch {
        showToast(t('common.unexpectedError'), 'error');
    } finally {
        isOpeningRoom.value = false;
    }
}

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
        return (isOnGribouille.value ? game.value.play != null : Boolean(game.value.room_url)) ? null : 'link-not-yet';
    }

    return game.value.can.register ? null : 'closed';
});

const hasActions = computed(
    () =>
        game.value !== null &&
        (hasRemindersButton.value ||
            isOrganizer.value ||
            replanLink.value !== null),
);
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
                    <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $t(`games.show.location.${game.location}`) }}</p>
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
                <!-- When the link comes, or why registering is closed; visitors are told how to register under "Join the game". -->
                <div v-if="playerNotice && playerNotice !== 'sign-in'" class="border-t border-zinc-200 dark:border-zinc-800 px-4 py-3">
                    <p v-if="playerNotice === 'link-not-yet'" class="text-sm">
                        <span class="font-medium">{{ isOnGribouille ? $t('room.join.notYet') : $t('games.join.notYet') }}</span>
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
                        <button v-if="hasRemindersButton" type="button" :class="secondaryButtonClass" aria-haspopup="dialog" @click="editReminders">
                            <AppIcon name="bell" />
                            {{ $t('games.reminders.button') }}
                        </button>
                        <RouterLink v-if="isOrganizer" :to="{ name: 'games.edit', params: { id: game.id } }" :class="secondaryButtonClass">
                            <AppIcon name="manage" />
                            {{ $t('games.edit.button') }}
                        </RouterLink>
                        <RouterLink v-if="replanLink" :to="replanLink" :class="secondaryButtonClass">
                            <AppIcon name="calendar" />
                            {{ $t('games.replan.button') }}
                        </RouterLink>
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

            <!-- Joining the game: how it works, registering or unregistering, and opening the room (or how a visitor registers). -->
            <section class="mt-4" :class="listPanelClass" aria-labelledby="game-join-title">
                <div :class="listPanelHeaderClass">
                    <h2 id="game-join-title" class="text-lg font-semibold">{{ $t('games.join.title') }}</h2>
                </div>

                <ul class="mt-4 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                    <li v-if="isOnGribouille">{{ $t('room.join.how', { minutes: GAME_LINK_OPENS_MINUTES_BEFORE }) }}</li>
                    <li v-else>{{ $t('games.join.howLink', { minutes: GAME_LINK_OPENS_MINUTES_BEFORE }) }}</li>
                    <li>{{ $t('games.join.howWords') }}</li>
                </ul>

                <SignInCallout
                    v-if="playerNotice === 'sign-in'"
                    class="mt-4"
                    :message="auth.isAuthenticated ? $t('games.registration.verifyEmail') : $t('games.registration.guest')"
                />

                <div v-if="game.can.register || canUnregister || canOpenRoom || game.can.open_play || canEnterRoom || canWatchRoom" class="mt-4 flex flex-wrap justify-end gap-2">
                    <button v-if="canUnregister" type="button" :class="secondaryButtonClass" aria-haspopup="dialog" @click="isConfirmingUnregister = true">
                        <AppIcon name="leave" />
                        {{ $t('games.registration.unregister') }}
                    </button>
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
                    <a v-if="canOpenRoom" :href="game.room_url!" target="_blank" rel="noopener noreferrer" :class="primaryButtonClass">
                        <AppIcon name="link" />
                        {{ $t(`games.join.open.${game.location}`) }}
                    </a>
                    <button v-if="game.can.open_play" type="button" :disabled="isOpeningRoom" :class="primaryButtonClass" @click="openRoom">
                        <AppIcon name="play" />
                        {{ $t('room.join.open') }}
                    </button>
                    <RouterLink v-if="canWatchRoom" :to="{ name: 'games.watch', params: { id: game.id } }" :class="canEnterRoom ? secondaryButtonClass : primaryButtonClass">
                        <AppIcon name="eye" />
                        {{ $t('room.join.watch') }}
                    </RouterLink>
                    <RouterLink v-if="canEnterRoom" :to="{ name: 'games.play', params: { id: game.id } }" :class="primaryButtonClass">
                        <AppIcon name="play" />
                        {{ $t('room.join.enter') }}
                    </RouterLink>
                </div>
            </section>

            <!-- Once the play of its room is over: its ranking and its drawings. -->
            <GamePlayResults v-if="isOnGribouille && game.play?.status === 'ended' && isMember" class="mt-4" :game-id="game.id" />

            <!-- The rules of the game: how its room plays on Gribouille, and what its export settings change for the players. -->
            <section class="mt-4" :class="listPanelClass" aria-labelledby="game-rules-title">
                <div :class="listPanelHeaderClass">
                    <h2 id="game-rules-title" class="text-lg font-semibold">{{ $t('games.rules.title') }}</h2>
                </div>
                <ul v-if="rules.length > 0" class="mt-4 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                    <li v-for="rule in rules" :key="rule">{{ rule }}</li>
                </ul>
                <p v-else class="mt-4 text-sm text-zinc-600 dark:text-zinc-400">{{ $t('games.rules.none') }}</p>
            </section>

            <!-- The groups the words come from; the organizer also gets the words to paste into the room, as the game exports them. -->
            <section v-if="game.word_groups" class="mt-12" aria-labelledby="game-words-title">
                <div :class="cardSectionHeaderClass">
                    <h2 id="game-words-title" :class="cardSectionTitleClass">
                        {{ $t('games.words.title') }}
                        <span class="font-normal text-zinc-500 dark:text-zinc-400">
                            ({{ $t('games.prepare.selected', { n: game.word_groups.length }, game.word_groups.length) }},
                            {{ $t('games.prepare.wordsCount', { n: numberFormat.format(wordsCount) }, wordsCount) }})
                        </span>
                    </h2>
                </div>
                <ul v-if="game.word_groups.length > 0" class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <li v-for="wordGroup in game.word_groups" :key="wordGroup.id" :class="cardGridItemClass">
                        <WordGroupCard :word-group="wordGroup" />
                    </li>
                </ul>
                <div v-if="isOrganizer && game.word_groups.length > 0 && !isOnGribouille" class="mt-4 flex justify-end">
                    <WordsExportButton
                        :words="exportedWords"
                        :settings="game.export"
                        :location="game.location"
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
        </template>
    </AppLayout>
</template>
