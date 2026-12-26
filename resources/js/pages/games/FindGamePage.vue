<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter, RouterLink, type LocationQueryRaw } from 'vue-router';
import { createGameAlert } from '@/api/gameAlerts';
import { fetchGames, type GameFilters } from '@/api/games';
import { fetchUser } from '@/api/users';
import { fetchWordGroupsByIds } from '@/api/wordGroups';
import AppIcon from '@/components/AppIcon.vue';
import AppLayout from '@/components/AppLayout.vue';
import EmptyState from '@/components/EmptyState.vue';
import GameListRow from '@/components/GameListRow.vue';
import GameModeIcon from '@/components/GameModeIcon.vue';
import LoadError from '@/components/LoadError.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import OngoingGameCard from '@/components/OngoingGameCard.vue';
import ScrollingRow from '@/components/ScrollingRow.vue';
import SiteVersionNote from '@/components/SiteVersionNote.vue';
import SortControl from '@/components/SortControl.vue';
import WordGroupPickerDialog from '@/components/WordGroupPickerDialog.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { explorerPillClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { GAME_MAX_WORD_GROUPS } from '@/lib/games';
import { intlLocale } from '@/lib/i18n';
import { currentSiteVersion } from '@/lib/siteVersion';
import type { SortCriterion } from '@/lib/sorting';
import { useAuthStore } from '@/stores/auth';
import type { Game, GameDrawers, GameLength, GameMode, GameSize, GameSort, GameStatus, GameTimeSlot, SortDirection, WordGroup, WordGroupsMatch } from '@/types/models';

/**
 * Finding a game to play, in the language of the version of the site, among the games the user can see (public ones,
 * and the private ones they organize, play or opened the link of). Filters, all kept in the address so that a filtered
 * list can be shared: the title (`q`), the groups taken (`groups=id,id`, one of them or each of them with `match=all`),
 * the days (`from`, `to`, `YYYY-MM-DD` on the device), the state (`status`: ongoing and to come by default, `past`,
 * `cancelled`, or `all` when none is chosen), the games with seats left (`seats=1`, for ongoing and to come games
 * only) and, for members, one of: the games they joined
 * (`involvement=registered`), organized
 * (`involvement=organized`) or do not play yet (`new=1`), the parts
 * of the day and days of the week on the device's clock (`slots`, `days` from 1 for Monday), the sizes and lengths
 * (`sizes`, `lengths`), the modes (`modes`) and, for members, the organizer's name
 * (`organizer`). Only the title, the state and the seats left
 * are always shown: the other filters are in a dialog, those chosen listed as removable chips. Then the sort (`sort`,
 * `direction`). The games
 * being played come first, as cards under "Right now" (when the ongoing ones are among the states shown, the 24 first
 * at most), then the other games, a list growing a page at a time, split by the day they start on the device when
 * sorted by date.
 */
const { t } = useI18n();
const { showToast } = useToasts();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
usePageTitle(() => t('games.find.title'));

const PER_PAGE = 24;
type StatusFilter = 'active' | 'past' | 'cancelled';
const STATUS_FILTERS: StatusFilter[] = ['active', 'past', 'cancelled'];
const ALL_STATUSES: GameStatus[] = ['ongoing', 'upcoming', 'past', 'cancelled'];
const ACTIVE_STATUSES: GameStatus[] = ['ongoing', 'upcoming'];
const TIME_SLOTS: GameTimeSlot[] = ['morning', 'afternoon', 'evening', 'night'];
const WEEKDAYS = [1, 2, 3, 4, 5, 6, 7];
const SIZES: GameSize[] = ['small', 'medium', 'large'];
const LENGTHS: GameLength[] = ['short', 'medium', 'long'];
const MODES: GameMode[] = ['guessing', 'telephone', 'impostor', 'intercept', 'chameleon', 'codenames'];
const DRAWERS: GameDrawers[] = ['everyone', 'organizer'];
const SORTS: GameSort[] = ['date', 'seats_left', 'players'];
const DAY_PATTERN = /^\d{4}-\d{2}-\d{2}$/;

const isMember = computed(() => auth.isVerified);

/** A query parameter's text, empty when missing. */
function queryText(key: string): string {
    const value = route.query[key];

    return typeof value === 'string' ? value : '';
}

/** A comma-separated query parameter's values among those allowed. */
function queryList<T extends string | number>(key: string, allowed: readonly T[]): T[] {
    const values = queryText(key).split(',');

    return allowed.filter((value) => values.includes(String(value)));
}

const q = computed(() => queryText('q'));
const wordGroupIds = computed(() => [...new Set(queryText('groups').split(',').filter(Boolean))].slice(0, GAME_MAX_WORD_GROUPS));
const wordGroupsMatch = computed<WordGroupsMatch>(() => (queryText('match') === 'all' ? 'all' : 'any'));
const fromDay = computed(() => (DAY_PATTERN.test(queryText('from')) ? queryText('from') : ''));
const toDay = computed(() => (DAY_PATTERN.test(queryText('to')) ? queryText('to') : ''));
const selectedStatus = computed<StatusFilter | undefined>(() => {
    const value = queryText('status');
    if (value === 'all') {
        return undefined;
    }

    return value === 'past' || value === 'cancelled' ? value : 'active';
});
/** Seats left only matter to the games that can still be joined. */
const canFilterSeats = computed(() => !selectedStatus.value || selectedStatus.value === 'active');
const seatsLeft = computed(() => canFilterSeats.value && queryText('seats') === '1');
/** The states shown: ongoing and to come by default, the closed state chosen, or all states (or joinable ones when filtering seats). */
const shownStatuses = computed<GameStatus[]>(() => {
    if (!selectedStatus.value) {
        return seatsLeft.value ? ACTIVE_STATUSES : ALL_STATUSES;
    }

    return selectedStatus.value === 'active' ? ACTIVE_STATUSES : [selectedStatus.value];
});
type Involvement = 'registered' | 'organized';
const organizerId = computed(() => (isMember.value ? queryText('organizer_id') : ''));
const playerId = computed(() => (isMember.value ? queryText('player') : ''));
/** Whether the filter targets the current user as organizer or player (mapped to the "Mine" pills). */
const isOwnOrganizer = computed(() => Boolean(isMember.value && auth.user?.id && organizerId.value === auth.user.id));
const isOwnPlayer = computed(() => Boolean(isMember.value && auth.user?.id && playerId.value === auth.user.id));
const involvement = computed<Involvement | undefined>(() => (isMember.value ? queryList<Involvement>('involvement', ['registered', 'organized'])[0] : undefined));
const notRegistered = computed(() => isMember.value && !involvement.value && !isOwnOrganizer.value && !isOwnPlayer.value && queryText('new') === '1');
/** The user's part in the games, one choice at most: registered, played, organized, or not joined yet. */
type MineChoice = Involvement | 'played' | 'new';
const mineChoice = computed<MineChoice | undefined>(() => {
    if (isOwnOrganizer.value) {
        return 'organized';
    }
    if (isOwnPlayer.value) {
        return 'played';
    }

    return involvement.value ?? (notRegistered.value ? 'new' : undefined);
});
const MINE_CHOICES: MineChoice[] = ['registered', 'played', 'organized', 'new'];

