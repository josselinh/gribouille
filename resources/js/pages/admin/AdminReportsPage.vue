<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import AdminNav from '@/components/admin/AdminNav.vue';
import AppLayout from '@/components/AppLayout.vue';
import ConfirmDialog from '@/components/ConfirmDialog.vue';
import CountBadge from '@/components/CountBadge.vue';
import EmptyState from '@/components/EmptyState.vue';
import FilterPills from '@/components/FilterPills.vue';
import ListSearchField from '@/components/ListSearchField.vue';
import LoadError from '@/components/LoadError.vue';
import PaginationNav from '@/components/PaginationNav.vue';
import RelativeTime from '@/components/RelativeTime.vue';
import SkeletonBlock from '@/components/SkeletonBlock.vue';
import { useListSearch } from '@/composables/useListSearch';
import { usePageTitle } from '@/composables/usePageTitle';
import { useToasts } from '@/composables/useToasts';
import { dangerButtonClass, secondaryButtonClass } from '@/lib/buttons';
import { http } from '@/lib/http';
import { listPanelClass, listPanelHeaderClass } from '@/lib/sections';
import type { PaginatedResponse, ResourceResponse } from '@/types/api';
import type { AdminReport } from '@/types/models';

type ReportStatusFilter = 'pending' | 'reviewed' | 'all';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const { showToast } = useToasts();
usePageTitle(() => `${t('admin.reports.title')} · ${t('admin.title')}`);

const { search, searchList } = useListSearch();

const statusFilter = computed<ReportStatusFilter>({
    get() {
        const value = route.query.status;
        return value === 'reviewed' || value === 'all' ? value : 'pending';
    },
    set(value) {
        void router.replace({ query: { ...route.query, page: undefined, status: value === 'pending' ? undefined : value } });
    },
});

const currentPage = computed(() => {
    const raw = Number(route.query.page);
    return Number.isInteger(raw) && raw > 1 ? raw : 1;
});

const statusOptions = computed<{ value: ReportStatusFilter; label: string }[]>(() => [
    { value: 'pending', label: t('admin.reports.filters.pending') },
    { value: 'reviewed', label: t('admin.reports.filters.reviewed') },
]);

const reports = ref<AdminReport[]>([]);
const total = ref(0);
const lastPage = ref(1);
const isLoading = ref(true);
const hasFailed = ref(false);

const reportToDelete = ref<AdminReport | null>(null);
const isDeleting = ref(false);
const deleteError = ref<string | null>(null);

async function loadReports(): Promise<void> {
    isLoading.value = true;
    hasFailed.value = false;
    try {
        const { data } = await http.get<PaginatedResponse<AdminReport>>('/api/admin/reports', {
            params: {
                status: statusFilter.value,
                search: search.value || undefined,
                page: currentPage.value,
            },
        });
        reports.value = data.data;
        total.value = data.meta.total;
        lastPage.value = data.meta.last_page;
    } catch {
        hasFailed.value = true;
    } finally {
        isLoading.value = false;
    }
}

watch([statusFilter, search, currentPage], loadReports, { immediate: true });

async function reviewReport(report: AdminReport, approved: boolean): Promise<void> {
    try {
        const { data } = await http.post<ResourceResponse<AdminReport>>(`/api/admin/reports/${report.id}/review`, {
            approved,
        });
        const index = reports.value.findIndex((item) => item.id === report.id);
        if (index !== -1) {
            if (statusFilter.value === 'pending') {
                reports.value.splice(index, 1);
                total.value = Math.max(0, total.value - 1);
            } else {
                reports.value[index] = data.data;
            }
        }
        showToast(t(approved ? 'admin.reports.approvedToast' : 'admin.reports.hiddenToast'));
    } catch {
        showToast(t('admin.reports.reviewFailed'));
    }
}

async function confirmDelete(): Promise<void> {
    if (!reportToDelete.value) {
        return;
    }
    isDeleting.value = true;
    deleteError.value = null;
    try {
        await http.delete(`/api/admin/reports/${reportToDelete.value.id}`);
        reports.value = reports.value.filter((item) => item.id !== reportToDelete.value?.id);
        total.value = Math.max(0, total.value - 1);
        reportToDelete.value = null;
        showToast(t('admin.reports.deletedToast'));
    } catch {
        deleteError.value = t('admin.reports.deleteFailed');
    } finally {
        isDeleting.value = false;
    }
}
</script>

