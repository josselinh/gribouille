<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import { fetchGames, fetchGamesBetween, type GameFilters } from '@/api/games';
import AppIcon from '@/components/AppIcon.vue';
import GameListRow from '@/components/GameListRow.vue';
import LoadError from '@/components/LoadError.vue';
import { useNow } from '@/composables/useNow';
import { GAME_MAX_MONTHS_AHEAD } from '@/lib/games';
import { intlLocale } from '@/lib/i18n';
import { currentSiteVersion } from '@/lib/siteVersion';
import type { Game } from '@/types/models';

/**
 * Calendar of the games the user can see (public ones, and the private ones they organize, play or opened the link of),
 * in the language of the version of the site, from the current month to the last one a game can be planned in. The ongoing
 * games sit in a strip above it. Days and times are the device's, so that each game falls on the viewer's day. A day cell
 * shows its first games (dots on phones), those the user plays in brand colour, outlined from `sm` when they organize
 * them; the games of the selected day are listed under the grid, with a link to each. The selected day's cell ends with
 * a "+" preparing a game on that day when one can still be planned then (`?date=` of the page preparing it). The games
 * can be filtered (`filters`, those of "Find a game").
 */
const props = defineProps<{
    filters?: GameFilters;
}>();

const CHIPS_PER_DAY = 2;

const now = useNow();

/** The first day of a month, at midnight on the device. */
function startOfMonth(date: Date): Date {
    return new Date(date.getFullYear(), date.getMonth(), 1);
}

function addDays(date: Date, days: number): Date {
    return new Date(date.getFullYear(), date.getMonth(), date.getDate() + days);
}

/** A day on the device, e.g. "2026-12-03". */
function dayKey(date: Date): string {
    return `${date.getFullYear()}-${String(date.getMonth() + 1).padStart(2, '0')}-${String(date.getDate()).padStart(2, '0')}`;
}

/** The first day of the week of the interface's language (1 Monday … 7 Sunday), Monday when the browser cannot tell. */
function firstDayOfWeek(): number {
    const locale = new Intl.Locale(intlLocale()) as Intl.Locale & { getWeekInfo?: () => { firstDay: number }; weekInfo?: { firstDay: number } };

    return locale.getWeekInfo?.().firstDay ?? locale.weekInfo?.firstDay ?? 1;
}

const currentMonth = computed(() => startOfMonth(now.value));
const lastMonth = computed(() => new Date(currentMonth.value.getFullYear(), currentMonth.value.getMonth() + GAME_MAX_MONTHS_AHEAD, 1));
const month = ref(currentMonth.value);
const canGoBack = computed(() => month.value > currentMonth.value);
const canGoForward = computed(() => month.value < lastMonth.value);

function moveMonth(offset: number): void {
    month.value = new Date(month.value.getFullYear(), month.value.getMonth() + offset, 1);
}

/** The days the grid shows: whole weeks, from the one holding the first of the month to the one holding its last day. */
const days = computed(() => {
    const first = month.value;
    const last = new Date(first.getFullYear(), first.getMonth() + 1, 0);
    const weekStart = firstDayOfWeek() % 7;
    const start = addDays(first, -((first.getDay() - weekStart + 7) % 7));
    const end = addDays(last, (weekStart + 6 - last.getDay() + 7) % 7);
    const result: Date[] = [];
    for (let day = start; day <= end; day = addDays(day, 1)) {
        result.push(day);
    }

    return result;
});

const weekdays = computed(() => {
    const long = new Intl.DateTimeFormat(intlLocale(), { weekday: 'long' });
    const short = new Intl.DateTimeFormat(intlLocale(), { weekday: 'short' });

    return days.value.slice(0, 7).map((day) => ({ long: long.format(day), short: short.format(day) }));
});
const monthLabel = computed(() => new Intl.DateTimeFormat(intlLocale(), { month: 'long', year: 'numeric' }).format(month.value));
const timeFormat = computed(() => new Intl.DateTimeFormat(intlLocale(), { hour: '2-digit', minute: '2-digit' }));
const dayLabelFormat = computed(() => new Intl.DateTimeFormat(intlLocale(), { weekday: 'long', day: 'numeric', month: 'long' }));