function mineQueryChanges(choice: MineChoice | undefined): LocationQueryRaw {
    const myId = auth.user?.id;

    return {
        involvement: choice === 'registered' ? 'registered' : undefined,
        organizer_id: choice === 'organized' && myId ? myId : isOwnOrganizer.value ? undefined : route.query.organizer_id,
        player: choice === 'played' && myId ? myId : isOwnPlayer.value ? undefined : route.query.player,
        new: choice === 'new' ? '1' : undefined,
    };
}

function chooseMine(choice: MineChoice, isChecked: boolean): void {
    replaceQuery(mineQueryChanges(isChecked ? choice : undefined));
}
const timeSlots = computed(() => queryList('slots', TIME_SLOTS));
const weekdays = computed(() => queryList('days', WEEKDAYS));
const sizes = computed(() => queryList('sizes', SIZES));
const lengths = computed(() => queryList('lengths', LENGTHS));
const modes = computed(() => queryList('modes', MODES));
const drawers = computed<GameDrawers | undefined>(() => queryList('drawers', DRAWERS)[0]);
function chooseDrawers(choice: GameDrawers, isChecked: boolean): void {
    replaceQuery({ drawers: isChecked ? choice : undefined });
}
const organizer = computed(() => (isMember.value ? queryText('organizer') : ''));
const userNames = ref<Record<string, string>>({});
watch(
    [organizerId, playerId, isMember],
    async ([orgId, plId, member]) => {
        if (!member) {
            return;
        }
        for (const id of [orgId, plId]) {
            if (id && !userNames.value[id]) {
                try {
                    const profile = await fetchUser(id);
                    userNames.value = { ...userNames.value, [id]: profile.name };
                } catch {
                    // Keep the filter active even if the user's name cannot be loaded.
                }
            }
        }
    },
    { immediate: true },
);
const availableSorts = computed<GameSort[]>(() => (canFilterSeats.value ? SORTS : SORTS.filter((value) => value !== 'seats_left')));
const sort = computed<GameSort>(() => queryList('sort', availableSorts.value)[0] ?? 'date');
const defaultDirections = computed<Record<GameSort, SortDirection>>(() => ({
    date: selectedStatus.value === 'past' || selectedStatus.value === 'cancelled' ? 'desc' : 'asc',
    seats_left: 'desc',
    players: 'desc',
}));
const direction = computed<SortDirection>(() => (queryText('direction') === 'asc' || queryText('direction') === 'desc' ? (queryText('direction') as SortDirection) : defaultDirections.value[sort.value]));

/** The day after a `YYYY-MM-DD` day, at midnight on the device. */
function dayAfter(day: string): Date {
    const date = new Date(`${day}T00:00`);
    date.setDate(date.getDate() + 1);

    return date;
}

/** The filters of the games, ongoing ones and the others. */
const filters = computed<GameFilters>(() => ({
    involvement: involvement.value,
    q: q.value,
    wordGroupIds: wordGroupIds.value,
    wordGroupsMatch: wordGroupsMatch.value,
    startsFrom: fromDay.value ? new Date(`${fromDay.value}T00:00`) : undefined,
    startsBefore: toDay.value ? dayAfter(toDay.value) : undefined,
    seatsLeft: seatsLeft.value,
    notRegistered: notRegistered.value,
    timeSlots: timeSlots.value,
    weekdays: weekdays.value,
    sizes: sizes.value,
    lengths: lengths.value,
    modes: modes.value,
    drawers: drawers.value,
    organizer: organizer.value,
    organizerId: organizerId.value || undefined,
    playerId: playerId.value || undefined,
}));

/**
 * The dialog of the filters other than the title, the states and the seats left. Changes stay in a local draft while
 * the dialog is open; only "Show the games" applies them to the URL and reloads the list.
 */
const areFiltersOpen = ref(false);
const draft = reactive({
    wordGroupIds: [] as string[],
    wordGroupsMatch: 'any' as WordGroupsMatch,
    fromDay: '',
    toDay: '',
    timeSlots: [] as GameTimeSlot[],
    weekdays: [] as number[],
    sizes: [] as GameSize[],
    lengths: [] as GameLength[],
    drawers: undefined as GameDrawers | undefined,
    organizer: '',
});

function openFilters(): void {
    draft.wordGroupIds = [...wordGroupIds.value];
    draft.wordGroupsMatch = wordGroupsMatch.value;
    draft.fromDay = fromDay.value;
    draft.toDay = toDay.value;
    draft.timeSlots = [...timeSlots.value];
    draft.weekdays = [...weekdays.value];
    draft.sizes = [...sizes.value];
    draft.lengths = [...lengths.value];
    draft.drawers = drawers.value;
    draft.organizer = organizer.value;
    areFiltersOpen.value = true;
}