<template>
    <AppLayout>
        <div>
            <h1 class="text-2xl font-semibold">{{ $t('admin.title') }}</h1>
            <AdminNav class="mt-4" />

            <section :class="['mt-6', listPanelClass]" aria-labelledby="admin-reports-title">
                <div :class="listPanelHeaderClass">
                    <div class="flex items-center gap-2.5">
                        <h2 id="admin-reports-title" class="text-lg font-semibold">{{ $t('admin.reports.title') }}</h2>
                        <CountBadge v-if="!isLoading && !hasFailed" :count="total" :label="$t('admin.reports.totalCount', total)" />
                    </div>
                </div>

                <div class="mt-4 flex flex-col gap-3">
                    <ListSearchField
                        :search="search"
                        :label="$t('admin.reports.searchLabel')"
                        :placeholder="$t('admin.reports.searchPlaceholder')"
                        :maxlength="100"
                        @search="searchList"
                    />
                    <FilterPills
                        v-model="statusFilter"
                        :options="statusOptions"
                        :legend="$t('admin.reports.filters.statusLegend')"
                        :prefix="$t('admin.reports.filters.statusPrefix')"
                        name="admin-reports-status"
                        none-value="all"
                    />
                </div>

                <LoadError v-if="hasFailed" :message="$t('admin.reports.loadFailed')" class="mt-5" @retry="loadReports" />

                <div v-else-if="isLoading" class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <div v-for="i in 6" :key="i" class="rounded-xl border border-zinc-200 dark:border-zinc-800 p-4 space-y-3">
                        <SkeletonBlock class="aspect-4/3 w-full rounded-lg" />
                        <SkeletonBlock class="h-4 w-32" />
                        <SkeletonBlock class="h-3.5 w-44" />
                    </div>
                </div>

                <EmptyState v-else-if="reports.length === 0" :message="$t('admin.reports.empty')" icon="search" class="mt-5" />

                <div v-else class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                    <article
                        v-for="report in reports"
                        :key="report.id"
                        class="flex flex-col justify-between rounded-xl border border-zinc-200 dark:border-zinc-800 bg-white dark:bg-zinc-900 p-4 shadow-xs"
                    >
                        <div>
                            <div class="overflow-hidden rounded-lg border border-zinc-200 dark:border-zinc-800 bg-white">
                                <img
                                    :src="report.drawing_url"
                                    :alt="report.word"
                                    class="aspect-4/3 w-full object-contain"
                                    loading="lazy"
                                />
                            </div>

                            <div class="mt-3 flex items-start justify-between gap-2">
                                <p class="font-semibold text-zinc-900 dark:text-zinc-100">
                                    {{ $t('admin.reports.word', { word: report.word }) }}
                                </p>
                                <span
                                    class="shrink-0 rounded-full px-2 py-0.5 text-xs font-medium"
                                    :class="
                                        !report.reviewed_at
                                            ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300'
                                            : report.is_approved
                                                ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300'
                                                : 'bg-zinc-100 text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300'
                                    "
                                >
                                    {{
                                        !report.reviewed_at
                                            ? $t('admin.reports.status.pending')
                                            : report.is_approved
                                                ? $t('admin.reports.status.approved')
                                                : $t('admin.reports.status.hidden')
                                    }}
                                </span>
                            </div>

                            <dl class="mt-2 space-y-1 text-xs text-zinc-600 dark:text-zinc-400">
                                <div>
                                    <RouterLink
                                        v-if="report.drawer"
                                        :to="{ name: 'admin.users.show', params: { id: report.drawer.id } }"
                                        class="font-medium text-brand-700 dark:text-brand-300 hover:underline"
                                    >
                                        {{ $t('admin.reports.drawer', { name: report.drawer.name }) }}
                                    </RouterLink>
                                    <span v-else>{{ $t('admin.reports.drawer', { name: $t('admin.reports.unknownUser') }) }}</span>
                                </div>
                                <div>
                                    {{ $t('admin.reports.reporter', { name: report.reporter?.name ?? $t('admin.reports.unknownUser') }) }}
                                </div>
                                <div>
                                    {{ $t('admin.reports.game', { title: report.game?.title ?? $t('admin.reports.unknownGame') }) }}
                                </div>
                                <div v-if="report.created_at">
                                    <RelativeTime :date="report.created_at" />
                                </div>
                            </dl>
                        </div>

                        <div class="mt-4 flex flex-wrap items-center gap-2 border-t border-zinc-100 dark:border-zinc-800 pt-3">
                            <button
                                v-if="!report.reviewed_at || !report.is_approved"
                                type="button"
                                :class="secondaryButtonClass"
                                @click="reviewReport(report, true)"
                            >
                                {{ $t('admin.reports.approve') }}
                            </button>
                            <button
                                v-if="!report.reviewed_at || report.is_approved"
                                type="button"
                                :class="secondaryButtonClass"
                                @click="reviewReport(report, false)"
                            >
                                {{ $t('admin.reports.keepHidden') }}
                            </button>
                            <button
                                type="button"
                                :class="dangerButtonClass"
                                @click="deleteError = null; reportToDelete = report"
                            >
                                {{ $t('admin.reports.delete') }}
                            </button>
                        </div>
                    </article>
                </div>

                <PaginationNav :current-page="currentPage" :last-page="lastPage" class="mt-5" />
            </section>

            <ConfirmDialog
                :open="reportToDelete !== null"
                :title="$t('admin.reports.deleteConfirmTitle')"
                :message="$t('admin.reports.deleteConfirmMessage')"
                :confirm-label="$t('admin.reports.delete')"
                :is-processing="isDeleting"
                :error="deleteError"
                @update:open="(open) => { if (!open) reportToDelete = null; }"
                @confirm="confirmDelete"
            />
        </div>
    </AppLayout>
</template>
