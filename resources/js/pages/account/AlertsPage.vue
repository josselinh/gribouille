<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, type LocationQueryRaw, type RouteLocationNamedRaw } from 'vue-router';
import { deleteGameAlert, fetchGameAlerts, updateGameAlert, type GameAlert } from '@/api/gameAlerts';
import AccountNav from '@/components/AccountNav.vue';
import AppIcon from '@/components/AppIcon.vue';
import EmptyState from '@/components/EmptyState.vue';
import AppLayout from '@/components/AppLayout.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import LoadError from '@/components/LoadError.vue';
import ModalDialog from '@/components/ModalDialog.vue';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { dangerButtonClass, primaryButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { intlLocale } from '@/lib/i18n';
import { listPanelClass } from '@/lib/sections';
import { inSiteVersion } from '@/lib/siteVersion';

const { t } = useI18n();
const { showToast } = useToasts();
usePageTitle(() => t('games.alerts.manageTitle'));

const alerts = ref<GameAlert[]>([]);
const status = ref<'loading' | 'loaded' | 'failed'>('loading');
const busyIds = ref<Set<string>>(new Set());

async function load(): Promise<void> {
    status.value = 'loading';
    try {
        alerts.value = await fetchGameAlerts();
        status.value = 'loaded';
    } catch {
        status.value = 'failed';
    }
}

onMounted(() => {
    void load();
});

function setBusy(id: string, busy: boolean): void {
    const next = new Set(busyIds.value);
    if (busy) {
        next.add(id);
    } else {
        next.delete(id);
    }
    busyIds.value = next;
}

function isoToLocalDay(iso: string, subtractDay = false): string {
    const date = new Date(iso);
    if (subtractDay) {
        date.setDate(date.getDate() - 1);
    }
    const y = date.getFullYear();
    const m = String(date.getMonth() + 1).padStart(2, '0');
    const d = String(date.getDate()).padStart(2, '0');

    return `${y}-${m}-${d}`;
}

function formatDay(day: string): string {
    return new Intl.DateTimeFormat(intlLocale(), { day: 'numeric', month: 'short', year: 'numeric' }).format(new Date(`${day}T00:00`));
}

function weekdayLabel(weekday: number): string {
    return new Intl.DateTimeFormat(intlLocale(), { weekday: 'short' }).format(new Date(2024, 0, weekday));
}

interface FilterDetailGroup {
    label: string;
    values: string[];
}

function filterGroups(alert: GameAlert): FilterDetailGroup[] {
    const f = alert.filters;
    const groups: FilterDetailGroup[] = [];

    if (f.q) {
        groups.push({ label: t('games.alerts.titleFilterLabel'), values: [f.q] });
    }
    if (alert.word_groups_details.length) {
        const matchSuffix =
            alert.word_groups_details.length > 1 && f.word_groups_match === 'all'
                ? ` (${t('games.find.filters.groups.match.all')})`
                : '';
        groups.push({
            label: `${t('games.find.filters.groups.legend')}${matchSuffix}`,
            values: alert.word_groups_details.map((group) => group.name),
        });
    }
    if (f.starts_from || f.starts_before) {
        const dates: string[] = [];
        if (f.starts_from) {
            dates.push(t('games.find.filters.dates.since', { date: formatDay(isoToLocalDay(f.starts_from)) }));
        }
        if (f.starts_before) {
            dates.push(t('games.find.filters.dates.until', { date: formatDay(isoToLocalDay(f.starts_before, true)) }));
        }
        groups.push({ label: t('games.find.filters.dates.legend'), values: dates });
    }
    if (f.time_slots?.length) {
        groups.push({
            label: t('games.find.filters.timeSlots.legend'),
            values: f.time_slots.map((slot) => t(`games.find.filters.timeSlots.${slot}`)),
        });
    }
    if (f.weekdays?.length) {
        groups.push({
            label: t('games.find.filters.weekdays'),
            values: f.weekdays.map((day) => weekdayLabel(day)),
        });
    }
    if (f.sizes?.length) {
        groups.push({
            label: t('games.find.filters.sizes.legend'),
            values: f.sizes.map((size) => t(`games.find.filters.sizes.${size}`)),
        });
    }
    if (f.lengths?.length) {
        groups.push({
            label: t('games.find.filters.lengths.legend'),
            values: f.lengths.map((length) => t(`games.find.filters.lengths.${length}`)),
        });
    }
    if (f.locations?.length) {
        groups.push({
            label: t('games.find.filters.location.legend'),
            values: f.locations.map((location) => t(`games.find.filters.location.${location}`)),
        });
    }
    if (f.modes?.length) {
        groups.push({
            label: t('games.find.filters.modes.legend'),
            values: f.modes.map((mode) => t(`games.find.filters.modes.${mode}`)),
        });
    }
    if (f.drawers) {
        groups.push({
            label: t('games.find.filters.drawers.legend'),
            values: [t(`games.find.filters.drawers.${f.drawers}`)],
        });
    }
    if (f.organizer) {
        groups.push({
            label: t('games.find.filters.organizer'),
            values: [f.organizer],
        });
    }

    return groups;
}

function filterCount(alert: GameAlert): number {
    return filterGroups(alert).reduce((total, group) => total + group.values.length, 0);
}

function matchingGamesRoute(alert: GameAlert): RouteLocationNamedRaw {
    const f = alert.filters;
    const query: LocationQueryRaw = {};

    if (f.q) {
        query.q = f.q;
    }
    if (f.word_groups?.length) {
        query.groups = f.word_groups.join(',');
        if (f.word_groups_match === 'all') {
            query.match = 'all';
        }
    }
    if (f.starts_from) {
        query.from = isoToLocalDay(f.starts_from);
    }
    if (f.starts_before) {
        query.to = isoToLocalDay(f.starts_before, true);
    }
    if (f.time_slots?.length) {
        query.slots = f.time_slots.join(',');
    }
    if (f.weekdays?.length) {
        query.days = f.weekdays.join(',');
    }
    if (f.sizes?.length) {
        query.sizes = f.sizes.join(',');
    }
    if (f.lengths?.length) {
        query.lengths = f.lengths.join(',');
    }
    if (f.locations?.length) {
        query.locations = f.locations.join(',');
    }
    if (f.modes?.length) {
        query.modes = f.modes.join(',');
    }
    if (f.drawers) {
        query.drawers = f.drawers;
    }
    if (f.organizer) {
        query.organizer = f.organizer;
    }

    return { ...inSiteVersion({ name: 'games.find' }, alert.language), query };
}

async function toggleActive(alert: GameAlert, value: boolean): Promise<void> {
    const previous = alert.is_active;
    alert.is_active = value;
    setBusy(alert.id, true);
    try {
        await updateGameAlert(alert.id, { is_active: value });
    } catch {
        alert.is_active = previous;
        showToast(t('games.alerts.failed'), 'error');
    } finally {
        setBusy(alert.id, false);
    }
}

const alertToInspect = ref<GameAlert | null>(null);
const isInspectDialogOpen = computed({
    get: () => alertToInspect.value !== null,
    set: (open: boolean) => {
        if (!open) {
            alertToInspect.value = null;
        }
    },
});

const alertToDelete = ref<GameAlert | null>(null);
const isDeleteDialogOpen = computed({
    get: () => alertToDelete.value !== null,
    set: (open: boolean) => {
        if (!open) {
            alertToDelete.value = null;
        }
    },
});
const isDeleting = ref(false);
const deleteError = ref<string | null>(null);

function requestDelete(alert: GameAlert): void {
    deleteError.value = null;
    alertToDelete.value = alert;
}

async function confirmDelete(): Promise<void> {
    if (!alertToDelete.value) {
        return;
    }

    const target = alertToDelete.value;
    isDeleting.value = true;
    deleteError.value = null;
    try {
        await deleteGameAlert(target.id);
        alerts.value = alerts.value.filter((item) => item.id !== target.id);
        alertToDelete.value = null;
    } catch {
        deleteError.value = t('games.alerts.failed');
    } finally {
        isDeleting.value = false;
    }
}

const sectionClass = `mt-6 ${listPanelClass}`;
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-semibold">{{ $t('games.alerts.manageTitle') }}</h1>
            <AccountNav class="mt-4" />

            <section :class="sectionClass" aria-labelledby="alerts-title">
                <h2 id="alerts-title" class="sr-only">{{ $t('games.alerts.manageTitle') }}</h2>
                <p class="text-sm text-zinc-600 dark:text-zinc-400">{{ $t('games.alerts.manageDescription') }}</p>

                <LoadError v-if="status === 'failed'" class="mt-6" :message="$t('games.alerts.loadFailed')" @retry="load" />
                <p v-else-if="status === 'loading'" class="mt-6 text-sm text-zinc-500 dark:text-zinc-400">{{ $t('common.loading') }}</p>

                <EmptyState v-else-if="!alerts.length" class="mt-6" icon="alerts" :message="$t('games.alerts.empty')" boxed>
                    <RouterLink :to="{ name: 'games.find' }" :class="[primaryButtonClass, 'mt-1']">
                        <AppIcon name="bell" />
                        {{ $t('games.alerts.findGames') }}
                    </RouterLink>
                </EmptyState>

                <ul v-else class="mt-6 divide-y divide-zinc-200 dark:divide-zinc-800">
                    <li v-for="alert in alerts" :key="alert.id" class="py-5 first:pt-0 last:pb-0">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="font-medium text-zinc-900 dark:text-zinc-100">
                                        {{ alert.name || $t('games.alerts.untitled') }}
                                    </h3>
                                    <span class="rounded bg-zinc-100 dark:bg-zinc-800 px-1.5 py-0.5 text-xs font-medium uppercase text-zinc-600 dark:text-zinc-300">
                                        {{ alert.language }}
                                    </span>
                                    <span v-if="!alert.is_active" class="rounded bg-amber-100 dark:bg-amber-950 px-2 py-0.5 text-xs font-medium text-amber-800 dark:text-amber-200">
                                        {{ $t('games.alerts.pausedBadge') }}
                                    </span>
                                </div>

                                <div class="mt-2">
                                    <button
                                        v-if="filterCount(alert)"
                                        type="button"
                                        class="inline-flex shrink-0 items-center rounded-md bg-zinc-100 dark:bg-zinc-800 px-2 py-0.5 text-xs font-medium text-zinc-700 dark:text-zinc-300 tabular-nums underline decoration-dotted underline-offset-2 hover:bg-zinc-200 dark:hover:bg-zinc-700 focus-visible:outline-2 focus-visible:outline-brand-600 dark:focus-visible:outline-brand-400"
                                        aria-haspopup="dialog"
                                        @click="alertToInspect = alert"
                                    >
                                        {{ $t('games.alerts.filtersCount', filterCount(alert)) }}
                                    </button>
                                    <p v-else class="text-xs text-zinc-500 dark:text-zinc-400">
                                        {{ $t('games.alerts.allGames') }}
                                    </p>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <RouterLink :to="matchingGamesRoute(alert)" :class="secondaryButtonClass">
                                    {{ $t('games.alerts.viewGames') }}
                                </RouterLink>
                                <button
                                    type="button"
                                    :class="secondaryButtonClass"
                                    :disabled="busyIds.has(alert.id)"
                                    @click="toggleActive(alert, !alert.is_active)"
                                >
                                    <AppIcon :name="alert.is_active ? 'pause' : 'play'" />
                                    {{ alert.is_active ? $t('games.alerts.pause') : $t('games.alerts.resume') }}
                                </button>
                                <button
                                    type="button"
                                    :class="dangerButtonClass"
                                    :disabled="busyIds.has(alert.id)"
                                    :aria-label="$t('games.alerts.delete')"
                                    @click="requestDelete(alert)"
                                >
                                    <AppIcon name="delete" />
                                </button>
                            </div>
                        </div>
                    </li>
                </ul>
            </section>
        </div>

        <ModalDialog
            v-if="alertToInspect"
            v-model:open="isInspectDialogOpen"
            :title="alertToInspect.name || $t('games.alerts.filtersDialogTitle')"
        >
            <dl class="mt-2 space-y-3 text-sm">
                <div v-for="(group, index) in filterGroups(alertToInspect)" :key="index" class="flex flex-col gap-1">
                    <dt class="font-medium text-zinc-700 dark:text-zinc-300">{{ group.label }}</dt>
                    <dd class="flex flex-wrap gap-1.5">
                        <span
                            v-for="(value, valueIndex) in group.values"
                            :key="valueIndex"
                            class="rounded-full bg-brand-50 dark:bg-brand-950 px-2.5 py-0.5 text-xs text-brand-800 dark:text-brand-200"
                        >
                            {{ value }}
                        </span>
                    </dd>
                </div>
            </dl>
            <template #actions>
                <button type="button" :class="secondaryButtonClass" @click="isInspectDialogOpen = false">{{ $t('common.close') }}</button>
            </template>
        </ModalDialog>

        <ConfirmDialog
            v-model:open="isDeleteDialogOpen"
            :title="$t('games.alerts.deleteConfirmTitle')"
            :message="$t('games.alerts.deleteConfirmMessage')"
            :confirm-label="$t('games.alerts.delete')"
            :is-processing="isDeleting"
            :error="deleteError"
            @confirm="confirmDelete"
        />
    </AppLayout>
</template>
