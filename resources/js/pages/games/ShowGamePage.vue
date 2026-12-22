<script setup lang="ts">
import { isAxiosError } from 'axios';
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import {
    endGame,
    fetchGame,
    registerForGame,
    unregisterFromGame,
    changeGameReminder,
} from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import CountBadge from '@/components/CountBadge.vue';
import GameDateTime from '@/components/GameDateTime.vue';
import GameModeIcon from '@/components/GameModeIcon.vue';
import GamePlayResults from '@/components/GamePlayResults.vue';
import GameStatusBadge from '@/components/GameStatusBadge.vue';
import ItemHeaderSkeleton from '@/components/ItemHeaderSkeleton.vue';
import LoadError from '@/components/LoadError.vue';
import MenuBackdrop from '@/components/MenuBackdrop.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import ScrollingRow from '@/components/ScrollingRow.vue';
import SignInCallout from '@/components/SignInCallout.vue';
import UserAvatar from '@/components/UserAvatar.vue';
import UserLink from '@/components/UserLink.vue';
import VisibilityBadge from '@/components/VisibilityBadge.vue';
import WordGroupCard from '@/components/WordGroupCard.vue';
import { useDropdownMenu } from '@/composables/useDropdownMenu';
import { useNow } from '@/composables/useNow';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { useBreadcrumb } from '@/lib/breadcrumb';
import { listPillClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { cardGridItemClass } from '@/lib/cards';
import { canStillRemind, formatGameStart, ROOM_LAUNCHES_MINUTES_AFTER, ROOM_OPENS_MINUTES_BEFORE } from '@/lib/games';
import { intlLocale } from '@/lib/i18n';
import { cardSectionHeaderClass, cardSectionTitleClass, listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import { currentSiteVersion, moveToSiteVersionOf } from '@/lib/siteVersion';
import { useAuthStore } from '@/stores/auth';
import type { Game, GameReminderTime } from '@/types/models';

/**
 * Page of a game: its title, when it takes place (in its organizer's time zone, and for the device), the groups its words
 * come from (those the user can see), its visibility, seats and text; how it works (the room opens shortly before the
 * start, the words may change until then); registering, the reminder chosen on the page, and entering or watching the
 * room once open; "Manage" (the page managing the game: its details, rules, sharing a private game, cancelling and
 * deleting it), for its organizer; adding it to a calendar; its results once played; and its players.
 */
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const { showToast } = useToasts();
const { t } = useI18n();
const now = useNow();
const watchMenu = useDropdownMenu();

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
 * What the word settings change for the players, set when the game was planned: low-scored words left out, duplicates
 * removed.
 */
const wordRules = computed(() => {
    const settings = game.value?.word_settings;
    if (!settings) {
        return [];
    }
    const format = numberFormat.value;

    return [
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
    if (room.mode === 'telephone') {
        return [
            t('games.rules.modeTelephone'),
            t('games.rules.drawSeconds', { n: room.turn_seconds }),
            t('games.rules.descriptionSeconds', { n: room.description_seconds }),
            room.max_chain_steps !== null
                ? t('games.rules.maxChainSteps', { n: room.max_chain_steps })
                : t('games.rules.unlimitedChainSteps'),
            room.shows_word_group ? t('games.rules.showsWordGroup') : null,
        ].filter((rule): rule is string => rule !== null);
    }
    if (room.mode === 'impostor') {
        return [
            t('games.rules.modeImpostor'),
            t('games.rules.impostorTurnSeconds', { n: room.turn_seconds }),
            t('games.rules.impostorLaps', { n: room.impostor_laps }, room.impostor_laps),
            t('games.rules.votingSeconds', { n: room.voting_seconds }),
            t('games.rules.guessingSeconds', { n: room.guessing_seconds }),
            room.shows_word_group ? t('games.rules.showsWordGroupImpostor') : null,
        ].filter((rule): rule is string => rule !== null);
    }

    return [
        t('games.rules.turnSeconds', { n: room.turn_seconds }),
        room.word_choices > 0 ? t('games.rules.choosingSeconds', { n: room.choosing_seconds }) : null,
        room.word_choices === 0 ? t('games.rules.randomWord') : t('games.rules.wordChoices', { n: room.word_choices }, room.word_choices),
        t('games.rules.revealedLetters', { n: room.revealed_letters }, room.revealed_letters),
        room.shows_first_letter ? t('games.rules.showsFirstLetter') : null,
        room.shows_word_group ? t('games.rules.showsWordGroup') : null,
        room.only_organizer_draws ? t('games.rules.onlyOrganizerDraws') : null,
    ].filter((rule): rule is string => rule !== null);
});
const rules = computed(() => [...roomRules.value, ...(wordRules.value.length > 0 || roomRules.value.length === 0 ? wordRules.value : [t('games.rules.none')])]);
/** Like the title the server gives the page (`seo.game.title`), for the previews of a shared link. */
usePageTitle(() => (game.value ? t('games.show.pageTitle', { name: game.value.title }) : null));
useBreadcrumb(() => game.value?.title ?? null);

const isStillToBePlayed = computed(() => game.value !== null && ['upcoming', 'ongoing'].includes(game.value.status));

async function load(): Promise<void> {
    status.value = 'loading';
    try {
        game.value = await fetchGame(gameId.value);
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

/* Registration and reminder. */
const isRegistering = ref(false);
/** The reminders still possible, whose moment is not past. */
const reminderOptions = computed<GameReminderTime[]>(() =>
    game.value === null ? [] : (['day', 'hour'] as const).filter((reminder) => canStillRemind(game.value!, reminder, now.value)),
);
/** The registered players choose their reminder on the page, while one can still be sent. */
const showsReminderChoice = computed(
    () => isRegistered.value && (game.value?.can.update_registration ?? false) && isStillToBePlayed.value && reminderOptions.value.length > 0,
);
/** Too late for a reminder: the registered players are told they will hear of the room or the link, still to come. */
const isTooLateToRemind = computed(
    () => isRegistered.value && isStillToBePlayed.value && reminderOptions.value.length === 0 && opensAt.value !== null,
);

/** Saves the reminder at once, shown chosen meanwhile and restored when it fails. */
async function chooseReminder(reminder: GameReminderTime | null): Promise<void> {
    const registration = game.value?.registration;
    if (!game.value || !registration || registration.reminder === reminder) {
        return;
    }
    const previous = registration.reminder;
    registration.reminder = reminder;
    try {
        game.value.registration = await changeGameReminder(game.value.id, reminder);
    } catch {
        registration.reminder = previous;
        showToast(t('games.reminders.failed'), 'error');
    }
}

async function register(): Promise<void> {
    if (!game.value) {
        return;
    }
    isRegistering.value = true;
    try {
        await registerForGame(game.value.id);
        await load();
        showToast(t('games.registration.done'));
    } catch (error) {
        showToast(errorMessage(error, t('games.registration.failed')), 'error');
        await load();
    } finally {
        isRegistering.value = false;
    }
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

/* The organizer ends the game once started, whether before or after its estimated end: it is over only then. */
const isConfirmingEnd = ref(false);
const isEnding = ref(false);
const endError = ref<string | null>(null);

function confirmEnd(): void {
    endError.value = null;
    isConfirmingEnd.value = true;
}

async function end(): Promise<void> {
    if (!game.value) {
        return;
    }
    isEnding.value = true;
    try {
        await endGame(game.value.id);
        isConfirmingEnd.value = false;
        await load();
        showToast(t('games.end.ended'));
    } catch (error) {
        endError.value = errorMessage(error, t('common.unexpectedError'));
    } finally {
        isEnding.value = false;
    }
}

/*
 * What a player does first: registering, unregistering, entering or watching the room. The organizer manages the game
 * from its management page and never unregisters.
 */
const canUnregister = computed(() => !isOrganizer.value && (game.value?.can.unregister ?? false));
const canEnterRoom = computed(() => game.value?.can.play === true && game.value.play != null && game.value.play.status !== 'ended');
/** Whoever sees the game watches its open room, a player too (on a TV, for example). */
const canWatchRoom = computed(() => game.value?.can.watch === true && game.value.play != null && game.value.play.status !== 'ended');

/**
 * Message of the title card about joining the game while it is still to be played: how visitors register, when the
 * room opens for a registered player (and the organizer), or why one can no longer register.
 */
const playerNotice = computed<'sign-in' | 'link-not-yet' | 'closed' | null>(() => {
    if (game.value === null || !isStillToBePlayed.value) {
        return null;
    }
    if (isOrganizer.value) {
        return game.value.play == null ? 'link-not-yet' : null;
    }
    if (!isMember.value) {
        return 'sign-in';
    }
    if (isRegistered.value) {
        return game.value.play != null ? null : 'link-not-yet';
    }

    return game.value.can.register ? null : 'closed';
});

/** When the room opens, while it is still to come. */
const opensAt = computed(() => {
    const opening = game.value?.room_opens_at;

    return opening && new Date(opening) > now.value ? opening : null;
});

const hasActions = computed(
    () =>
        game.value !== null &&
        (isOrganizer.value ||
            game.value.can.end),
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
            <!-- Title card, mirroring the game cards on /games. -->
            <article
                class="mt-2 rounded-xl border bg-white dark:bg-zinc-900 shadow-xs"
                :class="
                    game.status === 'ongoing'
                        ? 'border-emerald-200 dark:border-emerald-900'
                        : 'border-zinc-200 dark:border-zinc-800'
                "
            >
                <div class="flex flex-col gap-3 p-4 sm:p-5">
                    <div class="flex items-center justify-between gap-2">
                        <span class="inline-flex min-w-0 items-center gap-1.5 text-sm font-medium text-zinc-600 dark:text-zinc-400">
                            <GameModeIcon :mode="game.room.mode" class="size-6 shrink-0" />
                            <span class="truncate">{{ $t(`games.modes.${game.room.mode}`) }}</span>
                        </span>
                        <span
                            v-if="game.status === 'ongoing'"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-md bg-emerald-50 dark:bg-emerald-950/60 px-2 py-0.5 text-xs font-medium text-emerald-700 dark:text-emerald-400"
                        >
                            <span aria-hidden="true" class="relative flex size-2 shrink-0">
                                <span class="absolute inline-flex size-full rounded-full bg-emerald-400 opacity-75 motion-safe:animate-ping" />
                                <span class="relative inline-flex size-2 rounded-full bg-emerald-500" />
                            </span>
                            {{ $t('games.status.ongoing') }}
                        </span>
                        <GameStatusBadge v-else :status="game.status" />
                    </div>

                    <h1 class="min-w-0 text-2xl font-semibold break-words text-zinc-900 dark:text-zinc-100">{{ game.title }}</h1>

                    <p
                        class="text-sm tabular-nums"
                        :class="
                            game.status === 'ongoing'
                                ? 'text-emerald-700 dark:text-emerald-400'
                                : 'text-zinc-600 dark:text-zinc-400'
                        "
                    >
                        <GameDateTime
                            :scheduled-at="game.scheduled_at"
                            :ends-at="game.ends_at"
                            :duration-minutes="game.duration_minutes"
                        />
                    </p>

                    <p v-if="game.description" class="text-sm whitespace-pre-line break-words text-zinc-700 dark:text-zinc-300">{{ game.description }}</p>

                    <p v-if="game.organizer" class="text-sm text-zinc-600 dark:text-zinc-400">
                        <i18n-t keypath="games.organizedBy" scope="global">
                            <template #user><UserLink :user="game.organizer" /></template>
                        </i18n-t>
                    </p>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-1 text-xs">
                        <div class="flex flex-wrap items-center gap-2">
                            <!-- Members open the list of the players; visitors, never given their names, only see the count. -->
                            <button
                                v-if="game.players"
                                type="button"
                                class="inline-flex shrink-0 items-center rounded-md bg-zinc-100 dark:bg-zinc-800 px-2 py-0.5 font-medium text-zinc-700 dark:text-zinc-300 tabular-nums underline decoration-dotted underline-offset-2 hover:bg-zinc-200 dark:hover:bg-zinc-700 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                                aria-haspopup="dialog"
                                @click="isShowingPlayers = true"
                            >
                                {{ $t('games.seats', { taken: game.players_count, capacity: game.capacity }) }}
                            </button>
                            <CountBadge v-else :label="$t('games.seats', { taken: game.players_count, capacity: game.capacity })" />
                            <VisibilityBadge :visibility="game.visibility" />
                            <span v-if="game.room.mode === 'guessing' && game.room.only_organizer_draws" class="whitespace-nowrap text-zinc-500 dark:text-zinc-400">
                                · {{ $t('games.onlyOrganizerDraws') }}
                            </span>
                        </div>
                        <span
                            v-if="isRegistered"
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-md px-2 py-0.5 font-medium"
                            :class="
                                isOrganizer
                                    ? 'bg-brand-50 dark:bg-brand-950 text-brand-700 dark:text-brand-300'
                                    : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300'
                            "
                        >
                            <span aria-hidden="true" class="size-1.5 shrink-0 rounded-full bg-brand-600 dark:bg-brand-400" />
                            {{ isOrganizer ? $t('games.registration.organizer') : $t('games.registered') }}
                        </span>
                    </div>
                </div>
                <!-- When the link comes, or why registering is closed; visitors are told how to register under "Join the game". -->
                <div v-if="playerNotice && playerNotice !== 'sign-in'" class="border-t border-zinc-200 dark:border-zinc-800 px-4 py-3">
                    <p v-if="playerNotice === 'link-not-yet'" class="text-sm">
                        <span class="font-medium">{{ $t('room.join.notYet') }}</span>
                        <span v-if="opensAt" class="text-zinc-500 dark:text-zinc-400">
                            · {{ $t('games.join.opensAt', { time: formatGameStart(opensAt) }) }}
                        </span>
                    </p>
                    <p v-else class="text-sm text-zinc-500 dark:text-zinc-400">
                        {{ game.players_count >= game.capacity ? $t('games.registration.full') : $t('games.registration.closed') }}
                    </p>
                </div>
                <!-- The reminder of a registered player, saved at once. -->
                <div v-if="showsReminderChoice" class="border-t border-zinc-200 dark:border-zinc-800 px-4 py-3">
                    <fieldset class="flex min-w-0 max-w-full items-center gap-1.5">
                        <legend class="sr-only">{{ $t('games.reminders.legend') }}</legend>
                        <span class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400" aria-hidden="true">{{ $t('games.reminders.prefix') }}</span>
                        <ScrollingRow class="gap-1.5 pointer-coarse:-my-3 pointer-coarse:py-3">
                            <label
                                v-for="option in [...reminderOptions, null]"
                                :key="option ?? 'none'"
                                :class="listPillClass(game.registration?.reminder === option)"
                            >
                                <input
                                    type="radio"
                                    class="sr-only"
                                    name="game-reminder"
                                    :checked="game.registration?.reminder === option"
                                    @change="chooseReminder(option)"
                                />
                                {{ option === null ? $t('games.reminders.none') : $t(`games.reminders.${option}`) }}
                            </label>
                        </ScrollingRow>
                    </fieldset>
                    <p class="mt-2 text-xs text-zinc-500 dark:text-zinc-400">
                        <i18n-t keypath="games.reminders.hint" scope="global">
                            <template #preferences>
                                <RouterLink :to="{ name: 'emails' }" class="underline">{{ $t('games.reminders.preferences') }}</RouterLink>
                            </template>
                        </i18n-t>
                    </p>
                </div>
                <p v-else-if="isTooLateToRemind" class="border-t border-zinc-200 dark:border-zinc-800 px-4 py-3 text-xs text-zinc-500 dark:text-zinc-400">
                    {{ $t('games.reminders.tooLate.room') }}
                </p>
                <div v-if="hasActions" class="border-t border-zinc-200 dark:border-zinc-800 px-4 py-3">
                    <ScrollingRow class="gap-2 *:shrink-0 [&>:not(dialog)]:whitespace-nowrap">
                        <RouterLink v-if="isOrganizer" :to="{ name: 'games.edit', params: { id: game.id } }" :class="secondaryButtonClass">
                            <AppIcon name="manage" />
                            {{ $t('games.edit.button') }}
                        </RouterLink>
                        <button v-if="game.can.end" type="button" :class="secondaryButtonClass" aria-haspopup="dialog" @click="confirmEnd">
                            <AppIcon name="stop" />
                            {{ $t('games.end.button') }}
                        </button>
                    </ScrollingRow>
                </div>
            </article>

            <p
                v-if="game.status === 'cancelled' && game.rescheduled_to_id"
                role="status"
                class="mt-4 rounded-xl border border-red-200 dark:border-red-900 bg-red-50 dark:bg-red-950/40 p-4 text-sm text-red-800 dark:text-red-300"
            >
                {{ $t('games.show.rescheduled') }}
                <RouterLink :to="{ name: 'games.show', params: { id: game.rescheduled_to_id } }" class="font-medium underline">
                    {{ $t('games.show.seeNewGame') }}
                </RouterLink>
            </p>

            <!-- Joining the game: how it works, registering or unregistering, and opening the room (or how a visitor registers). -->
            <section v-if="isStillToBePlayed && game.play?.status !== 'ended'" class="mt-4" :class="listPanelClass" aria-labelledby="game-join-title">
                <div :class="listPanelHeaderClass">
                    <h2 id="game-join-title" class="text-lg font-semibold">{{ $t('games.join.title') }}</h2>
                </div>

                <ul class="mt-4 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                    <li>{{ $t('room.join.how', { minutes: ROOM_OPENS_MINUTES_BEFORE }) }}</li>
                    <li>{{ $t('room.join.howLaunch', { minutes: ROOM_LAUNCHES_MINUTES_AFTER }) }}</li>
                    <li>{{ $t('room.join.howNotified') }}</li>
                    <li>{{ $t('room.join.howWords') }}</li>
                    <li>{{ $t('games.join.howEnd') }}</li>
                </ul>

                <SignInCallout
                    v-if="playerNotice === 'sign-in'"
                    class="mt-4"
                    :message="auth.isAuthenticated ? $t('games.registration.verifyEmail') : $t('games.registration.guest')"
                />

                <div v-if="game.can.register || canUnregister || canEnterRoom || canWatchRoom" class="mt-4 flex flex-wrap justify-end gap-2">
                    <button v-if="canUnregister" type="button" :class="secondaryButtonClass" aria-haspopup="dialog" @click="isConfirmingUnregister = true">
                        <AppIcon name="leave" />
                        {{ $t('games.registration.unregister') }}
                    </button>
                    <button
                        v-if="game.can.register"
                        type="button"
                        :disabled="isRegistering"
                        :class="primaryButtonClass"
                        @click="register"
                    >
                        <AppIcon name="check" />
                        {{ $t('games.registration.register') }}
                    </button>
                    <div v-if="canWatchRoom" class="relative" @focusout="watchMenu.onFocusOut" @keydown="watchMenu.onKeydown">
                        <MenuBackdrop :is-shown="watchMenu.isOpen.value" @close="watchMenu.close" />
                        <button
                            type="button"
                            :class="canEnterRoom ? secondaryButtonClass : primaryButtonClass"
                            aria-haspopup="menu"
                            :aria-expanded="watchMenu.isOpen.value"
                            aria-controls="game-watch-menu"
                            @click="watchMenu.toggle"
                        >
                            <AppIcon name="eye" />
                            {{ $t('room.join.watch') }}
                            <AppIcon name="chevron-down" class="size-4! opacity-70" />
                        </button>
                        <div
                            v-if="watchMenu.isOpen.value"
                            id="game-watch-menu"
                            role="menu"
                            class="absolute right-0 z-20 mt-2 w-56 overflow-hidden rounded-xl border border-zinc-200 bg-white py-1 shadow-lg dark:border-zinc-800 dark:bg-zinc-900"
                        >
                            <RouterLink
                                role="menuitem"
                                :to="{ name: 'games.watch', params: { id: game.id } }"
                                class="flex items-center gap-2 px-3 py-2 text-sm text-zinc-700 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                                @click="watchMenu.close"
                            >
                                <AppIcon name="eye" class="size-4! text-zinc-500 dark:text-zinc-400" />
                                {{ $t('room.join.watch') }}
                            </RouterLink>
                            <RouterLink
                                role="menuitem"
                                :to="{ name: 'games.tv', params: { id: game.id } }"
                                class="flex items-center gap-2 px-3 py-2 text-sm text-zinc-700 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                                @click="watchMenu.close"
                            >
                                <AppIcon name="eye" class="size-4! text-zinc-500 dark:text-zinc-400" />
                                {{ $t('room.join.watchTv') }}
                            </RouterLink>
                        </div>
                    </div>
                    <RouterLink v-if="canEnterRoom" :to="{ name: 'games.play', params: { id: game.id } }" :class="primaryButtonClass">
                        <AppIcon name="play" />
                        {{ $t('room.join.enter') }}
                    </RouterLink>
                </div>
            </section>

            <!-- Once the play of its room is over and played: its ranking and its drawings. -->
            <GamePlayResults v-if="game.play?.results" class="mt-4" :game-id="game.id" :results="game.play.results" :only-organizer-draws="game.room?.only_organizer_draws" />

            <!-- The rules of the game: how its room plays and which words are played. -->
            <section class="mt-4" :class="listPanelClass" aria-labelledby="game-rules-title">
                <div :class="listPanelHeaderClass">
                    <h2 id="game-rules-title" class="text-lg font-semibold">{{ $t('games.rules.title') }}</h2>
                </div>
                <ul v-if="rules.length > 0" class="mt-4 list-disc space-y-1 pl-5 text-sm text-zinc-600 dark:text-zinc-400">
                    <li v-for="rule in rules" :key="rule">{{ rule }}</li>
                </ul>
                <p v-else class="mt-4 text-sm text-zinc-600 dark:text-zinc-400">{{ $t('games.rules.none') }}</p>
            </section>

            <!-- The groups the words come from. Hidden when there is no group to show. -->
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
            </section>

            <ModalDialog v-if="game.players" v-model:open="isShowingPlayers" :title="`${$t('games.players.title')} (${game.players_count} / ${game.capacity})`">
                <template #title-end>
                    <button
                        type="button"
                        class="-m-1 shrink-0 rounded-lg p-1.5 text-zinc-500 dark:text-zinc-400 hover:bg-zinc-100 dark:hover:bg-zinc-800 hover:text-zinc-900 dark:hover:text-zinc-100 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                        :aria-label="$t('common.close')"
                        :title="$t('common.close')"
                        @click="isShowingPlayers = false"
                    >
                        <AppIcon name="close" />
                    </button>
                </template>
                <ul class="mt-2 divide-y divide-zinc-100 text-zinc-900 dark:divide-zinc-800 dark:text-zinc-100">
                    <li
                        v-for="player in game.players"
                        :key="player.id"
                        class="flex items-center gap-3 py-2 text-sm"
                    >
                        <UserAvatar :user="player" size="sm" />
                        <span class="min-w-0 flex-1 truncate font-medium">
                            <UserLink :user="player" />
                        </span>
                        <span v-if="player.id === game.organizer?.id" class="shrink-0 text-xs text-zinc-500 dark:text-zinc-400">
                            {{ $t('games.players.organizer') }}
                        </span>
                    </li>
                </ul>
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
                v-model:open="isConfirmingEnd"
                :title="$t('games.end.title')"
                :message="game.play != null && game.play.status !== 'ended' ? $t('games.end.messageRoom') : $t('games.end.message')"
                :confirm-label="$t('games.end.button')"
                :is-processing="isEnding"
                :error="endError"
                @confirm="end"
            />
        </template>
    </AppLayout>
</template>