const games = ref<Game[]>([]);
const status = ref<'loading' | 'loaded' | 'failed'>('loading');
const ongoingGames = ref<Game[]>([]);

/** The games of each day of the grid, the soonest first. */
const gamesByDay = computed(() => {
    const byDay = new Map<string, Game[]>();
    for (const game of games.value) {
        const key = dayKey(new Date(game.scheduled_at));
        byDay.set(key, [...(byDay.get(key) ?? []), game]);
    }

    return byDay;
});

const todayKey = computed(() => dayKey(now.value));
const selectedDay = ref<Date>(now.value);
const selectedGames = computed(() => gamesByDay.value.get(dayKey(selectedDay.value)) ?? []);
const monthHasGames = computed(() => games.value.some((game) => new Date(game.scheduled_at).getMonth() === month.value.getMonth()));

function isInMonth(day: Date): boolean {
    return day.getMonth() === month.value.getMonth();
}

function isPastDay(day: Date): boolean {
    return dayKey(day) < todayKey.value;
}

/** The last day a game can be planned on, as far ahead as the form allows. */
const lastPlannableDayKey = computed(() => {
    const last = new Date(now.value);
    last.setMonth(last.getMonth() + GAME_MAX_MONTHS_AHEAD);

    return dayKey(last);
});
const canPlanOnSelectedDay = computed(() => !isPastDay(selectedDay.value) && dayKey(selectedDay.value) <= lastPlannableDayKey.value);

/** Today in the current month, or the next day with games, or the first day of the month with games, or its first day. */
function defaultDay(): Date {
    const inMonth = days.value.filter(isInMonth);
    const upcoming = inMonth.filter((day) => !isPastDay(day));
    if (month.value.getTime() === currentMonth.value.getTime()) {
        return upcoming.find((day) => gamesByDay.value.has(dayKey(day))) ?? now.value;
    }

    return inMonth.find((day) => gamesByDay.value.has(dayKey(day))) ?? inMonth[0]!;
}

async function load(): Promise<void> {
    status.value = 'loading';
    try {
        const grid = days.value;
        games.value = await fetchGamesBetween(grid[0]!, addDays(grid[grid.length - 1]!, 1), currentSiteVersion(), props.filters);
        status.value = 'loaded';
        selectedDay.value = defaultDay();
    } catch {
        status.value = 'failed';
    }
}

async function loadOngoing(): Promise<void> {
    try {
        ongoingGames.value = (await fetchGames({ status: ['ongoing'], language: currentSiteVersion(), page: 1, perPage: 24, filters: props.filters })).data;
    } catch {
        ongoingGames.value = [];
    }
}

watch(month, load, { immediate: true });
void loadOngoing();
/* Another version of the site (footer) shows the games of its language; other filters, their games. */
watch([currentSiteVersion, () => props.filters], () => {
    void load();
    void loadOngoing();
});

function formatTime(isoDate: string): string {
    return timeFormat.value.format(new Date(isoDate));
}

const navButtonClass =
    'inline-flex size-9 items-center justify-center rounded-lg border border-zinc-300 dark:border-zinc-700 bg-white dark:bg-zinc-900 text-zinc-700 dark:text-zinc-300 hover:bg-zinc-50 dark:hover:bg-zinc-800 disabled:opacity-40 disabled:hover:bg-white dark:disabled:hover:bg-zinc-900';
</script>