function keepFilters(): void {
    const trimmedOrganizer = draft.organizer.trim();
    const groups = draft.wordGroupIds.slice(0, GAME_MAX_WORD_GROUPS);
    replaceQuery({
        groups: groups.length ? groups.join(',') : undefined,
        match: groups.length > 1 && draft.wordGroupsMatch === 'all' ? 'all' : undefined,
        from: draft.fromDay || undefined,
        to: draft.toDay || undefined,
        slots: draft.timeSlots.length ? draft.timeSlots.join(',') : undefined,
        days: draft.weekdays.length ? draft.weekdays.join(',') : undefined,
        sizes: draft.sizes.length ? draft.sizes.join(',') : undefined,
        lengths: draft.lengths.length ? draft.lengths.join(',') : undefined,
        drawers: draft.drawers,
        organizer: trimmedOrganizer || undefined,
    });
    areFiltersOpen.value = false;
}

function toggleDraftList<T extends string | number>(list: T[], value: T, isChecked: boolean): T[] {
    return isChecked ? (list.includes(value) ? list : [...list, value]) : list.filter((item) => item !== value);
}

const draftDialogFiltersCount = computed(
    () =>
        draft.wordGroupIds.length +
        (draft.fromDay ? 1 : 0) +
        (draft.toDay ? 1 : 0) +
        draft.timeSlots.length +
        draft.weekdays.length +
        draft.sizes.length +
        draft.lengths.length +
        (draft.drawers ? 1 : 0) +
        (draft.organizer.trim() ? 1 : 0),
);
const dialogFiltersCount = computed(
    () =>
        wordGroupIds.value.length +
        (fromDay.value ? 1 : 0) +
        (toDay.value ? 1 : 0) +
        timeSlots.value.length +
        weekdays.value.length +
        sizes.value.length +
        lengths.value.length +
        (drawers.value ? 1 : 0) +
        (organizer.value ? 1 : 0) +
        (organizerId.value && !isOwnOrganizer.value ? 1 : 0) +
        (playerId.value && !isOwnPlayer.value ? 1 : 0),
);
const hasFilters = computed(
    () => Boolean(q.value || seatsLeft.value || modes.value.length || mineChoice.value || dialogFiltersCount.value || selectedStatus.value !== 'active'),
);

/** Clears the filters inside the dialog draft without touching the URL yet. */
function resetDialogFilters(): void {
    draft.wordGroupIds = [];
    draft.wordGroupsMatch = 'any';
    draft.fromDay = '';
    draft.toDay = '';
    draft.timeSlots = [];
    draft.weekdays = [];
    draft.sizes = [];
    draft.lengths = [];
    draft.drawers = undefined;
    draft.organizer = '';
}

/** Changes the address, without adding to the history. */
function replaceQuery(changes: LocationQueryRaw): void {
    void router.replace({ query: { ...route.query, ...changes } });
}

/** Adds a value to a comma-separated list of the address, or takes it out. */
function toggleInQuery<T extends string | number>(key: string, current: T[], value: T, isChecked: boolean): void {
    const next = isChecked ? [...current, value] : current.filter((item) => item !== value);
    replaceQuery({ [key]: next.length ? next.join(',') : undefined });
}

function toggleStatus(status: StatusFilter, isChecked: boolean): void {
    const clearsDirection = sort.value === 'date' ? { direction: undefined } : {};

    if (!isChecked) {
        replaceQuery({ status: 'all', ...clearsDirection });

        return;
    }

    const isClosed = status !== 'active';

    replaceQuery({
        status: isClosed ? status : undefined,
        ...(isClosed ? { seats: undefined } : {}),
        ...(isClosed && sort.value === 'seats_left' ? { sort: undefined, direction: undefined } : clearsDirection),
    });
}

function resetFilters(): void {
    void router.replace({ query: {} });
}

const titleInput = ref(q.value);
watch(q, (value) => (titleInput.value = value));