<template>
    <div>
        <!-- The games being played now. -->
        <ul v-if="ongoingGames.length" class="mb-4 space-y-2">
            <li v-for="game in ongoingGames" :key="game.id">
                <RouterLink
                    :to="{ name: 'games.show', params: { id: game.id } }"
                    class="flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl border border-emerald-200 dark:border-emerald-900 bg-emerald-50 dark:bg-emerald-950/40 px-4 py-3 text-sm hover:border-emerald-400 dark:hover:border-emerald-700"
                >
                    <span class="inline-flex items-center gap-1.5 font-semibold text-emerald-700 dark:text-emerald-400">
                        <span class="relative flex size-2.5" aria-hidden="true">
                            <span class="absolute inline-flex size-full animate-ping rounded-full bg-emerald-500 opacity-75 motion-reduce:animate-none"></span>
                            <span class="relative inline-flex size-2.5 rounded-full bg-emerald-500"></span>
                        </span>
                        {{ $t('home.calendar.ongoing') }}
                    </span>
                    <span class="min-w-0 flex-1 truncate font-medium">{{ game.title }}</span>
                    <span class="text-zinc-600 dark:text-zinc-400">{{ $t('games.seats', { taken: game.players_count, capacity: game.capacity }) }}</span>
                    <span class="text-zinc-600 dark:text-zinc-400">{{ $t('home.calendar.until', { time: formatTime(game.ends_at) }) }}</span>
                </RouterLink>
            </li>
        </ul>

        <div>
            <div class="flex items-center justify-between gap-3 border-b border-zinc-200 dark:border-zinc-800 pb-3">
                <button type="button" :class="navButtonClass" :disabled="!canGoBack" :aria-label="$t('home.calendar.previousMonth')" @click="moveMonth(-1)">
                    <AppIcon name="chevron-down" class="rotate-90" />
                </button>
                <h3 class="font-semibold first-letter:uppercase" aria-live="polite">{{ monthLabel }}</h3>
                <button type="button" :class="navButtonClass" :disabled="!canGoForward" :aria-label="$t('home.calendar.nextMonth')" @click="moveMonth(1)">
                    <AppIcon name="chevron-down" class="-rotate-90" />
                </button>
            </div>

            <div class="grid grid-cols-7 border-b border-zinc-200 dark:border-zinc-800 text-center text-xs font-medium text-zinc-500 dark:text-zinc-400">
                <abbr v-for="weekday in weekdays" :key="weekday.long" :title="weekday.long" class="py-2 no-underline first-letter:uppercase">{{ weekday.short }}</abbr>
            </div>

            <div class="grid grid-cols-7 gap-px bg-zinc-200 dark:bg-zinc-800" :class="{ 'opacity-60': status === 'loading' }" :aria-busy="status === 'loading'">
                <!-- The selected day, when a game can still be planned on it, gets a "+" at the bottom of its cell: every
                     cell keeps room for it, so that selecting a day does not change the height of its row. -->
                <div v-for="day in days" :key="dayKey(day)" class="relative flex min-w-0">
                    <button
                        type="button"
                        class="flex min-h-14 min-w-0 flex-1 flex-col items-stretch gap-1 bg-white dark:bg-zinc-900 p-1 pb-8 text-left hover:bg-zinc-50 dark:hover:bg-zinc-800/60 focus-visible:z-10 focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400 sm:min-h-24 sm:p-1.5 sm:pb-8"
                        :class="{
                            'bg-zinc-50! dark:bg-zinc-950!': !isInMonth(day),
                            'ring-2 ring-inset ring-brand-500 dark:ring-brand-400': dayKey(day) === dayKey(selectedDay),
                        }"
                        :aria-pressed="dayKey(day) === dayKey(selectedDay)"
                        :aria-label="`${dayLabelFormat.format(day)}, ${$t('home.calendar.gamesCount', { n: gamesByDay.get(dayKey(day))?.length ?? 0 }, gamesByDay.get(dayKey(day))?.length ?? 0)}`"
                        @click="selectedDay = day"
                    >
                        <span
                            class="inline-flex size-6 items-center justify-center self-center rounded-full text-xs sm:self-start"
                            :class="[
                                dayKey(day) === todayKey ? 'bg-brand-600 font-semibold text-white' : '',
                                dayKey(day) !== todayKey && (!isInMonth(day) || isPastDay(day)) ? 'text-zinc-600 dark:text-zinc-400' : '',
                                dayKey(day) !== todayKey && isInMonth(day) && !isPastDay(day) ? 'font-medium' : '',
                            ]"
                        >
                            {{ day.getDate() }}
                        </span>
                        <template v-if="gamesByDay.get(dayKey(day))">
                            <!-- Phones: a dot per game, three at most. -->
                            <span class="flex justify-center gap-0.5 sm:hidden" aria-hidden="true">
                                <span
                                    v-for="game in gamesByDay.get(dayKey(day))!.slice(0, 3)"
                                    :key="game.id"
                                    class="size-1.5 rounded-full"
                                    :class="game.is_registered ? 'bg-brand-600 dark:bg-brand-400' : 'bg-zinc-400 dark:bg-zinc-500'"
                                ></span>
                            </span>
                            <!-- Larger screens: the first games, then how many more. -->
                            <span class="hidden min-w-0 flex-col gap-0.5 sm:flex" aria-hidden="true">
                                <span
                                    v-for="game in gamesByDay.get(dayKey(day))!.slice(0, CHIPS_PER_DAY)"
                                    :key="game.id"
                                    class="truncate rounded px-1 py-0.5 text-xs"
                                    :class="[
                                        game.is_registered
                                            ? 'bg-brand-100 dark:bg-brand-900/60 text-brand-800 dark:text-brand-200'
                                            : 'bg-zinc-100 dark:bg-zinc-800 text-zinc-700 dark:text-zinc-300',
                                        { 'ring-1 ring-inset ring-brand-500 dark:ring-brand-400': game.is_organizer },
                                        { 'opacity-60': game.status === 'past' },
                                    ]"
                                >
                                    <span class="font-medium tabular-nums">{{ formatTime(game.scheduled_at) }}</span> {{ game.title }}
                                </span>
                                <span v-if="gamesByDay.get(dayKey(day))!.length > CHIPS_PER_DAY" class="px-1 text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $t('home.calendar.more', { n: gamesByDay.get(dayKey(day))!.length - CHIPS_PER_DAY }) }}
                                </span>
                            </span>
                        </template>
                    </button>
                    <RouterLink
                        v-if="dayKey(day) === dayKey(selectedDay) && canPlanOnSelectedDay"
                        :to="{ name: 'games.prepare', query: { date: dayKey(day) } }"
                        class="absolute bottom-1.5 left-1/2 flex size-6 -translate-x-1/2 items-center justify-center rounded-full bg-brand-600 text-white shadow-sm hover:bg-brand-700 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600 dark:bg-brand-500 dark:hover:bg-brand-400 dark:focus-visible:outline-brand-400"
                        :aria-label="$t('home.calendar.planOnDay', { day: dayLabelFormat.format(day) })"
                        :title="$t('home.calendar.planOnDay', { day: dayLabelFormat.format(day) })"
                    >
                        <AppIcon name="plus" class="size-4!" />
                    </RouterLink>
                </div>
            </div>

            <!-- The games of the selected day. -->
            <div class="border-t border-zinc-200 dark:border-zinc-800 pt-4" aria-live="polite">
                <LoadError v-if="status === 'failed'" :message="$t('home.calendar.loadFailed')" @retry="load" />
                <template v-else-if="status === 'loaded'">
                    <h4 class="text-sm font-semibold first-letter:uppercase">{{ dayLabelFormat.format(selectedDay) }}</h4>
                    <ul v-if="selectedGames.length" class="mt-2 divide-y divide-zinc-100 dark:divide-zinc-800">
                        <li v-for="game in selectedGames" :key="game.id">
                            <GameListRow :game="game" />
                        </li>
                    </ul>
                    <p v-else class="mt-1 text-sm text-zinc-500 dark:text-zinc-400">
                        {{ monthHasGames ? $t('home.calendar.dayEmpty') : $t('home.calendar.monthEmpty') }}
                    </p>
                </template>
            </div>
        </div>
    </div>
</template>