const statusOptions = computed(() =>
    STATUS_FILTERS.map((value) => ({
        value,
        label: value === 'active' ? t('games.find.filters.activeStatus') : t(`games.status.${value}`),
    })),
);
const timeSlotOptions = computed(() => TIME_SLOTS.map((value) => ({ value, label: t(`games.find.filters.timeSlots.${value}`) })));
/** The days of the week from Monday, named in the interface's language (1 January 2024 was a Monday). */
const weekdayOptions = computed(() => {
    const format = new Intl.DateTimeFormat(intlLocale(), { weekday: 'short' });

    return WEEKDAYS.map((value) => ({ value, label: format.format(new Date(2024, 0, value)) }));
});
const sizeOptions = computed(() => SIZES.map((value) => ({ value, label: t(`games.find.filters.sizes.${value}`) })));
const lengthOptions = computed(() => LENGTHS.map((value) => ({ value, label: t(`games.find.filters.lengths.${value}`) })));
const modeOptions = computed(() => MODES.map((value) => ({ value, label: t(`games.find.filters.modes.${value}`) })));
const drawersOptions = computed(() => DRAWERS.map((value) => ({ value, label: t(`games.find.filters.drawers.${value}`) })));
/** A day of the address (`YYYY-MM-DD`), as the interface's language writes it. */
function formatDay(day: string): string {
    return new Intl.DateTimeFormat(intlLocale(), { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(`${day}T00:00`));
}

/** The filters chosen in the dialog, shown under the quick filters, each with what takes it out. */
const activeFilters = computed<{ key: string; label: string; remove: () => void }[]>(() => [
    ...chosenWordGroups.value.map((wordGroup) => ({ key: `group-${wordGroup.id}`, label: wordGroup.name, remove: () => toggleWordGroup(wordGroup) })),
    ...(fromDay.value ? [{ key: 'from', label: t('games.find.filters.dates.since', { date: formatDay(fromDay.value) }), remove: () => replaceQuery({ from: undefined }) }] : []),
    ...(toDay.value ? [{ key: 'to', label: t('games.find.filters.dates.until', { date: formatDay(toDay.value) }), remove: () => replaceQuery({ to: undefined }) }] : []),
    ...timeSlotOptions.value
        .filter((option) => timeSlots.value.includes(option.value))
        .map((option) => ({ key: `slot-${option.value}`, label: option.label, remove: () => toggleInQuery('slots', timeSlots.value, option.value, false) })),
    ...weekdayOptions.value
        .filter((option) => weekdays.value.includes(option.value))
        .map((option) => ({ key: `day-${option.value}`, label: option.label, remove: () => toggleInQuery('days', weekdays.value, option.value, false) })),
    ...sizeOptions.value
        .filter((option) => sizes.value.includes(option.value))
        .map((option) => ({ key: `size-${option.value}`, label: option.label, remove: () => toggleInQuery('sizes', sizes.value, option.value, false) })),
    ...lengthOptions.value
        .filter((option) => lengths.value.includes(option.value))
        .map((option) => ({ key: `length-${option.value}`, label: option.label, remove: () => toggleInQuery('lengths', lengths.value, option.value, false) })),
    ...(drawers.value ? [{ key: 'drawers', label: t(`games.find.filters.drawers.${drawers.value}`), remove: () => chooseDrawers(drawers.value!, false) }] : []),
    ...(organizer.value ? [{ key: 'organizer', label: t('games.find.filters.organizerChip', { name: organizer.value }), remove: () => replaceQuery({ organizer: undefined }) }] : []),
    ...(organizerId.value && !isOwnOrganizer.value
        ? [
              {
                  key: 'organizerId',
                  label: userNames.value[organizerId.value]
                      ? t('games.find.filters.organizerIdChip', { name: userNames.value[organizerId.value] })
                      : t('games.find.filters.organizerIdUnknown'),
                  remove: () => replaceQuery({ organizer_id: undefined }),
              },
          ]
        : []),
    ...(playerId.value && !isOwnPlayer.value
        ? [
              {
                  key: 'playerId',
                  label: userNames.value[playerId.value]
                      ? t('games.find.filters.playerChip', { name: userNames.value[playerId.value] })
                      : t('games.find.filters.playerUnknown'),
                  remove: () => replaceQuery({ player: undefined }),
              },
          ]
        : []),
]);

const sortCriteria = computed<SortCriterion<GameSort>[]>(() =>
    availableSorts.value.map((value) => ({
        value,
        label: t(`games.find.sort.${value}.label`),
        directionLabels: { asc: t(`games.find.sort.${value}.asc`), desc: t(`games.find.sort.${value}.desc`) },
    })),
);

/** The groups chosen, named once loaded; those the user cannot see are left out. */
const wordGroups = ref<WordGroup[]>([]);
const isPickerOpen = ref(false);
watch(
    [wordGroupIds, () => currentSiteVersion()],
    async ([ids]) => {
        const missing = ids.filter((id) => !wordGroups.value.some((wordGroup) => wordGroup.id === id));
        if (missing.length) {
            try {
                wordGroups.value = [...wordGroups.value, ...(await fetchWordGroupsByIds(missing))];
            } catch {
                // The chips keep the groups already named; the filter still applies.
            }
        }
    },
    { immediate: true },
);
const chosenWordGroups = computed(() => wordGroupIds.value.flatMap((id) => wordGroups.value.find((wordGroup) => wordGroup.id === id) ?? []));
const draftChosenWordGroups = computed(() => draft.wordGroupIds.flatMap((id) => wordGroups.value.find((wordGroup) => wordGroup.id === id) ?? []));

const draftPickerWordGroupIds = ref<string[]>([]);
const draftPickerWordGroups = computed(() =>
    draftPickerWordGroupIds.value.flatMap((id) => wordGroups.value.find((wordGroup) => wordGroup.id === id) ?? []),
);
const pickerSummary = computed(() => t('games.find.filters.groups.chosen', { n: draftPickerWordGroupIds.value.length }, draftPickerWordGroupIds.value.length));

watch(isPickerOpen, (open) => {
    if (open) {
        draftPickerWordGroupIds.value = [...draft.wordGroupIds];
    }
});

function setWordGroupIds(ids: string[]): void {
    replaceQuery({ groups: ids.length ? ids.slice(0, GAME_MAX_WORD_GROUPS).join(',') : undefined, match: ids.length > 1 ? route.query.match : undefined });
}

function toggleWordGroup(wordGroup: WordGroup): void {
    if (!wordGroups.value.some((known) => known.id === wordGroup.id)) {
        wordGroups.value = [...wordGroups.value, wordGroup];
    }
    setWordGroupIds(wordGroupIds.value.includes(wordGroup.id) ? wordGroupIds.value.filter((id) => id !== wordGroup.id) : [...wordGroupIds.value, wordGroup.id]);
}

function removeDraftWordGroup(wordGroupId: string): void {
    draft.wordGroupIds = draft.wordGroupIds.filter((id) => id !== wordGroupId);
    if (draft.wordGroupIds.length <= 1) {
        draft.wordGroupsMatch = 'any';
    }
}

function togglePickerWordGroup(wordGroup: WordGroup): void {
    if (!wordGroups.value.some((known) => known.id === wordGroup.id)) {
        wordGroups.value = [...wordGroups.value, wordGroup];
    }
    draftPickerWordGroupIds.value = draftPickerWordGroupIds.value.includes(wordGroup.id)
        ? draftPickerWordGroupIds.value.filter((id) => id !== wordGroup.id)
        : [...draftPickerWordGroupIds.value, wordGroup.id].slice(0, GAME_MAX_WORD_GROUPS);
}

function addPickerWordGroups(added: WordGroup[]): void {
    wordGroups.value = [...wordGroups.value, ...added.filter((wordGroup) => !wordGroups.value.some((known) => known.id === wordGroup.id))];
    draftPickerWordGroupIds.value = [...new Set([...draftPickerWordGroupIds.value, ...added.map((wordGroup) => wordGroup.id)])].slice(
        0,
        GAME_MAX_WORD_GROUPS,
    );
}

function applyPickerWordGroups(): void {
    draft.wordGroupIds = [...draftPickerWordGroupIds.value];
    if (draft.wordGroupIds.length <= 1) {
        draft.wordGroupsMatch = 'any';
    }
    isPickerOpen.value = false;
}

/** The games being played, shown apart when the ongoing ones are among the states shown. */
const showsOngoing = computed(() => shownStatuses.value.includes('ongoing'));
/** The states of the list under them. */
const listStatuses = computed(() => shownStatuses.value.filter((status) => status !== 'ongoing'));

const ongoing = reactive({
    games: [] as Game[],
    status: 'loading' as 'loading' | 'loaded' | 'failed',
});
let ongoingRequest = 0;

async function loadOngoing(): Promise<void> {
    const current = ++ongoingRequest;
    ongoing.games = [];
    if (!showsOngoing.value) {
        ongoing.status = 'loaded';

        return;
    }
    ongoing.status = 'loading';
    try {
        const result = await fetchGames({
            status: ['ongoing'],
            language: currentSiteVersion(),
            page: 1,
            perPage: PER_PAGE,
            filters: filters.value,
            sort: sort.value,
            direction: direction.value,
        });
        if (current === ongoingRequest) {
            ongoing.games = result.data;
            ongoing.status = 'loaded';
        }
    } catch {
        if (current === ongoingRequest) {
            ongoing.status = 'failed';
        }
    }
}

const list = reactive({
    games: [] as Game[],
    page: 0,
    lastPage: 1,
    status: 'loading' as 'loading' | 'loaded' | 'failed',
});
let request = 0;

async function loadPage(page: number): Promise<void> {
    const current = ++request;
    if (page === 1) {
        list.games = [];
    }
    if (!listStatuses.value.length) {
        list.page = 1;
        list.lastPage = 1;
        list.status = 'loaded';

        return;
    }
    list.status = 'loading';
    try {
        const result = await fetchGames({
            status: listStatuses.value,
            language: currentSiteVersion(),
            page,
            perPage: PER_PAGE,
            filters: filters.value,
            sort: sort.value,
            direction: direction.value,
        });
        if (current !== request) {
            return;
        }
        list.games = [...list.games, ...result.data];
        list.page = result.meta.current_page;
        list.lastPage = result.meta.last_page;
        list.status = 'loaded';
    } catch {
        if (current === request) {
            list.status = 'failed';
        }
    }
}

/**
 * The list cut in runs of games starting the same day on the device, each under that day, when sorted by date. With
 * another sort, days follow no order: a single run without a heading, each row then showing its date.
 */
const listSections = computed(() => {
    if (sort.value !== 'date') {
        return [{ key: 'all', heading: null, games: list.games }];
    }

    const format = new Intl.DateTimeFormat(intlLocale(), { weekday: 'long', day: 'numeric', month: 'long' });
    const sections: { key: string; heading: string | null; games: Game[] }[] = [];

    for (const game of list.games) {
        const start = new Date(game.scheduled_at);
        const key = start.toDateString();
        const last = sections.at(-1);

        if (last?.key === key) {
            last.games.push(game);
        } else {
            sections.push({ key, heading: format.format(start), games: [game] });
        }
    }

    return sections;
});

/** Nothing at all to show, once both lists are loaded. */
const isEmpty = computed(() => ongoing.status === 'loaded' && list.status === 'loaded' && !ongoing.games.length && !list.games.length);

/** Reloaded for other filters, another sort or another version of the site (footer), whose language the games are in. */
watch(
    () => JSON.stringify([filters.value, shownStatuses.value, sort.value, direction.value, currentSiteVersion()]),
    () => {
        void loadOngoing();
        void loadPage(1);
    },
    { immediate: true },
);

const fieldClass =
    'block w-full rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 px-3 py-2 text-sm shadow-xs focus:border-brand-500 dark:focus:border-brand-400 focus:ring-1 focus:ring-brand-500 dark:focus:ring-brand-400 focus:outline-none';
const dialogLegendClass = 'mb-2 block text-sm font-medium';

const isAlertDialogOpen = ref(false);
const alertName = ref('');
const isSavingAlert = ref(false);
const alertError = ref<string | null>(null);

const alertSummaryChips = computed<string[]>(() => [
    ...(q.value ? [t('games.alerts.chips.title', { q: q.value })] : []),
    ...activeFilters.value.filter((item) => item.key !== 'mine').map((item) => item.label),
]);

function openAlertDialog(): void {
    alertName.value = '';
    alertError.value = null;
    isAlertDialogOpen.value = true;
}

async function saveAlert(): Promise<void> {
    isSavingAlert.value = true;
    alertError.value = null;
    try {
        await createGameAlert({
            language: currentSiteVersion(),
            name: alertName.value.trim() || null,
            q: q.value || undefined,
            word_groups: wordGroupIds.value.length ? wordGroupIds.value : undefined,
            word_groups_match: wordGroupIds.value.length ? wordGroupsMatch.value : undefined,
            starts_from: filters.value.startsFrom?.toISOString(),
            starts_before: filters.value.startsBefore?.toISOString(),
            time_slots: timeSlots.value.length ? timeSlots.value : undefined,
            weekdays: weekdays.value.length ? weekdays.value : undefined,
            sizes: sizes.value.length ? sizes.value : undefined,
            lengths: lengths.value.length ? lengths.value : undefined,
            modes: modes.value.length ? modes.value : undefined,
            drawers: drawers.value,
            organizer: organizer.value || undefined,
        });
        isAlertDialogOpen.value = false;
        showToast(t('games.alerts.created'));
    } catch (error: unknown) {
        const message = (error as { response?: { data?: { message?: string } } })?.response?.data?.message;
        alertError.value = message || t('games.alerts.failed');
    } finally {
        isSavingAlert.value = false;
    }
}
</script>

<template>
    <AppLayout>
        <h1 class="mt-2 text-2xl font-semibold">{{ $t('games.find.title') }}</h1>
        <SiteVersionNote class="mt-1" message="contentIn.games" />

        <form role="search" class="mt-4" @submit.prevent="replaceQuery({ q: titleInput.trim() || undefined })">
            <label for="find-game-title" class="sr-only">{{ $t('games.find.filters.title') }}</label>
            <div class="flex gap-2">
                <div class="relative w-full">
                    <AppIcon name="search" class="pointer-events-none absolute top-1/2 left-3 -translate-y-1/2 text-zinc-400 dark:text-zinc-500" />
                    <input id="find-game-title" v-model="titleInput" type="search" maxlength="80" :placeholder="$t('games.find.filters.titlePlaceholder')" :class="[fieldClass, 'pl-9']" />
                </div>
                <button type="submit" :class="[secondaryButtonClass, 'shrink-0']">
                    {{ $t('search.submit') }}
                </button>
            </div>
        </form>

        <div class="mt-4 flex flex-col gap-3">
            <!-- The quick filters, always shown; the others are in the dialog opened by "Filters". -->
            <fieldset class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('games.find.filters.modes.legend') }}</legend>
                <span aria-hidden="true" class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400">{{ $t('games.find.filters.modes.legend') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <label v-for="option in modeOptions" :key="option.value" :class="explorerPillClass(modes.includes(option.value))">
                        <input
                            type="checkbox"
                            class="sr-only"
                            :checked="modes.includes(option.value)"
                            @change="toggleInQuery('modes', modes, option.value, ($event.target as HTMLInputElement).checked)"
                        />
                        <GameModeIcon :mode="option.value" class="size-4 shrink-0" />
                        {{ option.label }}
                    </label>
                </ScrollingRow>
            </fieldset>

            <fieldset v-if="isMember" class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('games.find.filters.mine.legend') }}</legend>
                <span aria-hidden="true" class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400">{{ $t('games.find.filters.mine.legend') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <label v-for="choice in MINE_CHOICES" :key="choice" :class="explorerPillClass(mineChoice === choice)">
                        <input
                            type="checkbox"
                            class="sr-only"
                            :checked="mineChoice === choice"
                            @change="chooseMine(choice, ($event.target as HTMLInputElement).checked)"
                        />
                        {{ $t(`games.find.filters.mine.${choice}`) }}
                    </label>
                </ScrollingRow>
            </fieldset>

            <fieldset class="flex min-w-0 max-w-full items-center gap-2">
                <legend class="sr-only">{{ $t('games.find.filters.status') }}</legend>
                <span aria-hidden="true" class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400">{{ $t('games.find.filters.status') }}</span>
                <ScrollingRow class="gap-2 pointer-coarse:-my-2 pointer-coarse:py-2">
                    <label v-for="option in statusOptions" :key="option.value" :class="explorerPillClass(selectedStatus === option.value)">
                        <input type="checkbox" class="sr-only" :checked="selectedStatus === option.value" @change="toggleStatus(option.value, ($event.target as HTMLInputElement).checked)" />
                        {{ option.label }}
                    </label>
                </ScrollingRow>
            </fieldset>

            <div class="flex flex-wrap items-center gap-2">
                <span class="shrink-0 text-sm text-zinc-500 dark:text-zinc-400">{{ $t('games.find.filters.moreLegend') }}</span>
                <label v-if="canFilterSeats" :class="explorerPillClass(seatsLeft)">
                    <input type="checkbox" class="sr-only" :checked="seatsLeft" @change="replaceQuery({ seats: ($event.target as HTMLInputElement).checked ? '1' : undefined })" />
                    {{ $t('games.find.filters.seatsLeft') }}
                </label>
                <button type="button" :class="explorerPillClass(false)" aria-haspopup="dialog" @click="openFilters">
                    <AppIcon name="filters" />
                    {{ $t('games.find.filters.button') }}
                    <span v-if="dialogFiltersCount" class="rounded-full bg-brand-600 px-1.5 text-xs text-white tabular-nums">{{ dialogFiltersCount }}</span>
                </button>
            </div>

            <!-- The filters chosen in the dialog, each removable, then resetting them all. -->
            <ul v-if="activeFilters.length || hasFilters" class="flex flex-wrap items-center gap-2" :aria-label="$t('games.find.filters.active')">
                <li
                    v-for="activeFilter in activeFilters"
                    :key="activeFilter.key"
                    class="inline-flex items-center gap-1 rounded-full bg-brand-50 dark:bg-brand-950 py-1 pr-1 pl-3 text-sm text-brand-800 dark:text-brand-200"
                >
                    {{ activeFilter.label }}
                    <button
                        type="button"
                        class="touch-target rounded-full p-0.5 hover:bg-brand-100 dark:hover:bg-brand-900"
                        :aria-label="$t('games.find.filters.groups.remove', { name: activeFilter.label })"
                        @click="activeFilter.remove"
                    >
                        <AppIcon name="close" class="size-3.5!" />
                    </button>
                </li>
                <li v-if="hasFilters">
                    <button type="button" class="py-1 text-sm font-medium text-brand-700 dark:text-brand-300 underline" @click="resetFilters">
                        {{ $t('games.find.filters.reset') }}
                    </button>
                </li>
            </ul>

            <SortControl
                :criteria="sortCriteria"
                :sort="sort"
                :direction="direction"
                :default-directions="defaultDirections"
                size="large"
                :legend="$t('games.find.sort.legend')"
                @sort="(chosenSort, chosenDirection) => replaceQuery({ sort: chosenSort === 'date' ? undefined : chosenSort, direction: chosenDirection === defaultDirections[chosenSort] ? undefined : chosenDirection })"
            />
        </div>

        <!-- The other filters, kept in a local draft until "Show the games" is clicked. -->
        <ModalDialog v-model:open="areFiltersOpen" :title="$t('games.find.filters.button')" is-wide is-dialog-focused>
            <template v-if="draftDialogFiltersCount" #title-end>
                <button type="button" class="-my-1 py-1 text-sm font-medium text-brand-700 dark:text-brand-300 underline" @click="resetDialogFilters">
                    {{ $t('games.find.filters.resetDialog') }}
                </button>
            </template>
            <div class="flex flex-col gap-5 text-zinc-900 dark:text-zinc-100">
                <fieldset>
                    <legend :class="dialogLegendClass">{{ $t('games.find.filters.groups.legend') }}</legend>
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            v-for="wordGroup in draftChosenWordGroups"
                            :key="wordGroup.id"
                            class="inline-flex items-center gap-1 rounded-full bg-brand-50 dark:bg-brand-950 py-1 pr-1 pl-3 text-sm text-brand-800 dark:text-brand-200"
                        >
                            {{ wordGroup.name }}
                            <button
                                type="button"
                                class="touch-target rounded-full p-0.5 hover:bg-brand-100 dark:hover:bg-brand-900"
                                :aria-label="$t('games.find.filters.groups.remove', { name: wordGroup.name })"
                                @click="removeDraftWordGroup(wordGroup.id)"
                            >
                                <AppIcon name="close" class="size-3.5!" />
                            </button>
                        </span>
                        <button type="button" :class="explorerPillClass(false)" @click="isPickerOpen = true">
                            <AppIcon name="plus" />
                            {{ $t('games.find.filters.groups.choose') }}
                        </button>
                    </div>
                    <div v-if="draft.wordGroupIds.length > 1" class="mt-2 flex flex-wrap gap-2">
                        <label v-for="match in ['any', 'all'] as const" :key="match" :class="explorerPillClass(draft.wordGroupsMatch === match)">
                            <input type="radio" name="groups-match" class="sr-only" :checked="draft.wordGroupsMatch === match" @change="draft.wordGroupsMatch = match" />
                            {{ $t(`games.find.filters.groups.match.${match}`) }}
                        </label>
                    </div>
                </fieldset>

                <fieldset>
                    <legend :class="dialogLegendClass">{{ $t('games.find.filters.dates.legend') }}</legend>
                    <div class="flex flex-wrap items-center gap-2">
                        <label class="flex items-center gap-2 text-sm">
                            {{ $t('games.find.filters.dates.from') }}
                            <input v-model="draft.fromDay" type="date" :max="draft.toDay || undefined" :class="[fieldClass, 'w-auto py-1']" />
                        </label>
                        <label class="flex items-center gap-2 text-sm">
                            {{ $t('games.find.filters.dates.to') }}
                            <input v-model="draft.toDay" type="date" :min="draft.fromDay || undefined" :class="[fieldClass, 'w-auto py-1']" />
                        </label>
                    </div>
                </fieldset>

                <fieldset>
                    <legend :class="dialogLegendClass">{{ $t('games.find.filters.timeSlots.legend') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="option in timeSlotOptions" :key="option.value" :class="explorerPillClass(draft.timeSlots.includes(option.value))">
                            <input type="checkbox" class="sr-only" :checked="draft.timeSlots.includes(option.value)" @change="draft.timeSlots = toggleDraftList(draft.timeSlots, option.value, ($event.target as HTMLInputElement).checked)" />
                            {{ option.label }}
                        </label>
                    </div>
                </fieldset>

                <fieldset>
                    <legend :class="dialogLegendClass">{{ $t('games.find.filters.weekdays') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="option in weekdayOptions" :key="option.value" :class="explorerPillClass(draft.weekdays.includes(option.value))">
                            <input type="checkbox" class="sr-only" :checked="draft.weekdays.includes(option.value)" @change="draft.weekdays = toggleDraftList(draft.weekdays, option.value, ($event.target as HTMLInputElement).checked)" />
                            <span class="first-letter:uppercase">{{ option.label }}</span>
                        </label>
                    </div>
                </fieldset>

                <fieldset>
                    <legend :class="dialogLegendClass">{{ $t('games.find.filters.sizes.legend') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="option in sizeOptions" :key="option.value" :class="explorerPillClass(draft.sizes.includes(option.value))">
                            <input type="checkbox" class="sr-only" :checked="draft.sizes.includes(option.value)" @change="draft.sizes = toggleDraftList(draft.sizes, option.value, ($event.target as HTMLInputElement).checked)" />
                            {{ option.label }}
                        </label>
                    </div>
                </fieldset>

                <fieldset>
                    <legend :class="dialogLegendClass">{{ $t('games.find.filters.lengths.legend') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="option in lengthOptions" :key="option.value" :class="explorerPillClass(draft.lengths.includes(option.value))">
                            <input type="checkbox" class="sr-only" :checked="draft.lengths.includes(option.value)" @change="draft.lengths = toggleDraftList(draft.lengths, option.value, ($event.target as HTMLInputElement).checked)" />
                            {{ option.label }}
                        </label>
                    </div>
                </fieldset>

                <fieldset>
                    <legend :class="dialogLegendClass">{{ $t('games.find.filters.drawers.legend') }}</legend>
                    <div class="flex flex-wrap gap-2">
                        <label v-for="option in drawersOptions" :key="option.value" :class="explorerPillClass(draft.drawers === option.value)">
                            <input type="checkbox" class="sr-only" :checked="draft.drawers === option.value" @change="draft.drawers = ($event.target as HTMLInputElement).checked ? option.value : undefined" />
                            {{ option.label }}
                        </label>
                    </div>
                </fieldset>

                <label v-if="isMember" class="block">
                    <span :class="dialogLegendClass">{{ $t('games.find.filters.organizer') }}</span>
                    <input
                        v-model="draft.organizer"
                        type="search"
                        maxlength="80"
                        :placeholder="$t('games.find.filters.organizerPlaceholder')"
                        :class="fieldClass"
                    />
                </label>
            </div>

            <template #actions>
                <button type="button" :class="secondaryButtonClass" @click="areFiltersOpen = false">{{ $t('common.cancel') }}</button>
                <button type="button" :class="primaryButtonClass" @click="keepFilters">{{ $t('games.find.filters.showGames') }}</button>
            </template>
        </ModalDialog>

        <section v-if="ongoing.games.length" class="mt-6" aria-labelledby="find-game-ongoing-title">
            <h2 id="find-game-ongoing-title" class="flex items-baseline gap-2 text-lg font-semibold">
                {{ $t('games.find.ongoing.title') }}
                <span class="text-sm font-normal text-zinc-500 dark:text-zinc-400 tabular-nums">{{ ongoing.games.length }}</span>
            </h2>
            <ul class="mt-3 grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                <li v-for="game in ongoing.games" :key="game.id" class="grid min-w-0 grid-cols-1">
                    <OngoingGameCard :game="game" />
                </li>
            </ul>
        </section>
        <LoadError v-else-if="ongoing.status === 'failed'" class="mt-6" :message="$t('games.find.loadFailed')" @retry="loadOngoing" />

        <section class="mt-6" aria-labelledby="find-game-list-title" :aria-busy="list.status === 'loading' || ongoing.status === 'loading'">
            <h2 id="find-game-list-title" class="sr-only">{{ $t('games.find.list') }}</h2>

            <div v-if="list.games.length" class="space-y-5">
                <div v-for="section in listSections" :key="section.key">
                    <h3 v-if="section.heading" class="mb-3 text-sm font-semibold first-letter:uppercase">{{ section.heading }}</h3>
                    <ul class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-3">
                        <li v-for="game in section.games" :key="game.id" class="grid min-w-0 grid-cols-1">
                            <GameListRow :game="game" :with-date="!section.heading" />
                        </li>
                    </ul>
                </div>
            </div>
            <EmptyState
                v-else-if="isEmpty"
                :icon="hasFilters ? 'search' : 'games'"
                :message="hasFilters ? $t('games.find.emptyFiltered') : $t('games.find.empty')"
                boxed
            />

            <p v-if="list.status === 'loading' || ongoing.status === 'loading'" class="mt-4 text-sm text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>
            <LoadError v-else-if="list.status === 'failed'" class="mt-4" :message="$t('games.find.loadFailed')" @retry="loadPage(list.page + 1)" />
            <button v-else-if="list.page < list.lastPage" type="button" class="mt-4" :class="secondaryButtonClass" @click="loadPage(list.page + 1)">
                {{ $t('games.find.more') }}
            </button>
        </section>

        <div v-if="isMember && selectedStatus === 'active'" class="mt-8 flex justify-center border-t border-zinc-200 pt-6 dark:border-zinc-800">
            <button type="button" :class="secondaryButtonClass" aria-haspopup="dialog" @click="openAlertDialog">
                <AppIcon name="bell" />
                {{ $t('games.alerts.createButton') }}
            </button>
        </div>

        <WordGroupPickerDialog
            v-model:open="isPickerOpen"
            :title="$t('games.find.filters.groups.pickerTitle')"
            :language="currentSiteVersion()"
            :selected-ids="draftPickerWordGroupIds"
            :selected-groups="draftPickerWordGroups"
            :pending-ids="[]"
            :summary="pickerSummary"
            is-confirmable
            :confirm-label="$t('games.find.filters.groups.apply')"
            @toggle="togglePickerWordGroup"
            @add-all="addPickerWordGroups"
            @save="applyPickerWordGroups"
        />

        <ModalDialog v-model:open="isAlertDialogOpen" :title="$t('games.alerts.dialogTitle')" is-dialog-focused>
            <form class="flex flex-col gap-4 text-zinc-900 dark:text-zinc-100" @submit.prevent="saveAlert">
                <p class="flex items-start gap-1.5 text-sm text-zinc-600 dark:text-zinc-400">
                    <AppIcon name="globe" class="mt-0.5 shrink-0 text-zinc-500 dark:text-zinc-400" />
                    <span>{{ $t('games.alerts.dialogDescription') }}</span>
                </p>

                <div>
                    <p :class="dialogLegendClass">{{ $t('games.alerts.criteriaLabel') }}</p>
                    <ul v-if="alertSummaryChips.length" class="flex flex-wrap gap-1.5">
                        <li
                            v-for="(chip, index) in alertSummaryChips"
                            :key="index"
                            class="rounded-full bg-brand-50 dark:bg-brand-950 px-2.5 py-0.5 text-xs text-brand-800 dark:text-brand-200"
                        >
                            {{ chip }}
                        </li>
                    </ul>
                    <p v-else class="text-sm text-zinc-500 dark:text-zinc-400">
                        {{ $t('games.alerts.allGames') }}
                    </p>
                </div>

                <div>
                    <label for="game-alert-name" :class="dialogLegendClass">{{ $t('games.alerts.nameLabel') }}</label>
                    <input
                        id="game-alert-name"
                        v-model="alertName"
                        type="text"
                        maxlength="80"
                        :placeholder="$t('games.alerts.namePlaceholder')"
                        :class="fieldClass"
                    />
                </div>

                <p v-if="alertError" class="text-sm text-red-600 dark:text-red-400" role="alert">{{ alertError }}</p>

                <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
                    <RouterLink :to="{ name: 'alerts' }" class="text-sm font-medium text-brand-700 dark:text-brand-300 hover:underline">
                        {{ $t('games.alerts.manageLink') }}
                    </RouterLink>
                    <div class="flex gap-2">
                        <button type="button" :class="secondaryButtonClass" @click="isAlertDialogOpen = false">
                            {{ $t('common.cancel') }}
                        </button>
                        <button type="submit" :class="primaryButtonClass" :disabled="isSavingAlert">
                            {{ $t('games.alerts.save') }}
                        </button>
                    </div>
                </div>
            </form>
        </ModalDialog>
    </AppLayout>
</template>
